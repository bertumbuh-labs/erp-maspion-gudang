<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daftar gudang aktif untuk tool MCP: `erp_readonly` tidak boleh membaca tabel md_warehouses,
 * jadi kode gudang untuk validasi input diambil dari view ini (docs 06 bagian 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_warehouses AS
            SELECT id, code, name
            FROM md_warehouses
            WHERE is_active AND deleted_at IS NULL
        SQL);

        if ($this->readonlyRoleExists()) {
            DB::unprepared('GRANT SELECT ON vw_warehouses TO erp_readonly');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS vw_warehouses');
    }

    private function readonlyRoleExists(): bool
    {
        return DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null;
    }
};
