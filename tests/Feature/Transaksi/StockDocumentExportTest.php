<?php

use App\Enums\AdjustmentType;
use App\Enums\Role;
use App\Livewire\Transaksi\IssueForm;
use App\Models\Adjustment;
use App\Models\AuditLog;
use App\Models\Conversion;
use App\Models\Division;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductionReturn;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\Orders\StockDocumentData;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA', 'name' => 'Gudang A']);
    $this->destination = Warehouse::factory()->create(['code' => 'BLG', 'name' => 'Gudang B']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->machine = Machine::factory()->create(['division_id' => $this->division->id, 'code' => 'MC-01']);
    $this->product = Product::factory()->create(['name' => 'Panci 24']);
    $this->material = Material::factory()->create();
    $this->other = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);

    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 10000, '2026-12-01'), $this->user);
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 500, '2026-12-01', 'reject'), $this->user);
});

/**
 * Membuat dokumen final menurut jenisnya. Mengembalikan dokumen dan awalan rute unduhan.
 *
 * @return array{0: Model, 1: string, 2: string}
 */
function finalStockDocument(string $kind, bool $post = true): array
{
    $test = test();
    $date = '2026-12-05';

    switch ($kind) {
        case 'issue':
            $document = draftIssue($test->warehouse, $test->division, $test->material, 1250.5, $date);
            $document->update(['shift' => 2, 'notes' => 'Produksi panci.']);
            $document->lines()->update(['machine_id' => $test->machine->id, 'product_id' => $test->product->id, 'pieces' => 40]);
            $prefix = 'issues';
            $title = 'BUKTI PEMAKAIAN BAHAN';
            break;
        case 'transfer':
            $document = Transfer::create(['from_warehouse_id' => $test->warehouse->id, 'to_warehouse_id' => $test->destination->id, 'doc_date' => $date]);
            $document->lines()->create(['material_id' => $test->material->id, 'qty_kg' => 300, 'stock_status' => 'good']);
            $document->lines()->create(['material_id' => $test->material->id, 'qty_kg' => 100, 'stock_status' => 'reject']);
            $prefix = 'transfers';
            $title = 'BUKTI TRANSFER ANTAR GUDANG';
            break;
        case 'return':
            $document = ProductionReturn::create(['warehouse_id' => $test->warehouse->id, 'division_id' => $test->division->id, 'doc_date' => $date]);
            $document->lines()->create(['issued_material_id' => $test->material->id, 'material_id' => $test->material->id, 'returned_kg' => 80, 'quality' => 'good']);
            $document->lines()->create(['issued_material_id' => $test->material->id, 'material_id' => $test->other->id, 'returned_kg' => 20, 'quality' => 'reject']);
            $prefix = 'returns';
            $title = 'BUKTI RETUR PRODUKSI';
            break;
        case 'conversion':
            $document = Conversion::create(['warehouse_id' => $test->warehouse->id, 'doc_date' => $date, 'source_material_id' => $test->material->id, 'stock_status' => 'good', 'source_kg' => 1000]);
            $document->lines()->create(['material_id' => $test->other->id, 'result_kg' => 900]);
            $document->recalculateScrap();
            $prefix = 'conversions';
            $title = 'BUKTI KONVERSI BAHAN';
            break;
        case 'count':
            $document = Adjustment::create(['warehouse_id' => $test->warehouse->id, 'doc_date' => $date, 'type' => AdjustmentType::StockCount]);
            $document->lines()->create(['material_id' => $test->material->id, 'stock_status' => 'good', 'counted_kg' => 9900]);
            $prefix = 'adjustments';
            $title = 'BERITA ACARA OPNAME STOK';
            break;
        case 'correction':
            $document = Adjustment::create(['warehouse_id' => $test->warehouse->id, 'doc_date' => $date, 'type' => AdjustmentType::Correction]);
            $document->lines()->create(['material_id' => $test->material->id, 'stock_status' => 'good', 'adjust_kg' => 10, 'reason' => 'Salah timbang']);
            $prefix = 'adjustments';
            $title = 'BUKTI KOREKSI STOK';
            break;
        case 'scrap':
            $document = Adjustment::create(['warehouse_id' => $test->warehouse->id, 'doc_date' => $date, 'type' => AdjustmentType::Scrap]);
            $document->lines()->create(['material_id' => $test->material->id, 'stock_status' => 'reject', 'adjust_kg' => 50, 'reason' => 'Rusak']);
            $prefix = 'adjustments';
            $title = 'BERITA ACARA AFALAN / BARANG RUSAK';
            break;
        default:
            $document = Adjustment::create(['warehouse_id' => $test->warehouse->id, 'doc_date' => $date, 'type' => AdjustmentType::Reclass]);
            $document->lines()->create(['material_id' => $test->material->id, 'stock_status' => 'reject', 'to_stock_status' => 'good', 'adjust_kg' => 100]);
            $prefix = 'adjustments';
            $title = 'BUKTI PINDAH STATUS STOK';
    }

    if ($post) {
        stockPoster()->post($document, $test->superUser);
        $document->refresh();
    }

    return [$document, $prefix, $title];
}

$kinds = ['issue', 'transfer', 'return', 'conversion', 'count', 'correction', 'scrap', 'reclass'];

it('mengekspor PDF dokumen stok final dan mencatatnya di log audit', function (string $kind) {
    [$document, $prefix] = finalStockDocument($kind);

    $response = $this->actingAs($this->user)->get(route("trx.{$prefix}.pdf", $document));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('content-disposition'))->toContain($document->doc_no);
    expect(AuditLog::where('action', 'export')->where('record_id', $document->id)->where('table_name', $document->getTable())->exists())->toBeTrue();
})->with($kinds);

it('mengekspor Excel polos dengan judul, nomor dokumen, dan rumus total', function (string $kind) {
    [$document, $prefix, $title] = finalStockDocument($kind);

    $response = $this->actingAs($this->user)->get(route("trx.{$prefix}.excel", $document));
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'sd').'.xlsx';
    file_put_contents($path, $response->getContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $cells = collect($sheet->toArray(null, false, false, false))->flatten()->filter(fn ($value) => $value !== null && $value !== '');
    unlink($path);

    expect($cells)->toContain($title, $document->doc_no, 'TOTAL')
        ->and($cells->contains(fn ($value) => is_string($value) && str_starts_with($value, '=SUM(')))->toBeTrue()
        ->and($sheet->getDrawingCollection())->toHaveCount(0);
})->with($kinds);

it('menolak ekspor dokumen draft dan tamu', function (string $kind) {
    [$document, $prefix] = finalStockDocument($kind, post: false);

    $this->actingAs($this->user)->get(route("trx.{$prefix}.pdf", $document))->assertForbidden();
    $this->actingAs($this->user)->get(route("trx.{$prefix}.excel", $document))->assertForbidden();

    auth()->logout();
    $this->get(route("trx.{$prefix}.pdf", $document))->assertRedirect();
})->with($kinds);

it('menyusun isi pemakaian dengan mesin, produk, lembar, dan total berat', function () {
    [$document] = finalStockDocument('issue');

    $data = app(StockDocumentData::class)->build($document);

    expect($data['title'])->toBe('BUKTI PEMAKAIAN BAHAN')
        ->and($data['rows'][0]['machine'])->toBe('MC-01')
        ->and($data['rows'][0]['product'])->toBe('Panci 24')
        ->and($data['rows'][0]['pieces'])->toBe(40)
        ->and($data['rows'][0]['kg'])->toBe(1250.5)
        ->and($data['signatures'])->toBe(['Petugas Gudang', 'Penerima (Produksi)', 'Mengetahui'])
        ->and(collect($data['details'])->firstWhere(0, 'Shift')[1])->toBe('2');
});

it('menyusun isi retur dengan dampak stok sesuai bahan yang kembali', function () {
    [$document] = finalStockDocument('return');

    $rows = app(StockDocumentData::class)->build($document)['rows'];

    expect($rows[0]['effect'])->toBe('Kurangi pemakaian')
        ->and($rows[1]['effect'])->toBe('Masuk stok baru')
        ->and($rows[1]['quality'])->toBe('Reject');
});

it('menyusun ringkasan konversi dengan afalan dan rendemen', function () {
    [$document] = finalStockDocument('conversion');

    $data = app(StockDocumentData::class)->build($document);

    expect($data['summary'])->toBe([
        ['Berat bahan asal', 1000.0, 'kg'],
        ['Total berat hasil', 900.0, 'kg'],
        ['Afalan', 100.0, 'kg'],
        ['Rendemen', 90.0, 'pct'],
    ])->and($data['rows'][0]['share'])->toBe(90.0);
});

it('menyusun opname dengan stok sistem, hitung fisik, dan selisih', function () {
    [$document] = finalStockDocument('count');

    $data = app(StockDocumentData::class)->build($document);

    expect(collect($data['columns'])->pluck('key')->all())->toContain('system', 'counted', 'adjust')
        ->and($data['rows'][0]['system'])->toBe(10000.0)
        ->and($data['rows'][0]['counted'])->toBe(9900.0)
        ->and($data['rows'][0]['adjust'])->toBe(-100.0)
        ->and($data['signatures'])->toBe(['Petugas Hitung', 'Kepala Gudang', 'Mengetahui']);
});

it('menampilkan tombol PDF dan Excel hanya pada dokumen final', function () {
    [$document, $prefix] = finalStockDocument('issue', post: false);
    $this->actingAs($this->user);

    Livewire::test(IssueForm::class, ['document' => $document->id])
        ->assertDontSee(route("trx.{$prefix}.pdf", $document));

    stockPoster()->post($document, $this->user);

    Livewire::test(IssueForm::class, ['document' => $document->id])
        ->assertSee(route("trx.{$prefix}.pdf", $document))
        ->assertSee(route("trx.{$prefix}.excel", $document));
});
