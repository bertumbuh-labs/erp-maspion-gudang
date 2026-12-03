<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daftar supplier dan divisi aktif untuk validasi input tool MCP. Hanya kode dan nama:
 * kontak, mata uang, dan syarat bayar supplier tidak ikut terbuka (docs 06 bagian 4).
 */
return new class extends Migration
{
    private const VIEWS = ['vw_suppliers', 'vw_divisions'];

    public function up(): void
    {
        DB::unprepared('CREATE VIEW vw_suppliers AS SELECT id, code, name FROM md_suppliers WHERE is_active AND deleted_at IS NULL');
        DB::unprepared('CREATE VIEW vw_divisions AS SELECT id, code, name FROM md_divisions WHERE is_active AND deleted_at IS NULL');

        if (DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null) {
            DB::unprepared('GRANT SELECT ON '.implode(', ', self::VIEWS).' TO erp_readonly');
        }
    }

    public function down(): void
    {
        foreach (self::VIEWS as $view) {
            DB::unprepared("DROP VIEW IF EXISTS {$view}");
        }
    }
};
