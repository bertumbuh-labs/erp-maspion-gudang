<?php

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Hak role `erp_readonly` yang sebenarnya (docs 06 bagian 4 dan 10), memakai koneksi PDO sendiri
 * karena koneksi `pgsql_readonly` di tes berbagi PDO bawaan.
 */
function realReadonlyConnection(): Connection
{
    config(['database.connections.pgsql_readonly_real' => config('database.connections.pgsql_readonly')]);

    return DB::connection('pgsql_readonly_real');
}

function readonlyRoleReady(): bool
{
    return filled(config('database.connections.pgsql_readonly.password'))
        && DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null;
}

it('memberi erp_readonly hak baca ke setiap view vw_ dan hanya itu', function () {
    $views = collect(DB::select("SELECT viewname FROM pg_views WHERE schemaname = 'public' AND viewname LIKE 'vw\\_%'"))
        ->pluck('viewname');

    expect($views)->not->toBeEmpty();

    foreach ($views as $view) {
        $granted = DB::selectOne("SELECT has_table_privilege('erp_readonly', ?, 'SELECT') AS ok", [$view])->ok;

        expect($granted)->toBeTrue("Tambahkan {$view} ke GRANT SELECT erp_readonly di migration-nya.");
    }
})->skip(fn () => ! readonlyRoleReady(), 'Role erp_readonly belum dibuat.');

it('menolak erp_readonly membaca tabel mentah dan tabel user', function (string $table) {
    $connection = realReadonlyConnection();

    expect(fn () => $connection->select("SELECT * FROM {$table} LIMIT 1"))
        ->toThrow(QueryException::class, 'permission denied');
})->with(['users', 'trx_stock_ledger', 'trx_audit_logs', 'md_materials'])
    ->skip(fn () => ! readonlyRoleReady(), 'Role erp_readonly belum dibuat.');

it('menolak erp_readonly mengubah atau menghapus data', function (string $sql) {
    $connection = realReadonlyConnection();

    expect(fn () => $connection->statement($sql))->toThrow(QueryException::class);
})->with([
    'insert' => "INSERT INTO md_warehouses (code, name) VALUES ('ZZ', 'ZZ')",
    'update tabel' => "UPDATE md_warehouses SET name = 'x'",
    'delete tabel' => 'DELETE FROM md_warehouses',
    'update view' => "UPDATE vw_materials SET code = 'x'",
    'buat tabel' => 'CREATE TABLE tabel_gelap (id int)',
])->skip(fn () => ! readonlyRoleReady(), 'Role erp_readonly belum dibuat.');

it('mengizinkan erp_readonly membaca view kartu stok', function () {
    expect(realReadonlyConnection()->select('SELECT * FROM vw_stock_card LIMIT 1'))->toBeArray();
})->skip(fn () => ! readonlyRoleReady(), 'Role erp_readonly belum dibuat.');
