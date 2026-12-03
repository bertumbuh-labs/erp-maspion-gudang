<?php

use App\Enums\AdjustmentType;
use App\Enums\Role;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\DescribeViewsTool;
use App\Mcp\Tools\QuerySqlTool;
use App\Models\Adjustment;
use App\Models\Conversion;
use App\Models\Material;
use App\Models\McpLog;
use App\Models\ProductionReturn;
use App\Models\Warehouse;
use App\Support\ReadonlyQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;

/**
 * describe_views dan query_sql (docs 06): query_sql hanya untuk administrator dan super user.
 */
function sqlToolCall(string $tool, array $arguments = [], string $method = 'tools/call'): TestResponse
{
    return test()->postJson('/mcp/gudang', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => ['name' => $tool, 'arguments' => $arguments],
    ], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    $this->admin = administrator();
    Warehouse::factory()->create(['code' => 'AA']);
    Warehouse::factory()->create(['code' => 'A3']);
});

it('describe_views menampilkan semua view vw_ dengan kolom dan arti', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DescribeViewsTool::class)
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('views.0.view', 'vw_divisions')
            ->has('views', fn ($views) => $views->etc())
            ->etc());

    $views = collect(DB::select("SELECT viewname FROM pg_views WHERE schemaname = 'public' AND viewname LIKE 'vw\\_%'"))->pluck('viewname');

    foreach ($views as $view) {
        GudangServer::actingAs($this->admin)
            ->tool(DescribeViewsTool::class, ['view' => $view])
            ->assertOk()
            ->assertSee($view);
    }
});

it('describe_views memberi arti pada setiap view yang dikenal dan menolak nama asing', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DescribeViewsTool::class, ['view' => 'open_orders'])
        ->assertOk()
        ->assertSee('open_kg')
        ->assertSee('Sisa order per baris PO');

    GudangServer::actingAs($this->admin)
        ->tool(DescribeViewsTool::class, ['view' => 'users'])
        ->assertHasErrors(['tidak ditemukan']);
});

it('describe_views terbuka untuk pengguna biasa yang punya mcp.use', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');

    GudangServer::actingAs($user)->tool(DescribeViewsTool::class)->assertOk();
});

it('query_sql menjalankan SELECT pada view dan mengembalikan baris', function () {
    GudangServer::actingAs($this->admin)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT code, name FROM vw_warehouses ORDER BY code'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('truncated', false)
            ->where('rows.0.code', 'A3')
            ->where('rows.1.code', 'AA')
            ->etc());
});

it('query_sql menerima WITH, titik koma penutup, dan komentar', function () {
    GudangServer::actingAs($this->admin)
        ->tool(QuerySqlTool::class, ['sql' => "-- hitung gudang\nWITH g AS (SELECT code FROM vw_warehouses) SELECT count(*) AS total FROM g; /* selesai */"])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('rows.0.total', 2)->etc());
});

it('query_sql memotong hasil di 200 baris dan memberi tahu', function () {
    $base = Material::factory()->create();
    Material::factory()->count(204)->sequence(fn ($sequence) => ['thickness_mm' => 4 + $sequence->index * 0.01])->create(['alloy_id' => $base->alloy_id, 'temper_id' => $base->temper_id]);

    GudangServer::actingAs($this->admin)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT code FROM vw_materials'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('truncated', true)
            ->has('rows', 200)
            ->whereType('note', 'string')
            ->etc());
});

it('query_sql dapat dipakai super user dan administrator, tidak oleh user biasa', function () {
    $superUser = userWithRole(Role::SuperUser);
    $user = userWithRole(Role::User);

    foreach ([$this->admin, $superUser] as $allowed) {
        GudangServer::actingAs($allowed)->tool(QuerySqlTool::class, ['sql' => 'SELECT 1 AS satu'])->assertOk();
    }

    GudangServer::actingAs($user)->tool(QuerySqlTool::class, ['sql' => 'SELECT 1 AS satu'])
        ->assertHasErrors();
});

it('query_sql tidak muncul di daftar tool user biasa', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');
    $superUser = userWithRole(Role::SuperUser);
    $superUser->givePermissionTo('mcp.use');

    Passport::actingAs($user, ['mcp:use']);
    $names = collect(sqlToolCall('', method: 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
    expect($names)->toContain('describe_views')->not->toContain('query_sql');

    Passport::actingAs($superUser, ['mcp:use']);
    $names = collect(sqlToolCall('', method: 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
    expect($names)->toContain('describe_views')->toContain('query_sql');
});

it('query_sql mencatat SQL-nya di log audit', function () {
    Passport::actingAs($this->admin, ['mcp:use']);

    sqlToolCall('query_sql', ['sql' => 'SELECT code FROM vw_warehouses'])->assertOk();

    $log = McpLog::sole();

    expect($log->tool)->toBe('query_sql')
        ->and($log->arguments)->toBe(['sql' => 'SELECT code FROM vw_warehouses'])
        ->and($log->status)->toBe('ok')
        ->and($log->result_rows)->toBe(2);
});

it('query_sql menolak SQL yang bukan satu SELECT murni', function (string $sql) {
    expect(fn () => ReadonlyQuery::validate($sql))->toThrow(ValidationException::class);

    GudangServer::actingAs($this->admin)->tool(QuerySqlTool::class, ['sql' => $sql])->assertHasErrors();
})->with([
    'kosong' => ' ',
    'insert' => "INSERT INTO md_warehouses (code, name) VALUES ('ZZ', 'ZZ')",
    'update' => "UPDATE md_warehouses SET name = 'x'",
    'delete' => 'DELETE FROM md_warehouses',
    'drop' => 'DROP TABLE md_warehouses',
    'dua perintah' => 'SELECT 1; SELECT 2',
    'perintah kedua tersembunyi' => 'SELECT 1; /* */ DROP TABLE users',
    'select into' => 'SELECT * INTO hasil FROM vw_warehouses',
    'for update' => 'SELECT * FROM vw_warehouses FOR UPDATE',
    'cte yang mengubah data' => 'WITH x AS (DELETE FROM md_warehouses RETURNING 1) SELECT * FROM x',
    'fungsi sistem' => 'SELECT pg_sleep(10)',
    'fungsi sistem bertanda kutip' => 'SELECT "pg_sleep"(10)',
    'baca config' => "SELECT current_setting('server_version')",
    'ubah config' => "SELECT set_config('statement_timeout', '0', false)",
    'katalog sistem' => 'SELECT * FROM pg_user',
    'information_schema' => 'SELECT * FROM information_schema.tables',
    'dollar quoting' => 'SELECT $$a$$',
    'backslash' => "SELECT 'a\\'",
    'tanda tanya' => "SELECT '{}'::jsonb ? 'a'",
    'kutip tidak lengkap' => "SELECT 'a",
    'komentar tidak lengkap' => 'SELECT 1 /* belum ditutup',
    'bukan select' => 'EXPLAIN SELECT 1',
    'terlalu panjang' => 'SELECT '.str_repeat('1,', 1100).'1',
]);

it('query_sql tidak salah menolak kata terlarang di dalam string', function () {
    expect(ReadonlyQuery::validate("SELECT 'drop into pg_sleep; update' AS teks -- insert\n"))
        ->toBe("SELECT 'drop into pg_sleep; update' AS teks");
});

it('query_sql mengembalikan pesan galat yang jelas untuk kolom salah', function () {
    GudangServer::actingAs($this->admin)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT tidak_ada FROM vw_warehouses'])
        ->assertHasErrors(['Query gagal']);
});

it('query_sql dengan role erp_readonly asli tidak bisa membaca tabel mentah dan tetap bisa membaca view', function () {
    config(['database.connections.pgsql_readonly_real' => config('database.connections.pgsql_readonly')]);
    $connection = DB::connection('pgsql_readonly_real');

    $result = ReadonlyQuery::run($connection, 'SELECT count(*) AS total FROM vw_warehouses');
    expect($result['rows'])->toHaveCount(1);

    foreach (['users', 'trx_stock_ledger', 'md_materials'] as $table) {
        expect(fn () => ReadonlyQuery::run($connection, "SELECT * FROM {$table}"))
            ->toThrow(ValidationException::class, 'tidak boleh dibaca');
    }

    expect(fn () => ReadonlyQuery::run($connection, 'SELECT count(*) FROM generate_series(1, 2000000000) AS g'))
        ->toThrow(ValidationException::class, 'terlalu lama');
})->skip(
    fn () => blank(config('database.connections.pgsql_readonly.password'))
        || DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") === null,
    'Role erp_readonly belum dibuat.',
);

it('query_sql membaca riwayat penyesuaian stok dari vw_stock_adjustments tanpa data pembuatnya', function () {
    $material = Material::factory()->create();
    $warehouse = Warehouse::where('code', 'AA')->first();
    $superUser = userWithRole(Role::SuperUser);

    stockPoster()->post(draftReceipt($warehouse, $material, 1000, '2026-12-01'), $superUser);

    $count = Adjustment::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-02', 'type' => AdjustmentType::StockCount]);
    $count->lines()->create(['material_id' => $material->id, 'stock_status' => 'good', 'counted_kg' => 900, 'reason' => 'Hasil opname']);
    stockPoster()->post($count, $superUser);

    $draft = Adjustment::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-03', 'type' => AdjustmentType::Correction]);
    $draft->lines()->create(['material_id' => $material->id, 'stock_status' => 'good', 'counted_kg' => 5]);

    GudangServer::actingAs($superUser)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT type, warehouse_code, system_kg, counted_kg, adjust_kg, reason FROM vw_stock_adjustments'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->has('rows', 1)
            ->where('rows.0.type', 'stock_count')
            ->where('rows.0.warehouse_code', 'AA')
            ->where('rows.0.adjust_kg', '-100.000')
            ->where('rows.0.reason', 'Hasil opname')
            ->etc());

    $columns = collect(DB::select("SELECT column_name FROM information_schema.columns WHERE table_name = 'vw_stock_adjustments'"))->pluck('column_name');
    expect($columns)->not->toContain('created_by')->not->toContain('posted_by')->not->toContain('notes');
});

it('query_sql membaca konversi bahan yang final dari view tanpa data pembuatnya', function () {
    $source = Material::factory()->create();
    $result = Material::factory()->create();
    $warehouse = Warehouse::where('code', 'AA')->first();
    $superUser = userWithRole(Role::SuperUser);

    stockPoster()->post(draftReceipt($warehouse, $source, 100, '2026-12-01'), $superUser);

    $posted = Conversion::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-02', 'source_material_id' => $source->id, 'stock_status' => 'good', 'source_kg' => 5]);
    $posted->lines()->create(['material_id' => $result->id, 'result_kg' => 4.6]);
    stockPoster()->post($posted, $superUser);

    $draft = Conversion::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-03', 'source_material_id' => $source->id, 'stock_status' => 'good', 'source_kg' => 9]);
    $draft->lines()->create(['material_id' => $result->id, 'result_kg' => 9]);

    GudangServer::actingAs($superUser)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT warehouse_code, source_kg, result_kg, result_count, scrap_kg, scrap_pct FROM vw_material_conversions'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->has('rows', 1)
            ->where('rows.0.warehouse_code', 'AA')
            ->where('rows.0.source_kg', '5.000')
            ->where('rows.0.result_kg', '4.600')
            ->where('rows.0.result_count', 1)
            ->where('rows.0.scrap_kg', '0.400')
            ->where('rows.0.scrap_pct', '8.00')
            ->etc());

    GudangServer::actingAs($superUser)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT source_material_code, result_material_code, result_kg FROM vw_material_conversion_results'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->has('rows', 1)
            ->where('rows.0.source_material_code', $source->code)
            ->where('rows.0.result_material_code', $result->code)
            ->etc());

    foreach (['vw_material_conversions', 'vw_material_conversion_results'] as $view) {
        $columns = collect(DB::select('SELECT column_name FROM information_schema.columns WHERE table_name = ?', [$view]))->pluck('column_name');
        expect($columns)->not->toContain('created_by')->not->toContain('posted_by')->not->toContain('notes');
    }
});

it('menyediakan retur produksi yang final lewat vw_production_returns', function () {
    $material = Material::factory()->create();
    $changed = Material::factory()->create();
    $warehouse = Warehouse::where('code', 'AA')->first();
    $superUser = userWithRole(Role::SuperUser);

    stockPoster()->post(draftReceipt($warehouse, $material, 100, '2026-12-01'), $superUser);

    $posted = ProductionReturn::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-03']);
    $posted->lines()->create(['issued_material_id' => $material->id, 'material_id' => $material->id, 'returned_kg' => 10, 'quality' => 'good']);
    $posted->lines()->create(['issued_material_id' => $material->id, 'material_id' => $changed->id, 'returned_kg' => 4, 'quality' => 'good']);
    stockPoster()->post($posted, $superUser);

    $draft = ProductionReturn::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-12-03']);
    $draft->lines()->create(['issued_material_id' => $material->id, 'material_id' => $material->id, 'returned_kg' => 7, 'quality' => 'good']);

    GudangServer::actingAs($superUser)
        ->tool(QuerySqlTool::class, ['sql' => 'SELECT returned_material_code, returned_kg, offsets_usage, changed_form FROM vw_production_returns ORDER BY returned_kg DESC'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->has('rows', 2)
            ->where('rows.0.returned_material_code', $material->code)
            ->where('rows.0.offsets_usage', true)
            ->where('rows.0.changed_form', false)
            ->where('rows.1.returned_material_code', $changed->code)
            ->where('rows.1.offsets_usage', false)
            ->where('rows.1.changed_form', true)
            ->etc());

    $columns = collect(DB::select('SELECT column_name FROM information_schema.columns WHERE table_name = ?', ['vw_production_returns']))->pluck('column_name');
    expect($columns)->not->toContain('created_by')->not->toContain('posted_by')->not->toContain('notes');
});
