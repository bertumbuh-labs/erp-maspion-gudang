<?php

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Livewire\Transaksi\AdjustmentForm;
use App\Livewire\Transaksi\IssueForm;
use App\Livewire\Transaksi\Notifications;
use App\Livewire\Transaksi\PeriodClosings;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Livewire\Transaksi\ReceiptForm;
use App\Livewire\Transaksi\ShipmentForm;
use App\Livewire\Transaksi\StockCard;
use App\Livewire\Transaksi\TransferForm;
use App\Models\Adjustment;
use App\Models\AppNotification;
use App\Models\Division;
use App\Models\EditLock;
use App\Models\Issue;
use App\Models\Machine;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\StockLedgerEntry;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->blg = Warehouse::factory()->create(['code' => 'BLG']);
    $this->divisionAa = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $this->machine = Machine::factory()->create(['division_id' => $this->divisionAa->id]);
    $this->supplier = Supplier::factory()->create(['code' => 'YOTO', 'currency' => 'USD']);
    $this->material = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);
    $this->admin = administrator();
});

function stockIn(Warehouse $warehouse, Material $material, float $kg, string $date = '2026-12-01'): void
{
    stockPoster()->post(draftReceipt($warehouse, $material, $kg, $date), userWithRole(Role::User));
}

it('menampilkan semua halaman transaksi untuk user login dan menolak tamu', function (string $path) {
    get($path)->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get($path)->assertOk();
})->with([
    '/stok', '/kartu-stok', '/order', '/order/baru', '/kiriman', '/kiriman/baru', '/penerimaan', '/penerimaan/baru',
    '/pemakaian', '/pemakaian/baru', '/transfer', '/transfer/baru', '/konversi', '/konversi/baru', '/opname', '/opname/baru', '/notifikasi',
]);

it('hanya super user yang membuka halaman kunci periode', function () {
    actingAs($this->user);
    get('/periode')->assertForbidden();

    actingAs($this->superUser);
    get('/periode')->assertOk();
});

it('menyimpan draft pemakaian, lalu memfinalkan dan mengurangi stok', function () {
    stockIn($this->aa, $this->material, 1000);
    actingAs($this->user);

    $page = Livewire::test(IssueForm::class)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->divisionAa->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.machine_id', (string) $this->machine->id)
        ->set('lines.0.issued_kg', '400')
        ->call('save')
        ->assertHasNoErrors();

    $issue = Issue::firstOrFail();
    $page->assertRedirect(route('trx.issues.edit', $issue->id));

    expect($issue->status)->toBe(DocumentStatus::Draft)
        ->and(stockOf($this->aa, $this->material))->toBe(1000.0);

    Livewire::test(IssueForm::class, ['document' => $issue->id])->call('post')->assertHasNoErrors();

    expect($issue->refresh()->status)->toBe(DocumentStatus::Posted)
        ->and($issue->doc_no)->toStartWith('IS-AA-')
        ->and(stockOf($this->aa, $this->material))->toBe(600.0);
});

it('menyimpan draft lalu menolak finalisasi pemakaian yang membuat stok minus', function () {
    stockIn($this->aa, $this->material, 100);
    actingAs($this->user);

    Livewire::test(IssueForm::class)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->divisionAa->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.issued_kg', '400')
        ->call('post');

    $issue = Issue::firstOrFail();

    expect($issue->status)->toBe(DocumentStatus::Draft)
        ->and(stockOf($this->aa, $this->material))->toBe(100.0);
});

it('menolak mesin yang bukan milik divisi dan validasi baris kosong', function () {
    $otherMachine = Machine::factory()->create();
    actingAs($this->user);

    Livewire::test(IssueForm::class)
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->divisionAa->id)
        ->call('save')
        ->assertHasErrors(['lines.0.material_id', 'lines.0.issued_kg']);

    Livewire::test(IssueForm::class)
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->divisionAa->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.issued_kg', '5')
        ->set('lines.0.machine_id', (string) $otherMachine->id)
        ->call('save')
        ->assertDispatched('toast');

    expect(Issue::count())->toBe(0);
});

it('mengusulkan berat dari jumlah lembar tetapi menandainya', function () {
    $material = Material::factory()->create(['weight_per_piece_kg' => 12.5, 'weight_override' => true]);
    actingAs($this->user);

    Livewire::test(IssueForm::class)
        ->set('lines.0.material_id', $material->id)
        ->set('lines.0.pieces', '8')
        ->assertSet('lines.0.issued_kg', '100')
        ->assertSet('lines.0._suggested', true)
        ->set('lines.0.issued_kg', '99')
        ->assertSet('lines.0._suggested', false);
});

it('mengisi baris penerimaan dari packing list kiriman dan menunggu berat timbang', function () {
    $po = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'C-1', 'doc_date' => '2026-11-01', 'currency' => 'USD']);
    $poLine = $po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 20000]);
    app(OrderDocuments::class)->post($po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'C-1-1', 'doc_date' => '2026-12-01']);
    $shipmentLine = $shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 20000]);
    app(OrderDocuments::class)->post($shipment, $this->user);

    actingAs($this->user);

    $page = Livewire::test(ReceiptForm::class)
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.shipment_id', (string) $shipment->id)
        ->assertSet('lines.0.shipment_line_id', (string) $shipmentLine->id)
        ->assertSet('lines.0.material_id', (string) $this->material->id)
        ->assertSet('lines.0.received_kg', '')
        ->assertSet('header.supplier_id', (string) $this->supplier->id);

    $page->call('save')->assertHasErrors(['lines.0.received_kg']);

    $page->set('lines.0.received_kg', '19700')->call('post');

    $receipt = Receipt::firstOrFail();

    expect($receipt->status)->toBe(DocumentStatus::Posted)
        ->and($receipt->doc_no)->toStartWith('GR-AA-')
        ->and(stockOf($this->aa, $this->material))->toBe(19700.0)
        ->and($receipt->lines()->first()->po_line_id)->toBe($poLine->id);
});

it('mengubah penerimaan posted lewat form dan membuat jurnal pembalik', function () {
    $receipt = draftReceipt($this->aa, $this->material, 1000);
    stockPoster()->post($receipt, $this->user);
    $lineId = $receipt->lines()->value('id');
    actingAs($this->user);

    Livewire::test(ReceiptForm::class, ['document' => $receipt->id])
        ->set('lines.0.received_kg', '900')
        ->call('save')
        ->assertHasNoErrors();

    expect(stockOf($this->aa, $this->material))->toBe(900.0)
        ->and($receipt->refresh()->status)->toBe(DocumentStatus::Posted)
        ->and($receipt->lines()->value('id'))->toBe($lineId)
        ->and(StockLedgerEntry::where('is_reversal', true)->count())->toBe(1);
});

it('hanya super user yang membatalkan dokumen posted, dengan alasan', function () {
    $receipt = draftReceipt($this->aa, $this->material, 1000);
    stockPoster()->post($receipt, $this->user);

    actingAs($this->user);
    Livewire::test(ReceiptForm::class, ['document' => $receipt->id])->set('reason', 'salah input')->call('void')->assertForbidden();

    EditLock::query()->delete(); // user biasa sudah meninggalkan halaman
    actingAs($this->superUser);
    Livewire::test(ReceiptForm::class, ['document' => $receipt->id])->call('void')->assertDispatched('toast');
    expect($receipt->refresh()->status)->toBe(DocumentStatus::Posted);

    Livewire::test(ReceiptForm::class, ['document' => $receipt->id])->set('reason', 'salah input')->call('void');

    expect($receipt->refresh()->status)->toBe(DocumentStatus::Void)
        ->and(stockOf($this->aa, $this->material))->toBe(0.0);
});

it('menghapus draft tetapi tidak dokumen posted', function () {
    $draft = draftReceipt($this->aa, $this->material, 100);
    $posted = draftReceipt($this->aa, $this->material, 100);
    stockPoster()->post($posted, $this->user);
    actingAs($this->user);

    Livewire::test(ReceiptForm::class, ['document' => $draft->id])->call('discard')->assertRedirect(route('trx.receipts.index'));
    expect(Receipt::find($draft->id))->toBeNull();

    Livewire::test(ReceiptForm::class, ['document' => $posted->id])->call('discard')->assertDispatched('toast');
    expect(Receipt::find($posted->id))->not->toBeNull();
});

it('membatasi user gudang pada gudangnya sendiri tetapi tetap boleh melihat gudang lain', function () {
    $blgUser = userWithRole(Role::User, ['warehouse_id' => $this->blg->id]);
    $receipt = draftReceipt($this->aa, $this->material, 100);
    actingAs($blgUser);

    get(route('trx.receipts.edit', $receipt->id))->assertOk();

    Livewire::test(ReceiptForm::class, ['document' => $receipt->id])
        ->set('lines.0.received_kg', '1')
        ->call('save')
        ->assertForbidden();

    Livewire::test(IssueForm::class)
        ->assertSet('header.warehouse_id', (string) $this->blg->id);
});

it('membuat PO lewat form, menolak kontrak ganda, dan memfinalkan tanpa gudang', function () {
    actingAs($this->user);

    $fill = fn () => Livewire::test(PurchaseOrderForm::class)
        ->set('header.supplier_id', (string) $this->supplier->id)
        ->set('header.contract_no', 'SLPT260915')
        ->set('lines.0.division_id', (string) $this->divisionAa->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.ordered_kg', '30000');

    $fill()->call('post');

    $po = PurchaseOrder::firstOrFail();

    expect($po->status)->toBe(DocumentStatus::Posted)
        ->and($po->doc_no)->toStartWith('PO-')
        ->and($po->currency)->toBe('USD')
        ->and((string) $po->lines()->first()->received_before_golive_kg)->toBe('0.000');

    $fill()->call('save')->assertHasErrors(['header.contract_no']);
    expect(PurchaseOrder::count())->toBe(1);
});

it('menutup sisa order hanya untuk super user dan memberi tahu administrator', function () {
    $po = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'C-9', 'doc_date' => '2026-11-01', 'currency' => 'USD']);
    $line = $po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 10000]);
    app(OrderDocuments::class)->post($po, $this->user);

    actingAs($this->user);
    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])->call('openClose', $line->id)->assertForbidden();

    actingAs($this->superUser);
    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])
        ->call('openClose', $line->id)
        ->assertSet('closeKg', '10000')
        ->set('closeReason', 'supplier tidak sanggup kirim')
        ->call('saveClose')
        ->assertHasNoErrors()
        ->assertSet('closingLineId', null);

    expect((float) $line->refresh()->closed_short_kg)->toBe(10000.0);

    actingAs($this->admin);
    Livewire::test(Notifications::class)->assertSee('supplier tidak sanggup kirim');

    $notification = AppNotification::firstOrFail();
    Livewire::test(Notifications::class)->call('markRead', $notification->id);
    expect($notification->refresh()->read_at)->not->toBeNull();

    actingAs($this->user);
    Livewire::test(Notifications::class)->assertDontSee('supplier tidak sanggup kirim');
});

it('membuat kiriman dari baris PO dan mengisi bahan serta gudang otomatis', function () {
    $po = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'C-5', 'doc_date' => '2026-11-01', 'currency' => 'USD']);
    $line = $po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 20000]);
    app(OrderDocuments::class)->post($po, $this->user);
    actingAs($this->user);

    Livewire::test(ShipmentForm::class)
        ->set('header.supplier_id', (string) $this->supplier->id)
        ->set('header.shipment_ref', 'C-5-1')
        ->set('lines.0.po_line_id', (string) $line->id)
        ->assertSet('lines.0.material_id', (string) $this->material->id)
        ->assertSet('lines.0.warehouse_id', (string) $this->aa->id)
        ->set('lines.0.packing_list_kg', '20000')
        ->call('post');

    $shipment = Shipment::firstOrFail();

    expect($shipment->status)->toBe(DocumentStatus::Posted)
        ->and($shipment->doc_no)->toStartWith('SHP-');
});

it('menolak baris kiriman yang memakai baris PO supplier lain', function () {
    $otherSupplier = Supplier::factory()->create();
    $po = PurchaseOrder::create(['supplier_id' => $otherSupplier->id, 'contract_no' => 'X-1', 'doc_date' => '2026-11-01', 'currency' => 'USD']);
    $line = $po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 100]);
    actingAs($this->user);

    Livewire::test(ShipmentForm::class)
        ->set('header.supplier_id', (string) $this->supplier->id)
        ->set('header.shipment_ref', 'S-1')
        ->set('lines.0.po_line_id', (string) $line->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.warehouse_id', (string) $this->aa->id)
        ->set('lines.0.packing_list_kg', '100')
        ->call('save')
        ->assertDispatched('toast');

    expect(Shipment::count())->toBe(0);
});

it('membuat transfer antar gudang oleh user gudang asal', function () {
    stockIn($this->aa, $this->material, 1000);
    $aaUser = userWithRole(Role::User, ['warehouse_id' => $this->aa->id]);
    actingAs($aaUser);

    Livewire::test(TransferForm::class)
        ->assertSet('header.from_warehouse_id', (string) $this->aa->id)
        ->set('header.to_warehouse_id', (string) $this->aa->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.qty_kg', '300')
        ->call('save')
        ->assertHasErrors(['header.to_warehouse_id']);

    Livewire::test(TransferForm::class)
        ->set('header.to_warehouse_id', (string) $this->blg->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.qty_kg', '300')
        ->call('post');

    expect(Transfer::firstOrFail()->status)->toBe(DocumentStatus::Posted)
        ->and(stockOf($this->aa, $this->material))->toBe(700.0)
        ->and(stockOf($this->blg, $this->material))->toBe(300.0);
});

it('mengizinkan user membuat draft opname tetapi hanya super user yang memfinalkan', function () {
    stockIn($this->aa, $this->material, 1000);

    $fill = fn () => Livewire::test(AdjustmentForm::class)
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.type', 'stock_count')
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.counted_kg', '950');

    actingAs($this->user);
    $fill()->call('save')->assertHasNoErrors();
    $adjustment = Adjustment::firstOrFail();

    Livewire::test(AdjustmentForm::class, ['document' => $adjustment->id])->call('post')->assertForbidden();
    expect($adjustment->refresh()->status)->toBe(DocumentStatus::Draft);

    EditLock::query()->delete(); // user biasa sudah meninggalkan halaman
    actingAs($this->superUser);
    Livewire::test(AdjustmentForm::class, ['document' => $adjustment->id])->call('post');

    expect($adjustment->refresh()->status)->toBe(DocumentStatus::Posted)
        ->and(stockOf($this->aa, $this->material))->toBe(950.0);
});

it('mewajibkan alasan pada koreksi dan menyembunyikan kolom yang tidak relevan', function () {
    actingAs($this->superUser);

    Livewire::test(AdjustmentForm::class)
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.type', 'correction')
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.adjust_kg', '-50')
        ->call('save')
        ->assertHasErrors(['lines.0.reason'])
        ->assertDontSee('Hasil hitung fisik')
        ->set('lines.0.reason', 'salah hitung')
        ->call('save')
        ->assertHasNoErrors();
});

it('menampilkan kartu stok dengan saldo berjalan dan menandai jurnal pembalik', function () {
    $receipt = draftReceipt($this->aa, $this->material, 1000, '2026-12-01');
    stockPoster()->post($receipt, $this->user);
    stockPoster()->post(draftIssue($this->aa, $this->divisionAa, $this->material, 300, '2026-12-02'), $this->user);
    actingAs($this->user);

    Livewire::withQueryParams(['gudang' => $this->aa->id, 'bahan' => $this->material->id])
        ->test(StockCard::class)
        ->assertSee('1.000,000')
        ->assertSee('700,000')
        ->assertSee($receipt->doc_no);

    stockPoster()->void($receipt->refresh(), $this->superUser, 'salah', allowNegative: true);

    Livewire::withQueryParams(['gudang' => $this->aa->id, 'bahan' => $this->material->id])
        ->test(StockCard::class)
        ->assertSee('(pembalik)');
});

it('menolak finalisasi dan simpan dokumen stok ke periode yang sudah terkunci', function () {
    $draft = draftReceipt($this->aa, $this->material, 100, now()->startOfMonth()->subMonth()->toDateString());
    PeriodClosing::create(['warehouse_id' => $this->aa->id, 'period' => $draft->doc_date->format('Y-m'), 'closed_at' => now()]);
    actingAs($this->user);

    Livewire::test(ReceiptForm::class, ['document' => $draft->id])->call('post')->assertDispatched('toast');
    expect($draft->refresh()->status)->toBe(DocumentStatus::Draft);

    Livewire::test(ReceiptForm::class, ['document' => $draft->id])->set('lines.0.received_kg', '5')->call('save')->assertDispatched('toast');
    expect((float) $draft->lines()->first()->received_kg)->toBe(100.0);
});

it('menolak penguncian bila masih ada draft dan hanya administrator yang membuka kembali', function () {
    $period = now()->format('Y-m');
    draftReceipt($this->aa, $this->material, 100, now()->toDateString());
    actingAs($this->superUser);

    Livewire::test(PeriodClosings::class)->call('lock', $this->aa->id, $period);
    expect(PeriodClosing::count())->toBe(0);

    Receipt::query()->delete();
    Livewire::test(PeriodClosings::class)->call('lock', $this->aa->id, $period);
    expect(PeriodClosing::count())->toBe(1);

    Livewire::test(PeriodClosings::class)->call('openReopen', $this->aa->id, $period)->assertForbidden();

    actingAs($this->admin);
    Livewire::test(PeriodClosings::class)
        ->call('openReopen', $this->aa->id, $period)
        ->call('reopen')
        ->assertHasErrors(['reopenReason'])
        ->set('reopenReason', 'koreksi opname')
        ->call('reopen')
        ->assertHasNoErrors();

    expect(PeriodClosing::firstOrFail()->reopened_at)->not->toBeNull();
});
