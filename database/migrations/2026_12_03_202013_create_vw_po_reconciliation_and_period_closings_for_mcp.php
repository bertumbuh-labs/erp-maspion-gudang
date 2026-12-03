<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rekonsiliasi PO dengan kiriman dan penerimaan per baris PO, dan status kunci periode per gudang, untuk konektor
 * Claude (docs 06 bagian 4 dan 6). Tidak ada harga, mata uang, nomor kontainer, atau siapa yang membuat atau menutup.
 */
return new class extends Migration
{
    private const VIEWS = ['vw_po_reconciliation', 'vw_period_closings'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_po_reconciliation AS
            SELECT x.*, GREATEST(x.open_kg - x.in_transit_kg, 0) AS not_shipped_kg
            FROM (
                SELECT pol.id AS po_line_id, po.id AS po_id, po.doc_no, po.contract_no, po.supplier_id,
                       s.code AS supplier_code, po.doc_date AS order_date, pol.line_no,
                       d.code AS division_code, m.code AS material_code, m.display_name AS material_name,
                       pol.ordered_kg, pol.received_before_golive_kg,
                       COALESCE(sh.shipped_kg, 0) AS shipped_kg,
                       COALESCE(sh.in_transit_kg, 0) AS in_transit_kg,
                       COALESCE(r.received_kg, 0) AS received_kg,
                       COALESCE(sh.receipt_diff_kg, 0) AS receipt_diff_kg,
                       pol.closed_short_kg,
                       pol.ordered_kg - pol.received_before_golive_kg - COALESCE(r.received_kg, 0) - pol.closed_short_kg AS open_kg,
                       COALESCE(sh.shipment_count, 0) AS shipment_count
                FROM trx_purchase_order_lines pol
                JOIN trx_purchase_orders po ON po.id = pol.po_id AND po.status = 'posted'
                JOIN md_suppliers s ON s.id = po.supplier_id
                JOIN md_divisions d ON d.id = pol.division_id
                JOIN md_materials m ON m.id = pol.material_id
                LEFT JOIN (
                    SELECT rl.po_line_id, SUM(rl.received_kg) AS received_kg
                    FROM trx_receipt_lines rl
                    JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
                    WHERE rl.po_line_id IS NOT NULL
                    GROUP BY rl.po_line_id
                ) r ON r.po_line_id = pol.id
                LEFT JOIN (
                    SELECT sl.po_line_id,
                           SUM(sl.packing_list_kg) AS shipped_kg,
                           SUM(GREATEST(sl.packing_list_kg - COALESCE(rv.received_kg, 0), 0)) AS in_transit_kg,
                           SUM(CASE WHEN rv.received_kg IS NOT NULL THEN rv.received_kg - sl.packing_list_kg ELSE 0 END) AS receipt_diff_kg,
                           COUNT(DISTINCT sl.shipment_id) AS shipment_count
                    FROM trx_shipment_lines sl
                    JOIN trx_shipments sh ON sh.id = sl.shipment_id AND sh.status = 'posted'
                    LEFT JOIN (
                        SELECT rl.shipment_line_id, SUM(rl.received_kg) AS received_kg
                        FROM trx_receipt_lines rl
                        JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
                        WHERE rl.shipment_line_id IS NOT NULL
                        GROUP BY rl.shipment_line_id
                    ) rv ON rv.shipment_line_id = sl.id
                    GROUP BY sl.po_line_id
                ) sh ON sh.po_line_id = pol.id
            ) x
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_period_closings AS
            SELECT pc.id AS period_closing_id, pc.warehouse_id, w.code AS warehouse_code, pc.period,
                   pc.reopened_at IS NULL AS is_locked, pc.closed_at, pc.reopened_at, pc.reopen_reason
            FROM trx_period_closings pc
            JOIN md_warehouses w ON w.id = pc.warehouse_id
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
