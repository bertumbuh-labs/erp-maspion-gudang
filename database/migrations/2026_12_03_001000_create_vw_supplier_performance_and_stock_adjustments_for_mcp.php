<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Performa supplier (ETA dibanding tanggal tiba) dan riwayat penyesuaian stok untuk konektor Claude
 * (docs 06 bagian 4 dan 6). Tidak ada harga, mata uang, nomor kontainer, atau siapa yang membuat dokumen.
 */
return new class extends Migration
{
    private const VIEWS = ['vw_supplier_performance', 'vw_stock_adjustments'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_supplier_performance AS
            SELECT sh.id AS shipment_id, sh.doc_no, sh.shipment_ref, sh.supplier_id,
                   sup.code AS supplier_code, sup.name AS supplier_name,
                   sh.etd_date, sh.eta_date, sh.arrival_date,
                   COALESCE(sh.arrival_date, rc.first_receipt_date) AS actual_arrival_date,
                   COALESCE(sh.arrival_date, rc.first_receipt_date) IS NOT NULL AS has_arrived,
                   COALESCE(sh.arrival_date, rc.first_receipt_date) - sh.eta_date AS days_late,
                   COALESCE(sh.arrival_date, rc.first_receipt_date) - sh.etd_date AS transit_days,
                   ln.packing_list_kg, COALESCE(rc.received_kg, 0) AS received_kg,
                   COALESCE(rc.received_kg, 0) - ln.packing_list_kg AS diff_kg
            FROM trx_shipments sh
            JOIN md_suppliers sup ON sup.id = sh.supplier_id
            JOIN (
                SELECT shipment_id, SUM(packing_list_kg) AS packing_list_kg
                FROM trx_shipment_lines
                GROUP BY shipment_id
            ) ln ON ln.shipment_id = sh.id
            LEFT JOIN (
                SELECT sl.shipment_id, SUM(rl.received_kg) AS received_kg, MIN(rc.doc_date) AS first_receipt_date
                FROM trx_receipt_lines rl
                JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
                JOIN trx_shipment_lines sl ON sl.id = rl.shipment_line_id
                GROUP BY sl.shipment_id
            ) rc ON rc.shipment_id = sh.id
            WHERE sh.status = 'posted'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_adjustments AS
            SELECT a.id AS adjustment_id, a.doc_no, a.doc_date, a.type, a.posted_at,
                   a.warehouse_id, w.code AS warehouse_code,
                   al.id AS adjustment_line_id, al.material_id, m.code AS material_code, m.display_name AS material_name,
                   al.stock_status, al.to_stock_status, al.system_kg, al.counted_kg, al.adjust_kg, al.reason
            FROM trx_adjustment_lines al
            JOIN trx_adjustments a ON a.id = al.adjustment_id AND a.status = 'posted'
            JOIN md_warehouses w ON w.id = a.warehouse_id
            JOIN md_materials m ON m.id = al.material_id
        SQL);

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
