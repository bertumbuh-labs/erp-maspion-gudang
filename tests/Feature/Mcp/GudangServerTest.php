<?php

use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\CekStokTool;
use App\Mcp\Tools\RingkasanGudangTool;
use App\Models\Alloy;
use App\Models\Material;
use App\Models\Temper;
use App\Models\UsageHistory;
use App\Models\Warehouse;
use App\Support\MaterialParser;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->admin = administrator();
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    Warehouse::factory()->create(['code' => 'A3']);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $this->soft = Temper::factory()->create(['code' => 'H0']);
    $this->halfHard = Temper::factory()->create(['code' => 'H14']);

    $this->material = Material::factory()->create([
        'alloy_id' => $alloy->id, 'temper_id' => $this->soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460,
    ]);
    $this->sibling = Material::factory()->create([
        'alloy_id' => $alloy->id, 'temper_id' => $this->halfHard->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460,
    ]);
});

/**
 * Stok 1.000 kg dan pemakaian 100 kg per bulan selama 12 bulan: daya tahan 10 bulan.
 */
function stockedMaterial(object $test): void
{
    for ($i = 1; $i <= 12; $i++) {
        UsageHistory::create([
            'warehouse_id' => $test->warehouse->id, 'material_id' => $test->material->id,
            'period' => CarbonImmutable::now()->startOfMonth()->subMonths($i)->format('Y-m'), 'used_kg' => 100,
        ]);
    }

    stockPoster()->post(draftReceipt($test->warehouse, $test->material, 1000, '2026-01-01'), $test->admin);
}

it('mendaftarkan tool read-only dengan nama yang stabil', function () {
    GudangServer::actingAs($this->admin)->tools()
        ->assertRegistered([CekStokTool::class, RingkasanGudangTool::class]);

    foreach ([CekStokTool::class => 'check_stock', RingkasanGudangTool::class => 'warehouse_summary'] as $tool => $name) {
        $definition = (new $tool)->toArray();

        expect($definition['name'])->toBe($name)
            ->and($definition['annotations']['readOnlyHint'])->toBeTrue()
            ->and($definition['annotations']['idempotentHint'])->toBeTrue();
    }
});

it('cek stok mengembalikan data per gudang dengan tanggal data dan daya tahan', function () {
    stockedMaterial($this);

    GudangServer::actingAs($this->admin)
        ->tool(CekStokTool::class, ['material' => '0,5 x 460 soft', 'warehouse' => 'AA'])
        ->assertOk()
        ->assertStructuredContentFragment(['material_code' => $this->material->code, 'as_of' => now()->toDateString()])
        ->assertStructuredContentPath('per_warehouse.0.warehouse', 'AA')
        ->assertStructuredContentPath('per_warehouse.0.stock_kg', 1000)
        ->assertStructuredContentPath('per_warehouse.0.runway_months', 10)
        ->assertStructuredContentPath('per_warehouse.0.status', 'aman')
        ->assertSee('1.000 kg');
});

it('cek stok mengembalikan daftar pilihan bila ukuran cocok dengan beberapa bahan', function () {
    GudangServer::actingAs($this->admin)
        ->tool(CekStokTool::class, ['material' => '0,5 x 460'])
        ->assertOk()
        ->assertStructuredContentPath('total_options', 2)
        ->assertSee(['Sebutkan alloy atau temper-nya', $this->material->code, $this->sibling->code]);
});

it('cek stok menjawab apa adanya bila bahan belum punya catatan stok', function () {
    GudangServer::actingAs($this->admin)
        ->tool(CekStokTool::class, ['material' => '0,5 x 460 soft'])
        ->assertOk()
        ->assertStructuredContentPath('per_warehouse', [])
        ->assertSee('Belum ada catatan stok');
});

it('cek stok memberi pesan jelas untuk bahan yang tidak ada dan gudang yang salah', function () {
    GudangServer::actingAs($this->admin)
        ->tool(CekStokTool::class, ['material' => '9,99 x 999'])
        ->assertHasErrors(['tidak ditemukan']);

    GudangServer::actingAs($this->admin)
        ->tool(CekStokTool::class, ['material' => '0,5 x 460 soft', 'warehouse' => 'A4'])
        ->assertHasErrors(["Gudang 'A4' tidak ada. Pilihan: A3, AA."]);
});

it('ringkasan gudang menyebut gudang yang belum bisa dihitung, tidak menebak angka', function () {
    GudangServer::actingAs($this->admin)
        ->tool(RingkasanGudangTool::class)
        ->assertOk()
        ->assertStructuredContentPath('warehouses.0.warehouse', 'A3')
        ->assertStructuredContentPath('warehouses.0.status', 'belum_dihitung')
        ->assertStructuredContentPath('warehouses.0.runway_months', null)
        ->assertSee('belum bisa dihitung');
});

it('ringkasan gudang menghitung ton dan daya tahan per gudang', function () {
    stockedMaterial($this);

    GudangServer::actingAs($this->admin)
        ->tool(RingkasanGudangTool::class, ['warehouse' => 'AA'])
        ->assertOk()
        ->assertStructuredContentPath('warehouses.0.warehouse', 'AA')
        ->assertStructuredContentPath('warehouses.0.stock_ton', 1)
        ->assertStructuredContentPath('warehouses.0.runway_months', 10)
        ->assertStructuredContentPath('warehouses.0.status', 'aman')
        ->assertSee('10,0 bln');
});

it('ringkasan gudang menolak kode gudang yang tidak ada', function () {
    GudangServer::actingAs($this->admin)
        ->tool(RingkasanGudangTool::class, ['warehouse' => 'XX'])
        ->assertHasErrors(["Gudang 'XX' tidak ada."]);
});

it('tidak ada tool yang membaca database selain lewat koneksi read-only', function () {
    foreach (glob(app_path('Mcp/{Tools,Servers}/*.php'), GLOB_BRACE) as $file) {
        $code = file_get_contents($file);

        expect($code)
            ->not->toMatch('/\bDB::(table|select|statement|insert|update|delete|raw|unprepared|transaction)\b/', basename($file))
            ->not->toContain('App\\Models\\', basename($file))
            ->not->toMatch('/DB::connection\(\s*[\'"](?!pgsql_readonly)/', basename($file));
    }

    expect(file_get_contents(app_path('Mcp/Tools/GudangTool.php')))->toContain('MaterialParser::CONNECTION')
        ->and(MaterialParser::CONNECTION)->toBe('pgsql_readonly');
});
