<?php

use App\Enums\Role;
use App\Livewire\Transaksi\ShipmentForm;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Orders\ShipmentExport;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $division = Division::factory()->create(['warehouse_id' => $warehouse->id]);
    $this->supplier = Supplier::factory()->create([
        'code' => 'YOTO', 'name' => 'Yoto Aluminium Co', 'country' => 'CN', 'currency' => 'USD', 'contact_name' => 'Mr. Li',
    ]);
    $material = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->orders = app(OrderDocuments::class);

    $po = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19', 'currency' => 'USD']);
    $poLine = $po->lines()->create(['line_no' => 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 50000, 'unit_price_per_ton' => 2450]);
    $this->orders->post($po, $this->user);

    $this->shipment = Shipment::create([
        'supplier_id' => $this->supplier->id, 'shipment_ref' => 'SLPT260915-3', 'doc_date' => '2026-10-25',
        'container_no' => 'MSKU1234567', 'bl_no' => 'BL-778', 'etd_date' => '2026-10-25', 'eta_date' => '2026-11-20', 'notes' => 'Kontainer 40 feet.',
    ]);
    $this->shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $warehouse->id, 'packing_list_kg' => 20000, 'pieces' => 1200]);
    $this->shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $warehouse->id, 'packing_list_kg' => 8000]);
});

it('mengekspor PDF kiriman final dengan kop perusahaan', function () {
    $this->orders->post($this->shipment, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.shipments.pdf', $this->shipment));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('content-disposition'))->toContain('KIRIMAN-SHP-2610-0001-YOTO.pdf');
    expect(AuditLog::where('action', 'export')->where('record_id', $this->shipment->id)->where('table_name', 'trx_shipments')->exists())->toBeTrue();
});

it('mengekspor Excel sederhana dengan baris dan rumus total', function () {
    $this->orders->post($this->shipment, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.shipments.excel', $this->shipment));
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'shp').'.xlsx';
    file_put_contents($path, $response->getContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $values = collect($sheet->toArray(null, false, false, false))->flatten()->filter()->values();
    $formulas = collect($sheet->toArray(null, false, false, false))->flatten()->filter(fn ($value) => is_string($value) && str_starts_with($value, '='));
    unlink($path);

    expect($values)->toContain('SHIPMENT / PACKING LIST', 'Yoto Aluminium Co', 'SHP-2610-0001', 'SLPT260915-3', 'MSKU1234567', 'SLPT260915', 'TOTAL')
        ->and($sheet->getDrawingCollection())->toHaveCount(0)
        ->and($values->contains(20.0))->toBeTrue()
        ->and($formulas)->not->toBeEmpty();
});

it('menghitung berat dalam MT, lembar, dan total', function () {
    $this->orders->post($this->shipment, $this->user);

    $data = app(ShipmentExport::class)->document($this->shipment->refresh());

    expect($data['language'])->toBe('en')
        ->and($data['lines'][0]['quantity'])->toBe(20.0)
        ->and($data['lines'][0]['contract'])->toBe('SLPT260915')
        ->and($data['lines'][1]['pieces'])->toBeNull()
        ->and($data['total_pieces'])->toBe(1200)
        ->and($data['total_quantity'])->toBe(28.0);
});

it('memakai bahasa Indonesia untuk supplier lokal', function () {
    $this->supplier->update(['country' => 'ID']);
    $this->orders->post($this->shipment, $this->user);

    $data = app(ShipmentExport::class)->document($this->shipment->refresh());

    expect($data['language'])->toBe('id')->and($data['labels']['title'])->toBe('KIRIMAN / PACKING LIST');
});

it('menolak ekspor kiriman yang masih draft dan tanpa login', function () {
    $this->actingAs($this->user)->get(route('trx.shipments.pdf', $this->shipment))->assertForbidden();
    $this->actingAs($this->user)->get(route('trx.shipments.excel', $this->shipment))->assertForbidden();

    auth()->logout();
    $this->get(route('trx.shipments.pdf', $this->shipment))->assertRedirect();
});

it('menampilkan tombol PDF dan Excel hanya pada kiriman final', function () {
    $this->actingAs($this->user);

    Livewire::test(ShipmentForm::class, ['document' => $this->shipment->id])
        ->assertDontSee(route('trx.shipments.pdf', $this->shipment));

    $this->orders->post($this->shipment, $this->user);

    Livewire::test(ShipmentForm::class, ['document' => $this->shipment->id])
        ->assertSee(route('trx.shipments.pdf', $this->shipment))
        ->assertSee(route('trx.shipments.excel', $this->shipment));
});
