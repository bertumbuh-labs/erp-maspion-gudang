<?php

use App\Enums\AdjustmentType;
use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Enums\StockStatus;
use App\Models\Adjustment;
use App\Models\Division;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\Receipt;
use App\Models\StockLedgerEntry;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Support\StockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->material = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);
});

it('tidak mengubah stok selama dokumen masih draft', function () {
    draftReceipt($this->warehouse, $this->material, 1000);

    expect(StockLedgerEntry::count())->toBe(0)
        ->and(stockOf($this->warehouse, $this->material))->toBe(0.0);
});

it('menulis buku stok dan membuat nomor final saat finalisasi', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 1000, '2026-12-01');

    expect($receipt->doc_no)->toStartWith('DRAFT-');

    stockPoster()->post($receipt, $this->user);

    expect($receipt->status)->toBe(DocumentStatus::Posted)
        ->and($receipt->doc_no)->toBe('GR-AA-2612-0001')
        ->and($receipt->posted_by)->toBe($this->user->id)
        ->and(stockOf($this->warehouse, $this->material))->toBe(1000.0);

    $second = draftReceipt($this->warehouse, $this->material, 500, '2026-12-03');
    stockPoster()->post($second, $this->user);

    expect($second->doc_no)->toBe('GR-AA-2612-0002');
});

it('mereset urutan nomor tiap bulan dan tiap gudang', function () {
    $other = Warehouse::factory()->create(['code' => 'BLG']);

    $december = draftReceipt($this->warehouse, $this->material, 10, '2026-12-01');
    $january = draftReceipt($this->warehouse, $this->material, 10, '2027-01-05');
    $otherWarehouse = draftReceipt($other, $this->material, 10, '2026-12-01');

    foreach ([$december, $january, $otherWarehouse] as $receipt) {
        stockPoster()->post($receipt, $this->user);
    }

    expect($december->doc_no)->toBe('GR-AA-2612-0001')
        ->and($january->doc_no)->toBe('GR-AA-2701-0001')
        ->and($otherWarehouse->doc_no)->toBe('GR-BLG-2612-0001');
});

it('memisahkan stok good dan reject', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 800, quality: 'good'), $this->user);
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 200, quality: 'reject'), $this->user);

    expect(stockOf($this->warehouse, $this->material))->toBe(800.0)
        ->and(stockOf($this->warehouse, $this->material, StockStatus::Reject))->toBe(200.0);
});

it('tidak bisa memfinalkan dokumen kosong atau dua kali', function () {
    $empty = Receipt::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-01', 'source' => 'other']);

    expect(fn () => stockPoster()->post($empty, $this->user))->toThrow(StockException::class, 'belum punya baris');

    $receipt = draftReceipt($this->warehouse, $this->material, 100);
    stockPoster()->post($receipt, $this->user);

    expect(fn () => stockPoster()->post($receipt, $this->user))->toThrow(StockException::class, 'draft');
});

it('menolak pemakaian yang membuat stok minus untuk user biasa', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 100), $this->user);
    $issue = draftIssue($this->warehouse, $this->division, $this->material, 150);

    expect(fn () => stockPoster()->post($issue, $this->user))->toThrow(StockException::class, 'Stok tidak mencukupi');

    expect($issue->fresh()->status)->toBe(DocumentStatus::Draft)
        ->and(stockOf($this->warehouse, $this->material))->toBe(100.0);
});

it('mengecek stok minus di setiap tanggal sejak dokumen, bukan hanya saldo hari ini', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 100, '2026-12-10'), $this->user);

    // Saldo akhir cukup, tetapi pada tanggal 5 stok belum ada.
    $issue = draftIssue($this->warehouse, $this->division, $this->material, 50, '2026-12-05');

    expect(fn () => stockPoster()->post($issue, $this->user))->toThrow(StockException::class, '2026-12-05');
});

it('mengizinkan super user memfinalkan stok minus dengan alasan', function () {
    $issue = draftIssue($this->warehouse, $this->division, $this->material, 50);

    stockPoster()->post($issue, $this->superUser, 'Penerimaan belum diinput');

    expect($issue->negative_override_reason)->toBe('Penerimaan belum diinput')
        ->and(stockOf($this->warehouse, $this->material))->toBe(-50.0);

    $normal = draftIssue($this->warehouse, $this->division, $this->material, 10);

    expect(fn () => stockPoster()->post($normal, $this->user, 'alasan'))->toThrow(StockException::class);
});

it('membiarkan penerimaan memperbaiki stok yang sudah minus', function () {
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 50), $this->superUser, 'belum diinput');

    $receipt = draftReceipt($this->warehouse, $this->material, 80, '2026-12-01');
    stockPoster()->post($receipt, $this->user);

    expect(stockOf($this->warehouse, $this->material))->toBe(30.0);
});

it('menulis jurnal pembalik dan jurnal baru saat dokumen posted diedit', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 1000);
    stockPoster()->post($receipt, $this->user);
    $original = StockLedgerEntry::firstOrFail();

    stockPoster()->repost($receipt, $this->user, function ($doc) {
        $doc->lines()->first()->update(['received_kg' => 700]);
    });

    $entries = StockLedgerEntry::orderBy('id')->get();

    expect($entries)->toHaveCount(3)
        ->and((float) $entries[1]->qty_kg)->toBe(-1000.0)
        ->and($entries[1]->is_reversal)->toBeTrue()
        ->and($entries[1]->reverses_ledger_id)->toBe($original->id)
        ->and((float) $entries[2]->qty_kg)->toBe(700.0)
        ->and($entries[2]->is_reversal)->toBeFalse()
        ->and((float) $entries[0]->qty_kg)->toBe(1000.0)
        ->and(stockOf($this->warehouse, $this->material))->toBe(700.0)
        ->and($receipt->doc_no)->toBe('GR-AA-2612-0001');
});

it('menolak edit dokumen posted yang membuat stok minus untuk user biasa', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 1000, '2026-12-01');
    stockPoster()->post($receipt, $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 800, '2026-12-05'), $this->user);

    expect(fn () => stockPoster()->repost($receipt, $this->user, fn ($doc) => $doc->lines()->first()->update(['received_kg' => 500])))
        ->toThrow(StockException::class, 'Stok tidak mencukupi');

    expect(stockOf($this->warehouse, $this->material))->toBe(200.0)
        ->and(StockLedgerEntry::count())->toBe(2);
});

it('membalik stok saat dokumen dibatalkan dan menolak bila pemakaian sesudahnya jadi minus', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 1000);
    stockPoster()->post($receipt, $this->user);

    $issue = draftIssue($this->warehouse, $this->division, $this->material, 600, '2026-12-05');
    stockPoster()->post($issue, $this->user);

    expect(fn () => stockPoster()->void($receipt, $this->user, 'salah input'))->toThrow(StockException::class, 'bisa membatalkan');

    expect(fn () => stockPoster()->void($receipt, $this->superUser, 'salah input'))->toThrow(StockException::class, 'Stok tidak mencukupi');

    stockPoster()->void($issue, $this->superUser, 'salah input');
    stockPoster()->void($receipt, $this->superUser, 'salah input');

    expect($receipt->status)->toBe(DocumentStatus::Void)
        ->and($receipt->void_reason)->toBe('salah input')
        ->and(stockOf($this->warehouse, $this->material))->toBe(0.0)
        ->and(StockLedgerEntry::where('is_reversal', true)->count())->toBe(2);
});

it('mewajibkan alasan pembatalan', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 100);
    stockPoster()->post($receipt, $this->user);

    expect(fn () => stockPoster()->void($receipt, $this->superUser, ''))->toThrow(StockException::class, 'Alasan');
});

it('menulis dua gerakan untuk transfer dan tidak menghitungnya sebagai pemakaian', function () {
    $target = Warehouse::factory()->create(['code' => 'MKD']);
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 1000), $this->user);

    $transfer = Transfer::create(['from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $target->id, 'doc_date' => '2026-12-02']);
    $transfer->lines()->create(['material_id' => $this->material->id, 'qty_kg' => 300, 'stock_status' => 'good']);

    stockPoster()->post($transfer, $this->user);

    expect($transfer->doc_no)->toBe('TRF-AA-2612-0001')
        ->and(stockOf($this->warehouse, $this->material))->toBe(700.0)
        ->and(stockOf($target, $this->material))->toBe(300.0)
        ->and(StockLedgerEntry::whereIn('movement_type', ['transfer_out', 'transfer_in'])->count())->toBe(2)
        ->and(DB::table('trx_stock_ledger')->where('movement_type', 'issue')->count())->toBe(0);
});

it('menolak transfer yang membuat stok gudang asal minus', function () {
    $target = Warehouse::factory()->create();
    $transfer = Transfer::create(['from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $target->id, 'doc_date' => '2026-12-02']);
    $transfer->lines()->create(['material_id' => $this->material->id, 'qty_kg' => 5, 'stock_status' => 'good']);

    expect(fn () => stockPoster()->post($transfer, $this->user))->toThrow(StockException::class, 'Stok tidak mencukupi');
});

it('menolak transaksi stok, edit, dan batal pada periode terkunci', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 100, '2026-11-20');
    stockPoster()->post($receipt, $this->user);

    PeriodClosing::create(['warehouse_id' => $this->warehouse->id, 'period' => '2026-11', 'closed_at' => now(), 'closed_by' => $this->superUser->id]);

    $newDocument = draftReceipt($this->warehouse, $this->material, 50, '2026-11-25');

    expect(fn () => stockPoster()->post($newDocument, $this->user))->toThrow(StockException::class, 'sudah dikunci')
        ->and(fn () => stockPoster()->repost($receipt, $this->user, fn ($doc) => $doc->lines()->first()->update(['received_kg' => 90])))->toThrow(StockException::class, 'sudah dikunci')
        ->and(fn () => stockPoster()->void($receipt, $this->superUser, 'salah'))->toThrow(StockException::class, 'sudah dikunci');

    $december = draftReceipt($this->warehouse, $this->material, 10, '2026-12-02');
    stockPoster()->post($december, $this->user);

    expect($december->status)->toBe(DocumentStatus::Posted);
});

it('membatasi user gudang hanya pada gudangnya sendiri', function () {
    $other = Warehouse::factory()->create();
    $bound = userWithRole(Role::User, ['warehouse_id' => $other->id]);

    $receipt = draftReceipt($this->warehouse, $this->material, 100);

    expect(fn () => stockPoster()->post($receipt, $bound))->toThrow(StockException::class, 'gudang Anda sendiri');

    $boundSuper = userWithRole(Role::SuperUser, ['warehouse_id' => $other->id]);
    stockPoster()->post($receipt, $boundSuper);

    expect($receipt->status)->toBe(DocumentStatus::Posted);
});

it('hanya super user yang memfinalkan opname dan koreksi', function () {
    $adjustment = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-01', 'type' => AdjustmentType::Opening]);
    $adjustment->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'good', 'counted_kg' => 5000]);

    expect(fn () => stockPoster()->post($adjustment, $this->user))->toThrow(StockException::class, 'super user');

    stockPoster()->post($adjustment, $this->superUser);

    expect($adjustment->doc_no)->toBe('ADJ-AA-2612-0001')
        ->and(stockOf($this->warehouse, $this->material))->toBe(5000.0);
});

it('menghitung ulang stok sistem saat opname difinalkan, bukan saat dibuat', function () {
    $count = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-10', 'type' => AdjustmentType::StockCount]);
    $count->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'good', 'counted_kg' => 900]);

    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 1000, '2026-12-01'), $this->user);
    stockPoster()->post($count, $this->superUser);

    $line = $count->lines()->first();

    expect((float) $line->system_kg)->toBe(1000.0)
        ->and((float) $line->adjust_kg)->toBe(-100.0)
        ->and(stockOf($this->warehouse, $this->material))->toBe(900.0);
});

it('hanya mengizinkan satu saldo awal per gudang, sebelum ada gerakan lain', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 100), $this->user);

    $opening = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-01', 'type' => AdjustmentType::Opening]);
    $opening->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'good', 'counted_kg' => 10]);

    expect(fn () => stockPoster()->post($opening, $this->superUser))->toThrow(StockException::class, 'sebelum ada gerakan stok');
});

it('memindahkan stok antar status lewat reclass dan mengeluarkan reject lewat scrap', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 300, quality: 'reject'), $this->user);

    $reclass = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-02', 'type' => AdjustmentType::Reclass]);
    $reclass->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'reject', 'to_stock_status' => 'good', 'adjust_kg' => 100]);
    stockPoster()->post($reclass, $this->superUser);

    $scrap = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-03', 'type' => AdjustmentType::Scrap]);
    $scrap->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'reject', 'adjust_kg' => 50, 'reason' => 'rusak']);
    stockPoster()->post($scrap, $this->superUser);

    expect(stockOf($this->warehouse, $this->material))->toBe(100.0)
        ->and(stockOf($this->warehouse, $this->material, StockStatus::Reject))->toBe(150.0);
});

it('menolak koreksi tanpa alasan', function () {
    $correction = Adjustment::create(['warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-12-02', 'type' => AdjustmentType::Correction]);
    $correction->lines()->create(['material_id' => $this->material->id, 'stock_status' => 'good', 'adjust_kg' => 10]);

    expect(fn () => stockPoster()->post($correction, $this->superUser))->toThrow(StockException::class, 'Alasan');
});

it('menjaga buku stok tidak bisa diubah atau dihapus, juga lewat query langsung', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 100), $this->user);

    expect(fn () => DB::transaction(fn () => DB::table('trx_stock_ledger')->update(['qty_kg' => 1])))->toThrow(QueryException::class, 'hanya-tambah');
    expect(fn () => DB::transaction(fn () => DB::table('trx_stock_ledger')->delete()))->toThrow(QueryException::class, 'hanya-tambah');
});

it('mencatat semua perubahan dokumen di log audit yang juga tidak bisa diubah', function () {
    $receipt = draftReceipt($this->warehouse, $this->material, 100);
    stockPoster()->post($receipt, $this->user);

    $actions = DB::table('trx_audit_logs')->where('table_name', 'trx_receipts')->where('record_id', $receipt->id)->pluck('action');

    expect($actions)->toContain('create', 'post');
    expect(fn () => DB::transaction(fn () => DB::table('trx_audit_logs')->delete()))->toThrow(QueryException::class, 'hanya-tambah');
});
