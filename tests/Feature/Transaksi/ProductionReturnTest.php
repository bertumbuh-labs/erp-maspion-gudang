<?php

use App\Enums\DocumentStatus;
use App\Enums\MovementType;
use App\Enums\Role;
use App\Enums\StockStatus;
use App\Livewire\Transaksi\PeriodClosings;
use App\Livewire\Transaksi\ProductionReturnForm;
use App\Models\Division;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\ProductionReturn;
use App\Models\StockLedgerEntry;
use App\Models\Warehouse;
use App\Support\StockException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->material = Material::factory()->create();
    $this->blank = Material::factory()->create();
    $this->user = userWithRole(Role::User, ['warehouse_id' => $this->warehouse->id]);
});

/**
 * @param  array<int, array{issued: Material, returned: Material, kg: float, quality?: string}>  $lines
 */
function draftProductionReturn(Warehouse $warehouse, array $lines, string $date = '2026-12-03', ?Division $division = null): ProductionReturn
{
    $return = ProductionReturn::create([
        'warehouse_id' => $warehouse->id,
        'division_id' => $division?->id,
        'doc_date' => $date,
    ]);

    foreach ($lines as $line) {
        $return->lines()->create([
            'issued_material_id' => $line['issued']->id,
            'material_id' => $line['returned']->id,
            'returned_kg' => $line['kg'],
            'quality' => $line['quality'] ?? 'good',
        ]);
    }

    return $return;
}

function usedKg(Material $material, ?Division $division = null): float
{
    return (float) DB::table('vw_monthly_usage')->where('material_id', $material->id)
        ->when($division, fn ($query) => $query->where('division_id', $division->id))
        ->sum('used_kg');
}

it('mengurangi pemakaian saat bahan yang sama kembali dalam kondisi baik', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500), $this->user);
    $return = draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 10]], division: $this->division);
    stockPoster()->post($return, $this->user);

    expect($return->refresh()->doc_no)->toStartWith('RET-AA-')
        ->and(stockOf($this->warehouse, $this->material))->toBe(110.0)
        ->and(usedKg($this->material))->toBe(490.0)
        ->and(usedKg($this->material, $this->division))->toBe(490.0)
        ->and(StockLedgerEntry::where('movement_type', MovementType::Return->value)->count())->toBe(1);
});

it('mencatat bahan yang berubah bentuk sebagai stok bahan hasil tanpa mengurangi pemakaian', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500), $this->user);
    stockPoster()->post(draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->blank, 'kg' => 9.2]]), $this->user);

    expect(stockOf($this->warehouse, $this->blank))->toBe(9.2)
        ->and(usedKg($this->material))->toBe(500.0)
        ->and(usedKg($this->blank))->toBe(0.0)
        ->and(StockLedgerEntry::where('movement_type', MovementType::Return->value)->count())->toBe(0);
});

it('tidak mengurangi pemakaian bila bahan kembali dalam kondisi reject', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500), $this->user);
    stockPoster()->post(draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 10, 'quality' => 'reject']]), $this->user);

    expect(usedKg($this->material))->toBe(500.0)
        ->and(stockOf($this->warehouse, $this->material, StockStatus::Reject))->toBe(10.0);
});

it('menangani satu dokumen dengan bahan utuh dan bahan berubah bentuk sekaligus', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500), $this->user);
    stockPoster()->post(draftProductionReturn($this->warehouse, [
        ['issued' => $this->material, 'returned' => $this->material, 'kg' => 6],
        ['issued' => $this->material, 'returned' => $this->blank, 'kg' => 4],
    ]), $this->user);

    expect(usedKg($this->material))->toBe(494.0)
        ->and(stockOf($this->warehouse, $this->material))->toBe(106.0)
        ->and(stockOf($this->warehouse, $this->blank))->toBe(4.0);
});

it('menghitung rata-rata pemakaian untuk daya tahan stok dari pemakaian bersih', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600, '2026-11-01'), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500, '2026-11-02'), $this->user);
    stockPoster()->post(draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 100]], '2026-11-03'), $this->user);

    $runway = DB::table('vw_stock_runway')->where('material_id', $this->material->id)->first();

    expect((float) $runway->used_12m_kg)->toBe(400.0);
});

it('mengisi bahan kembali otomatis sama dengan bahan yang dikeluarkan dan tetap bisa diganti', function () {
    actingAs($this->user);

    $page = Livewire::test(ProductionReturnForm::class)
        ->set('lines.0.issued_material_id', (string) $this->material->id)
        ->assertSet('lines.0.material_id', (string) $this->material->id)
        ->set('lines.0.material_id', (string) $this->blank->id)
        ->set('lines.0.issued_material_id', (string) $this->blank->id)
        ->assertSet('lines.0.material_id', (string) $this->blank->id);

    $page->set('lines.0.issued_material_id', (string) $this->material->id)
        ->assertSet('lines.0.material_id', (string) $this->material->id);
});

it('menyimpan dan memfinalkan retur dari form tanpa supplier atau PO', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    actingAs($this->user);

    Livewire::test(ProductionReturnForm::class)
        ->set('header.division_id', (string) $this->division->id)
        ->set('lines.0.issued_material_id', (string) $this->material->id)
        ->set('lines.0.returned_kg', '10')
        ->call('post')
        ->assertHasNoErrors();

    $return = ProductionReturn::firstOrFail();

    expect($return->status)->toBe(DocumentStatus::Posted)
        ->and($return->lines()->first()->offsetsUsage())->toBeTrue()
        ->and(stockOf($this->warehouse, $this->material))->toBe(610.0);
});

it('mewajibkan bahan yang dikeluarkan, bahan yang kembali, dan berat', function () {
    actingAs($this->user);

    Livewire::test(ProductionReturnForm::class)
        ->call('save')
        ->assertHasErrors(['lines.0.issued_material_id', 'lines.0.material_id', 'lines.0.returned_kg']);
});

it('menolak divisi dari gudang lain', function () {
    $other = Division::factory()->create(['warehouse_id' => Warehouse::factory()->create()->id]);
    $return = draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 5]]);
    $return->update(['division_id' => $other->id]);

    expect(fn () => stockPoster()->post($return, $this->user))->toThrow(StockException::class, 'Divisi tidak termasuk gudang ini.');
});

it('membatalkan retur dengan menetralkan pengurangan pemakaian', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 600), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $this->material, 500), $this->user);
    $return = draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 10]]);
    stockPoster()->post($return, $this->user);

    stockPoster()->void($return->refresh(), userWithRole(Role::SuperUser), 'Salah input');

    expect(usedKg($this->material))->toBe(500.0)
        ->and(stockOf($this->warehouse, $this->material))->toBe(100.0);
});

it('menolak penguncian periode selama masih ada draft retur produksi', function () {
    $period = now()->format('Y-m');
    $return = draftProductionReturn($this->warehouse, [['issued' => $this->material, 'returned' => $this->material, 'kg' => 5]], now()->toDateString());
    actingAs(userWithRole(Role::SuperUser));

    Livewire::test(PeriodClosings::class)->call('lock', $this->warehouse->id, $period);
    expect(PeriodClosing::count())->toBe(0);

    $return->delete();
    Livewire::test(PeriodClosings::class)->call('lock', $this->warehouse->id, $period);
    expect(PeriodClosing::count())->toBe(1);
});
