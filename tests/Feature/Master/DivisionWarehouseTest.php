<?php

use App\Enums\Role;
use App\Livewire\Master\Divisions;
use App\Livewire\Transaksi\IssueForm;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\EditLock;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\StockException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/** @return array<int, string> */
function divisionOptionsOf(IssueForm $form, int $warehouseId): array
{
    return (fn () => $this->divisionOptions($warehouseId))->call($form);
}

beforeEach(function () {
    $this->lokal = Warehouse::factory()->create(['code' => 'AA-LOKAL']);
    $this->yapan = Warehouse::factory()->create(['code' => 'AA-YAPAN']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA', 'warehouse_id' => $this->lokal->id]);
    $this->divisionAa->warehouses()->attach($this->yapan->id);
    $this->divisionOther = Division::factory()->create(['code' => 'LAIN', 'warehouse_id' => $this->yapan->id]);
});

it('otomatis menghubungkan divisi baru ke gudang utamanya', function () {
    expect($this->divisionOther->warehouses()->pluck('md_warehouses.id')->all())->toBe([$this->yapan->id])
        ->and($this->divisionAa->warehouses()->count())->toBe(2);
});

it('menyimpan beberapa gudang untuk satu divisi dari halaman master dan mencatat audit', function () {
    actingAs(userWithRole(Role::User));
    $third = Warehouse::factory()->create(['code' => 'EKSTRA']);

    Livewire::test(Divisions::class)
        ->call('edit', $this->divisionOther->id)
        ->assertSet('form.warehouse_ids', [(string) $this->yapan->id])
        ->set('form.warehouse_ids', [(string) $third->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($this->divisionOther->warehouses()->pluck('md_warehouses.id')->sort()->values()->all())
        ->toBe(collect([$this->yapan->id, $third->id])->sort()->values()->all())
        ->and(AuditLog::where('table_name', 'md_divisions')->where('record_id', $this->divisionOther->id)->latest('id')->first()->new_values)
        ->toHaveKey('warehouses');
});

it('menampilkan divisi di dropdown pemakaian untuk setiap gudang yang terhubung', function () {
    actingAs(userWithRole(Role::User));

    foreach ([$this->lokal, $this->yapan] as $warehouse) {
        $options = divisionOptionsOf(Livewire::test(IssueForm::class)->instance(), $warehouse->id);

        expect($options)->toHaveKey($this->divisionAa->id);
    }

    $options = divisionOptionsOf(Livewire::test(IssueForm::class)->instance(), $this->lokal->id);

    expect($options)->not->toHaveKey($this->divisionOther->id);
});

it('menerima pemakaian divisi di semua gudang yang terhubung dan menolak gudang lain', function () {
    $material = Material::factory()->create();

    foreach ([$this->lokal, $this->yapan] as $warehouse) {
        draftIssue($warehouse, $this->divisionAa, $material, 10)->assertPostable();
    }

    $unlinked = Warehouse::factory()->create();

    expect(fn () => draftIssue($unlinked, $this->divisionAa, $material, 10)->assertPostable())
        ->toThrow(StockException::class, 'Divisi tidak termasuk gudang ini.');
});

it('mengizinkan user dari gudang mana pun yang terhubung mengubah baris PO divisi bersama', function () {
    $material = Material::factory()->create();
    $po = PurchaseOrder::create([
        'supplier_id' => Supplier::factory()->create()->id, 'contract_no' => 'SLPT-M2M', 'doc_date' => '2026-08-19', 'currency' => 'USD',
    ]);
    $sharedLine = $po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $material->id, 'ordered_kg' => 1000]);
    $otherLine = $po->lines()->create(['line_no' => 2, 'division_id' => $this->divisionOther->id, 'material_id' => $material->id, 'ordered_kg' => 500]);

    actingAs(userWithRole(Role::User, ['warehouse_id' => $this->yapan->id]));

    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])
        ->set('lines.0.ordered_kg', '1500')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $sharedLine->refresh()->ordered_kg)->toBe(1500.0);

    EditLock::query()->delete(); // user pertama sudah meninggalkan halaman
    actingAs(userWithRole(Role::User, ['warehouse_id' => $this->lokal->id]));

    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])
        ->set('lines.0.ordered_kg', '1800')
        ->set('lines.1.ordered_kg', '1')
        ->call('save');

    expect((float) $sharedLine->refresh()->ordered_kg)->toBe(1800.0)
        ->and((float) $otherLine->refresh()->ordered_kg)->toBe(500.0);
});
