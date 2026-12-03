<?php

use App\Enums\AdjustmentType;
use App\Enums\Role;
use App\Livewire\Transaksi\StockCard;
use App\Models\Adjustment;
use App\Models\Conversion;
use App\Models\Division;
use App\Models\Material;
use App\Models\ProductionReturn;
use App\Models\Transfer;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->target = Warehouse::factory()->create(['code' => 'BLG']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'PRS']);
    $this->material = Material::factory()->create();
    $this->result = Material::factory()->create();
    $this->user = userWithRole(Role::User, ['warehouse_id' => $this->warehouse->id]);
    $this->superUser = userWithRole(Role::SuperUser);
});

/**
 * Satu bahan mengalami semua jenis mutasi: penerimaan good dan reject, pemakaian, retur, transfer,
 * konversi, dan pindah status.
 *
 * @return array<string, string> nomor dokumen per jenis
 */
function postEveryMutation(object $test): array
{
    $warehouse = $test->warehouse;
    $material = $test->material;
    $docs = [];

    stockPoster()->post($docs['receipt'] = draftReceipt($warehouse, $material, 1000, '2026-12-01'), $test->user);
    stockPoster()->post($docs['rejectReceipt'] = draftReceipt($warehouse, $material, 30, '2026-12-01', 'reject'), $test->user);
    stockPoster()->post($docs['issue'] = draftIssue($warehouse, $test->division, $material, 300, '2026-12-02'), $test->user);

    $return = ProductionReturn::create(['warehouse_id' => $warehouse->id, 'division_id' => $test->division->id, 'doc_date' => '2026-12-03']);
    $return->lines()->create(['issued_material_id' => $material->id, 'material_id' => $material->id, 'returned_kg' => 10, 'quality' => 'good']);
    stockPoster()->post($docs['return'] = $return, $test->user);

    $transfer = Transfer::create(['from_warehouse_id' => $warehouse->id, 'to_warehouse_id' => $test->target->id, 'doc_date' => '2026-12-04']);
    $transfer->lines()->create(['material_id' => $material->id, 'qty_kg' => 100, 'stock_status' => 'good']);
    stockPoster()->post($docs['transfer'] = $transfer, $test->user);

    $conversion = Conversion::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-05', 'source_material_id' => $material->id, 'stock_status' => 'good', 'source_kg' => 50]);
    $conversion->lines()->create(['material_id' => $test->result->id, 'result_kg' => 48]);
    stockPoster()->post($docs['conversion'] = $conversion, $test->user);

    $reclass = Adjustment::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-06', 'type' => AdjustmentType::Reclass]);
    $reclass->lines()->create(['material_id' => $material->id, 'stock_status' => 'reject', 'to_stock_status' => 'good', 'adjust_kg' => 20]);
    stockPoster()->post($docs['reclass'] = $reclass, $test->superUser);

    return array_map(fn ($doc) => $doc->refresh()->doc_no, $docs);
}

it('menampilkan semua jenis mutasi bahan dalam satu kartu secara default', function () {
    $docs = postEveryMutation($this);
    actingAs($this->user);

    $page = Livewire::withQueryParams(['gudang' => $this->warehouse->id, 'bahan' => $this->material->id])
        ->test(StockCard::class)
        ->assertSet('stockStatus', 'all');

    foreach ($docs as $docNo) {
        $page->assertSee($docNo);
    }

    $page->assertSee('Divisi PRS')
        ->assertSee('Ke BLG')
        ->assertSee('mengurangi pemakaian')
        ->assertSee('Pindah status')
        ->assertSee('Diplong menjadi bahan hasil')
        ->assertSee('Good 580,000')
        ->assertSee('Reject 10,000');
});

it('menyaring kartu per status stok', function () {
    $docs = postEveryMutation($this);
    actingAs($this->user);

    Livewire::withQueryParams(['gudang' => $this->warehouse->id, 'bahan' => $this->material->id, 'status' => 'reject'])
        ->test(StockCard::class)
        ->assertSee($docs['rejectReceipt'])
        ->assertSee($docs['reclass'])
        ->assertDontSee($docs['issue']);

    Livewire::withQueryParams(['gudang' => $this->warehouse->id, 'bahan' => $this->material->id, 'status' => 'good'])
        ->test(StockCard::class)
        ->assertDontSee($docs['rejectReceipt'])
        ->assertSee($docs['issue']);
});

it('menampilkan bahan hasil konversi dan asalnya di kartu bahan hasil', function () {
    postEveryMutation($this);
    actingAs($this->user);

    Livewire::withQueryParams(['gudang' => $this->warehouse->id, 'bahan' => $this->result->id])
        ->test(StockCard::class)
        ->assertSee('Hasil dari '.$this->material->display_name)
        ->assertSee('48,000');
});
