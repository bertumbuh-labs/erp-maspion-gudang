<?php

use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Orders\PurchaseOrderExport;
use App\Support\CompanyProfile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $division = Division::factory()->create(['warehouse_id' => $warehouse->id]);
    $this->supplier = Supplier::factory()->create([
        'code' => 'YOTO', 'name' => 'Yoto Aluminium Co', 'country' => 'CN', 'currency' => 'USD',
        'contact_name' => 'Mr. Li', 'contact_email' => 'li@yoto.example',
    ]);
    $material = Material::factory()->create();
    $this->user = userWithRole(Role::User);

    $this->po = PurchaseOrder::create([
        'supplier_id' => $this->supplier->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19',
        'currency' => 'USD', 'payment_terms' => 'L/C at sight', 'notes' => 'Packing in wooden pallets.',
    ]);
    $this->po->lines()->create(['line_no' => 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 30000, 'unit_price_per_ton' => 2450.5]);
    $this->po->lines()->create(['line_no' => 2, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 10000, 'unit_price_per_ton' => null]);
});

it('mengekspor PDF order final dengan kop perusahaan', function () {
    app(OrderDocuments::class)->post($this->po, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.orders.pdf', $this->po));

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('content-disposition'))->toContain('PO-PO-2608-0001-YOTO.pdf');
    expect(AuditLog::where('action', 'export')->where('record_id', $this->po->id)->exists())->toBeTrue();
});

it('mengekspor Excel dengan kop, baris, dan rumus total', function () {
    app(OrderDocuments::class)->post($this->po, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.orders.excel', $this->po));
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'po').'.xlsx';
    file_put_contents($path, $response->getContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $values = collect($sheet->toArray(null, false, false, false))->flatten()->filter()->values();
    unlink($path);

    expect($values)->toContain('PT Maspion', 'PURCHASE ORDER', 'Yoto Aluminium Co', 'PO-2608-0001', 'SLPT260915', 'TOTAL')
        ->and($sheet->getDrawingCollection())->toHaveCount(0)
        ->and(collect($sheet->toArray(null, false, false, false))->flatten()->contains(30.0))->toBeTrue();
});

it('menghitung jumlah, nilai, dan total dalam MT', function () {
    app(OrderDocuments::class)->post($this->po, $this->user);

    $data = app(PurchaseOrderExport::class)->document($this->po->refresh());

    expect($data['language'])->toBe('en')
        ->and($data['lines'][0]['quantity'])->toBe(30.0)
        ->and($data['lines'][0]['amount'])->toBe(73515.0)
        ->and($data['lines'][1]['amount'])->toBeNull()
        ->and($data['total_quantity'])->toBe(40.0)
        ->and($data['total_amount'])->toBe(73515.0);
});

it('memakai bahasa Indonesia untuk supplier lokal', function () {
    $this->supplier->update(['country' => 'ID']);
    app(OrderDocuments::class)->post($this->po, $this->user);

    $data = app(PurchaseOrderExport::class)->document($this->po->refresh());

    expect($data['language'])->toBe('id')->and($data['labels']['title'])->toBe('ORDER PEMBELIAN');
});

it('menolak ekspor order yang masih draft', function () {
    $this->actingAs($this->user)->get(route('trx.orders.pdf', $this->po))->assertForbidden();
    $this->actingAs($this->user)->get(route('trx.orders.excel', $this->po))->assertForbidden();
});

it('menolak ekspor tanpa login', function () {
    $this->get(route('trx.orders.pdf', $this->po))->assertRedirect();
});

it('menampilkan tombol PDF dan Excel hanya pada order final', function () {
    $this->actingAs($this->user);

    Livewire::test(PurchaseOrderForm::class, ['document' => $this->po->id])
        ->assertDontSee(route('trx.orders.pdf', $this->po));

    app(OrderDocuments::class)->post($this->po, $this->user);

    Livewire::test(PurchaseOrderForm::class, ['document' => $this->po->id])
        ->assertSee(route('trx.orders.pdf', $this->po))
        ->assertSee(route('trx.orders.excel', $this->po));
});

it('memangkas logo menjadi PNG', function () {
    expect(CompanyProfile::logoPng())->toStartWith("\x89PNG")->and(CompanyProfile::logoRatio())->toBeBetween(0.5, 1.5);
});

it('menyertakan kolom divisi, type, size, alloy, temp, dan qty pada data ekspor', function () {
    $material = Material::factory()->create([
        'alloy_id' => Alloy::factory()->create(['code' => '1100']),
        'temper_id' => Temper::factory()->create(['code' => 'H0']),
        'thickness_mm' => 0.4, 'diameter_mm' => 315,
    ]);
    $division = Division::factory()->create(['name' => 'AA Local', 'warehouse_id' => Warehouse::factory()]);
    $this->po->lines()->create(['line_no' => 3, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 5500]);
    app(OrderDocuments::class)->post($this->po, $this->user);

    $line = collect(app(PurchaseOrderExport::class)->document($this->po->refresh())['lines'])->last();

    expect($line)->toMatchArray(['division' => 'AA LOCAL', 'type' => 'CC', 'size' => '0.40 x 315', 'alloy' => '1100', 'temper' => 'H0', 'quantity' => 5.5]);

    $this->supplier->update(['country' => 'ID']);
    $local = collect(app(PurchaseOrderExport::class)->document($this->po->refresh())['lines'])->last();

    expect($local['size'])->toBe('0,40 x 315');
});

it('menaruh kolom tabel di Excel sesuai urutan NO, PO DIVISI, TYPE, SIZE, ALLOY, TEMP, ORDER QTY', function () {
    app(OrderDocuments::class)->post($this->po, $this->user);

    $response = $this->actingAs($this->user)->get(route('trx.orders.excel', $this->po));
    $path = tempnam(sys_get_temp_dir(), 'po').'.xlsx';
    file_put_contents($path, $response->getContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    $rows = $sheet->toArray(null, false, false, false);
    $header = collect($rows)->first(fn (array $row) => $row[0] === 'No.');

    expect(array_slice($header, 0, 7))->toBe(['No.', 'PO DIVISION', 'TYPE', 'SIZE (MM)', 'ALLOY', 'TEMP', 'ORDER QTY (MT)']);
});
