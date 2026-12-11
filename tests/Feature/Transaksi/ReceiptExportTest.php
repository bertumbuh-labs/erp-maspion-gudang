<?php

use App\Enums\ReceiptSource;
use App\Enums\Role;
use App\Livewire\Transaksi\ReceiptForm;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Orders\ReceiptExport;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA', 'name' => 'Gudang Aluminium A']);
    $division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $supplier = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'Yoto Aluminium Co', 'country' => 'CN']);
    $material = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $orders = app(OrderDocuments::class);

    $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19', 'currency' => 'USD']);
    $poLine = $po->lines()->create(['line_no' => 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 50000]);
    $orders->post($po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $supplier->id, 'shipment_ref' => 'SLPT260915-3', 'doc_date' => '2026-10-25', 'container_no' => 'MSKU1234567']);
    $shipmentLine = $shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $this->warehouse->id, 'packing_list_kg' => 20000, 'pieces' => 1200]);
    $secondLine = $shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $this->warehouse->id, 'packing_list_kg' => 8000]);
    $orders->post($shipment, $this->user);

    $this->receipt = Receipt::create([
        'warehouse_id' => $this->warehouse->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::ImportShipment,
        'shipment_id' => $shipment->id, 'supplier_id' => $supplier->id, 'delivery_note_no' => 'SJ-001', 'notes' => 'Kontainer segel utuh.',
    ]);
    $this->receipt->lines()->create(['material_id' => $material->id, 'po_line_id' => $poLine->id, 'shipment_line_id' => $shipmentLine->id, 'received_kg' => 20100, 'pieces' => 1200, 'quality' => 'good']);
    $this->receipt->lines()->create(['material_id' => $material->id, 'po_line_id' => $poLine->id, 'shipment_line_id' => $secondLine->id, 'received_kg' => 7000, 'quality' => 'reject', 'quality_note' => 'Penyok di sisi kiri']);
});

it('mengekspor PDF penerimaan final', function () {
    stockPoster()->post($this->receipt, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.receipts.pdf', $this->receipt));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('content-disposition'))->toContain('PENERIMAAN-')->toContain('-AA.pdf');
    expect(AuditLog::where('action', 'export')->where('record_id', $this->receipt->id)->where('table_name', 'trx_receipts')->exists())->toBeTrue();
});

it('mengekspor Excel dengan selisih, rincian baik dan reject sebagai rumus', function () {
    stockPoster()->post($this->receipt, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.receipts.excel', $this->receipt));
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'rcp').'.xlsx';
    file_put_contents($path, $response->getContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $cells = collect($sheet->toArray(null, false, false, false))->flatten()->filter(fn ($value) => $value !== null && $value !== '');
    $formulas = $cells->filter(fn ($value) => is_string($value) && str_starts_with($value, '='));
    $calculated = collect($sheet->toArray(null, true, false, false))->flatten()->filter(fn ($value) => $value !== null && $value !== '');
    unlink($path);

    expect($cells)->toContain('BUKTI PENERIMAAN BARANG', 'SJ-001', 'SLPT260915-3', 'TOTAL', 'Baik', 'Reject')
        ->and($sheet->getDrawingCollection())->toHaveCount(0)
        ->and($formulas->count())->toBeGreaterThanOrEqual(5)
        ->and($calculated)->toContain(27100.0)->toContain(20100.0)->toContain(7000.0)->toContain(0.5);
});

it('menghitung selisih terhadap packing list dan menandai yang melebihi toleransi', function () {
    stockPoster()->post($this->receipt, $this->user);

    $data = app(ReceiptExport::class)->document($this->receipt->refresh());

    expect($data['lines'][0]['variance'])->toBe(0.5)
        ->and($data['lines'][0]['exceeds'])->toBeFalse()
        ->and($data['lines'][1]['variance'])->toBe(-12.5)
        ->and($data['lines'][1]['exceeds'])->toBeTrue()
        ->and($data['total_received'])->toBe(27100.0)
        ->and($data['total_reject'])->toBe(7000.0)
        ->and($data['total_packing'])->toBe(28000.0)
        ->and($data['total_pieces'])->toBe(1200)
        ->and($data['language'])->toBe('id');
});

it('menolak ekspor penerimaan draft dan tanpa login', function () {
    $this->actingAs($this->user)->get(route('trx.receipts.pdf', $this->receipt))->assertForbidden();
    $this->actingAs($this->user)->get(route('trx.receipts.excel', $this->receipt))->assertForbidden();

    auth()->logout();
    $this->get(route('trx.receipts.pdf', $this->receipt))->assertRedirect();
});

it('menampilkan tombol PDF dan Excel hanya pada penerimaan final', function () {
    $this->actingAs($this->user);

    Livewire::test(ReceiptForm::class, ['document' => $this->receipt->id])
        ->assertDontSee(route('trx.receipts.pdf', $this->receipt));

    stockPoster()->post($this->receipt, $this->user);

    Livewire::test(ReceiptForm::class, ['document' => $this->receipt->id])
        ->assertSee(route('trx.receipts.pdf', $this->receipt))
        ->assertSee(route('trx.receipts.excel', $this->receipt));
});
