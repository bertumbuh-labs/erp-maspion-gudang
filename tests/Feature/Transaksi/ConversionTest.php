<?php

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Enums\StockStatus;
use App\Enums\WeightUnit;
use App\Livewire\Transaksi\ConversionForm;
use App\Livewire\Transaksi\PeriodClosings;
use App\Models\Conversion;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\StockLedgerEntry;
use App\Models\Warehouse;
use App\Support\StockException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->source = Material::factory()->create();
    $this->result = Material::factory()->create();
    $this->otherResult = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);
});

function draftConversion(Warehouse $warehouse, Material $source, float $sourceKg, array $results, string $date = '2026-12-02'): Conversion
{
    $conversion = Conversion::create([
        'warehouse_id' => $warehouse->id,
        'doc_date' => $date,
        'source_material_id' => $source->id,
        'stock_status' => 'good',
        'source_kg' => $sourceKg,
    ]);

    foreach ($results as $materialId => $kg) {
        $conversion->lines()->create(['material_id' => $materialId, 'result_kg' => $kg]);
    }

    return $conversion;
}

it('mengubah bahan asal menjadi bahan hasil dan mencatat selisihnya sebagai afalan', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);

    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6]);
    stockPoster()->post($conversion, $this->user);

    expect($conversion->doc_no)->toBe('CNV-AA-2612-0001')
        ->and($conversion->status)->toBe(DocumentStatus::Posted)
        ->and((float) $conversion->scrap_kg)->toBe(0.4)
        ->and(stockOf($this->warehouse, $this->source))->toBe(95.0)
        ->and(stockOf($this->warehouse, $this->result))->toBe(4.6)
        ->and(StockLedgerEntry::whereIn('movement_type', ['conversion_out', 'conversion_in'])->count())->toBe(2);
});

it('tidak menghitung konversi sebagai pemakaian', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    stockPoster()->post(draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 5]), $this->user);

    expect(DB::table('trx_stock_ledger')->where('movement_type', 'issue')->count())->toBe(0)
        ->and((float) Conversion::firstOrFail()->scrap_kg)->toBe(0.0);
});

it('memecah satu bahan asal menjadi beberapa bahan hasil', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 10, [$this->result->id => 6, $this->otherResult->id => 3.5]);

    stockPoster()->post($conversion, $this->user);

    expect(stockOf($this->warehouse, $this->source))->toBe(90.0)
        ->and(stockOf($this->warehouse, $this->result))->toBe(6.0)
        ->and(stockOf($this->warehouse, $this->otherResult))->toBe(3.5)
        ->and((float) $conversion->scrap_kg)->toBe(0.5);
});

it('menolak konversi yang membuat stok bahan asal minus', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 3), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6]);

    expect(fn () => stockPoster()->post($conversion, $this->user))->toThrow(StockException::class, 'Stok tidak mencukupi');
});

it('menolak hasil yang melebihi asal, bahan hasil kembar, atau sama dengan bahan asal', function (array $results, string $message) {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 5, collect($results)->mapWithKeys(fn (float $kg, string $key) => [
        match ($key) {
            'result' => $this->result->id, 'source' => $this->source->id
        } => $kg,
    ])->all());

    expect(fn () => stockPoster()->post($conversion, $this->user))->toThrow(StockException::class, $message);
})->with([
    'melebihi asal' => [['result' => 5.5], 'tidak boleh melebihi'],
    'sama dengan asal' => [['source' => 5], 'tidak boleh sama dengan bahan asal'],
]);

it('menolak konversi tanpa bahan hasil', function () {
    $conversion = draftConversion($this->warehouse, $this->source, 5, []);

    expect(fn () => stockPoster()->post($conversion, $this->user))->toThrow(StockException::class, 'belum punya bahan hasil');
});

it('membalik kedua gerakan saat konversi dibatalkan', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6]);
    stockPoster()->post($conversion, $this->user);

    stockPoster()->void($conversion, $this->superUser, 'salah ukuran');

    expect($conversion->status)->toBe(DocumentStatus::Void)
        ->and(stockOf($this->warehouse, $this->source))->toBe(100.0)
        ->and(stockOf($this->warehouse, $this->result))->toBe(0.0);
});

it('menghitung ulang afalan dan stok saat konversi posted diubah', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6]);
    stockPoster()->post($conversion, $this->user);

    stockPoster()->repost($conversion, $this->superUser, function (Conversion $locked): void {
        $locked->lines()->update(['result_kg' => 4.8]);
        $locked->recalculateScrap();
    });

    expect((float) $conversion->scrap_kg)->toBe(0.2)
        ->and(stockOf($this->warehouse, $this->source))->toBe(95.0)
        ->and(stockOf($this->warehouse, $this->result))->toBe(4.8);
});

it('memisahkan konversi stok reject dari stok good', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 50, quality: 'reject'), $this->user);
    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6]);
    $conversion->update(['stock_status' => 'reject']);

    stockPoster()->post($conversion, $this->user);

    expect(stockOf($this->warehouse, $this->source, StockStatus::Reject))->toBe(45.0)
        ->and(stockOf($this->warehouse, $this->result, StockStatus::Reject))->toBe(4.6)
        ->and(stockOf($this->warehouse, $this->result))->toBe(0.0);
});

it('mengizinkan user gudang menyimpan dan memfinalkan konversi dari formulir', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 100), $this->user);
    actingAs(userWithRole(Role::User, ['warehouse_id' => $this->warehouse->id]));

    Livewire::test(ConversionForm::class)
        ->assertSet('header.warehouse_id', (string) $this->warehouse->id)
        ->assertSet('header.stock_status', 'good')
        ->set('header.doc_date', '2026-12-02')
        ->set('header.source_material_id', $this->source->id)
        ->set('header.source_kg', '5')
        ->set('lines.0.material_id', $this->result->id)
        ->set('lines.0.result_kg', '4.6')
        ->call('post')
        ->assertHasNoErrors();

    $conversion = Conversion::firstOrFail();

    expect($conversion->status)->toBe(DocumentStatus::Posted)
        ->and((float) $conversion->scrap_kg)->toBe(0.4)
        ->and(stockOf($this->warehouse, $this->result))->toBe(4.6);
});

it('menolak simpan formulir bila hasil melebihi asal atau bahan hasil sama dengan asal', function () {
    actingAs($this->user);

    $page = Livewire::test(ConversionForm::class)
        ->set('header.warehouse_id', (string) $this->warehouse->id)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.source_material_id', $this->source->id)
        ->set('header.source_kg', '5')
        ->set('lines.0.material_id', $this->result->id)
        ->set('lines.0.result_kg', '5.5')
        ->call('save')
        ->assertDispatched('toast');

    $page->set('lines.0.material_id', $this->source->id)
        ->set('lines.0.result_kg', '4')
        ->call('save')
        ->assertDispatched('toast');

    expect(Conversion::count())->toBe(0);
});

it('mewajibkan bahan asal, berat asal, dan bahan hasil di formulir', function () {
    actingAs($this->user);

    Livewire::test(ConversionForm::class)
        ->set('header.warehouse_id', (string) $this->warehouse->id)
        ->call('save')
        ->assertHasErrors(['header.source_material_id', 'header.source_kg', 'lines.0.material_id', 'lines.0.result_kg']);
});

it('menerima isian ton dan menyimpannya dalam kg', function () {
    stockPoster()->post(draftReceipt($this->warehouse, $this->source, 5000), $this->user);
    actingAs(userWithRole(Role::User, ['warehouse_id' => $this->warehouse->id, 'weight_unit' => WeightUnit::Ton]));

    Livewire::test(ConversionForm::class)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.source_material_id', $this->source->id)
        ->set('header.source_kg', '2')
        ->set('lines.0.material_id', $this->result->id)
        ->set('lines.0.result_kg', '1.9')
        ->call('post')
        ->assertHasNoErrors();

    $conversion = Conversion::firstOrFail();

    expect((float) $conversion->source_kg)->toBe(2000.0)
        ->and((float) $conversion->scrap_kg)->toBe(100.0)
        ->and(stockOf($this->warehouse, $this->result))->toBe(1900.0);
});

it('menolak penguncian periode selama masih ada draft konversi', function () {
    $period = now()->format('Y-m');
    $conversion = draftConversion($this->warehouse, $this->source, 5, [$this->result->id => 4.6], now()->toDateString());
    actingAs($this->superUser);

    Livewire::test(PeriodClosings::class)->call('lock', $this->warehouse->id, $period);
    expect(PeriodClosing::count())->toBe(0);

    $conversion->delete();
    Livewire::test(PeriodClosings::class)->call('lock', $this->warehouse->id, $period);
    expect(PeriodClosing::count())->toBe(1);
});
