<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Konversi bahan (plong, potong pinggir) untuk konektor Claude: satu view per konversi (asal, total hasil,
 * afalan) dan satu view per bahan hasil. Hanya dokumen posted, tanpa data pembuatnya.
 * Dipisah supaya berat asal dan afalan tidak terhitung ganda saat satu bahan asal menjadi beberapa hasil.
 */
return new class extends Migration
{
    private const VIEWS = ['vw_material_conversions', 'vw_material_conversion_results'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_material_conversions AS
            SELECT c.id AS conversion_id, c.doc_no, c.doc_date, c.posted_at,
                   c.warehouse_id, w.code AS warehouse_code,
                   c.source_material_id, sm.code AS source_material_code, sm.display_name AS source_material_name,
                   c.stock_status, c.source_kg,
                   COALESCE(r.result_kg, 0) AS result_kg, COALESCE(r.result_count, 0) AS result_count,
                   c.scrap_kg,
                   CASE WHEN c.source_kg > 0 THEN ROUND(c.scrap_kg / c.source_kg * 100, 2) END AS scrap_pct
            FROM trx_conversions c
            JOIN md_warehouses w ON w.id = c.warehouse_id
            JOIN md_materials sm ON sm.id = c.source_material_id
            LEFT JOIN (
                SELECT conversion_id, SUM(result_kg) AS result_kg, COUNT(*) AS result_count
                FROM trx_conversion_lines
                GROUP BY conversion_id
            ) r ON r.conversion_id = c.id
            WHERE c.status = 'posted'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_material_conversion_results AS
            SELECT c.id AS conversion_id, c.doc_no, c.doc_date,
                   c.warehouse_id, w.code AS warehouse_code,
                   c.source_material_id, sm.code AS source_material_code, sm.display_name AS source_material_name,
                   cl.id AS conversion_line_id,
                   cl.material_id AS result_material_id, rm.code AS result_material_code, rm.display_name AS result_material_name,
                   c.stock_status, cl.result_kg
            FROM trx_conversion_lines cl
            JOIN trx_conversions c ON c.id = cl.conversion_id AND c.status = 'posted'
            JOIN md_warehouses w ON w.id = c.warehouse_id
            JOIN md_materials sm ON sm.id = c.source_material_id
            JOIN md_materials rm ON rm.id = cl.material_id
        SQL);

        DB::unprepared("COMMENT ON COLUMN vw_material_conversions.source_kg IS 'Berat bahan asal yang diproses (kg)'");
        DB::unprepared("COMMENT ON COLUMN vw_material_conversions.result_kg IS 'Jumlah berat semua bahan hasil (kg)'");
        DB::unprepared("COMMENT ON COLUMN vw_material_conversions.scrap_kg IS 'Afalan: berat asal dikurangi jumlah hasil (kg). Tidak masuk stok'");
        DB::unprepared("COMMENT ON COLUMN vw_material_conversions.scrap_pct IS 'Afalan sebagai persen dari berat asal'");
        DB::unprepared("COMMENT ON COLUMN vw_material_conversion_results.result_kg IS 'Berat satu bahan hasil (kg)'");

        if ($this->readonlyRoleExists()) {
            DB::unprepared('GRANT SELECT ON '.implode(', ', self::VIEWS).' TO erp_readonly');
        }
    }

    public function down(): void
    {
        foreach (self::VIEWS as $view) {
            DB::unprepared("DROP VIEW IF EXISTS {$view}");
        }
    }

    private function readonlyRoleExists(): bool
    {
        return DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null;
    }
};
