<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * View untuk dashboard dan MCP (docs 04 bagian 12). Satu aturan status stok dipakai di semua tampilan.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $views = [
        'vw_stock_runway_warehouse', 'vw_reorder_alert', 'vw_stock_runway', 'vw_receipt_variance',
        'vw_incoming', 'vw_open_orders', 'vw_monthly_usage', 'vw_stock_monthly', 'vw_stock_current',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_current AS
            SELECT l.warehouse_id, w.code AS warehouse_code, l.material_id, m.code AS material_code,
                   m.display_name AS material_name, l.stock_status,
                   SUM(l.qty_kg) AS qty_kg, MAX(l.txn_date) AS last_txn_date
            FROM trx_stock_ledger l
            JOIN md_warehouses w ON w.id = l.warehouse_id
            JOIN md_materials m ON m.id = l.material_id
            GROUP BY l.warehouse_id, w.code, l.material_id, m.code, m.display_name, l.stock_status
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_monthly AS
            WITH monthly AS (
                SELECT warehouse_id, material_id, stock_status,
                       date_trunc('month', txn_date)::date AS month,
                       COALESCE(SUM(qty_kg) FILTER (WHERE qty_kg > 0), 0) AS in_kg,
                       COALESCE(-SUM(qty_kg) FILTER (WHERE qty_kg < 0), 0) AS out_kg,
                       SUM(qty_kg) AS net_kg
                FROM trx_stock_ledger
                GROUP BY warehouse_id, material_id, stock_status, date_trunc('month', txn_date)
            )
            SELECT warehouse_id, material_id, stock_status, month, in_kg, out_kg,
                   SUM(net_kg) OVER w - net_kg AS opening_kg,
                   SUM(net_kg) OVER w AS closing_kg
            FROM monthly
            WINDOW w AS (PARTITION BY warehouse_id, material_id, stock_status ORDER BY month)
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_monthly_usage AS
            SELECT to_char(l.txn_date, 'YYYY-MM') AS period, l.warehouse_id, w.code AS warehouse_code,
                   l.division_id, d.code AS division_code, l.material_id, m.code AS material_code,
                   m.display_name AS material_name, -SUM(l.qty_kg) AS used_kg
            FROM trx_stock_ledger l
            JOIN md_warehouses w ON w.id = l.warehouse_id
            JOIN md_materials m ON m.id = l.material_id
            LEFT JOIN md_divisions d ON d.id = l.division_id
            WHERE l.movement_type = 'issue'
            GROUP BY to_char(l.txn_date, 'YYYY-MM'), l.warehouse_id, w.code, l.division_id, d.code, l.material_id, m.code, m.display_name
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_open_orders AS
            SELECT pol.id AS po_line_id, po.id AS po_id, po.doc_no, po.contract_no, po.supplier_id,
                   s.code AS supplier_code, po.doc_date AS order_date, pol.line_no, pol.division_id,
                   d.code AS division_code, d.warehouse_id, w.code AS warehouse_code, pol.material_id,
                   m.code AS material_code, m.display_name AS material_name,
                   pol.ordered_kg, pol.received_before_golive_kg,
                   COALESCE(r.received_kg, 0) AS received_kg, pol.closed_short_kg,
                   pol.ordered_kg - pol.received_before_golive_kg - COALESCE(r.received_kg, 0) - pol.closed_short_kg AS open_kg,
                   CASE
                       WHEN pol.ordered_kg - pol.received_before_golive_kg - COALESCE(r.received_kg, 0) - pol.closed_short_kg <= 0
                            AND pol.closed_short_kg > 0 THEN 'closed_short'
                       WHEN pol.ordered_kg - pol.received_before_golive_kg - COALESCE(r.received_kg, 0) - pol.closed_short_kg <= 0 THEN 'received'
                       WHEN pol.received_before_golive_kg + COALESCE(r.received_kg, 0) > 0 THEN 'partial'
                       ELSE 'open'
                   END AS fulfillment_status
            FROM trx_purchase_order_lines pol
            JOIN trx_purchase_orders po ON po.id = pol.po_id AND po.status = 'posted'
            JOIN md_suppliers s ON s.id = po.supplier_id
            JOIN md_divisions d ON d.id = pol.division_id
            JOIN md_warehouses w ON w.id = d.warehouse_id
            JOIN md_materials m ON m.id = pol.material_id
            LEFT JOIN (
                SELECT rl.po_line_id, SUM(rl.received_kg) AS received_kg
                FROM trx_receipt_lines rl
                JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
                WHERE rl.po_line_id IS NOT NULL
                GROUP BY rl.po_line_id
            ) r ON r.po_line_id = pol.id
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_incoming AS
            SELECT sh.id AS shipment_id, sh.doc_no, sh.shipment_ref, sh.container_no, sh.supplier_id,
                   sup.code AS supplier_code, sh.etd_date, sh.eta_date, sh.arrival_date,
                   CASE
                       WHEN sh.arrival_date IS NOT NULL THEN 'arrived'
                       WHEN sh.etd_date IS NOT NULL AND sh.etd_date <= current_date THEN 'in_transit'
                       ELSE 'planned'
                   END AS transit_status,
                   sl.id AS shipment_line_id, sl.po_line_id, po.contract_no, sl.warehouse_id, w.code AS warehouse_code,
                   sl.material_id, m.display_name AS material_name, sl.packing_list_kg,
                   COALESCE(r.received_kg, 0) AS received_kg,
                   sl.packing_list_kg - COALESCE(r.received_kg, 0) AS remaining_kg
            FROM trx_shipments sh
            JOIN trx_shipment_lines sl ON sl.shipment_id = sh.id
            JOIN trx_purchase_order_lines pol ON pol.id = sl.po_line_id
            JOIN trx_purchase_orders po ON po.id = pol.po_id
            JOIN md_suppliers sup ON sup.id = sh.supplier_id
            JOIN md_warehouses w ON w.id = sl.warehouse_id
            JOIN md_materials m ON m.id = sl.material_id
            LEFT JOIN (
                SELECT rl.shipment_line_id, SUM(rl.received_kg) AS received_kg
                FROM trx_receipt_lines rl
                JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
                WHERE rl.shipment_line_id IS NOT NULL
                GROUP BY rl.shipment_line_id
            ) r ON r.shipment_line_id = sl.id
            WHERE sh.status = 'posted'
              AND sl.packing_list_kg - COALESCE(r.received_kg, 0) > 0
              AND COALESCE(sh.arrival_date, sh.eta_date) IS NOT NULL
              AND COALESCE(sh.arrival_date, sh.eta_date) <= current_date + 30
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_receipt_variance AS
            SELECT rc.id AS receipt_id, rc.doc_no, rc.doc_date, rc.warehouse_id, w.code AS warehouse_code,
                   rl.id AS receipt_line_id, rl.material_id, m.display_name AS material_name,
                   rl.shipment_line_id, sl.packing_list_kg, rl.received_kg,
                   rl.received_kg - sl.packing_list_kg AS diff_kg,
                   ROUND((rl.received_kg - sl.packing_list_kg) / NULLIF(sl.packing_list_kg, 0) * 100, 2) AS variance_pct,
                   ABS((rl.received_kg - sl.packing_list_kg) / NULLIF(sl.packing_list_kg, 0) * 100)
                       > COALESCE((SELECT value::numeric FROM app_settings WHERE key = 'receipt_variance_pct'), 1) AS exceeds_tolerance
            FROM trx_receipt_lines rl
            JOIN trx_receipts rc ON rc.id = rl.receipt_id AND rc.status = 'posted'
            JOIN trx_shipment_lines sl ON sl.id = rl.shipment_line_id
            JOIN md_warehouses w ON w.id = rc.warehouse_id
            JOIN md_materials m ON m.id = rl.material_id
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_runway AS
            WITH settings AS (
                SELECT COALESCE((SELECT value::numeric FROM app_settings WHERE key = 'watch_factor'), 1.25) AS watch_factor,
                       COALESCE((SELECT value::numeric FROM app_settings WHERE key = 'default_lead_time_days'), 90) AS default_lead_time,
                       (date_trunc('month', current_date) - interval '12 months')::date AS window_from,
                       date_trunc('month', current_date)::date AS window_to
            ),
            pairs AS (
                SELECT warehouse_id, material_id FROM md_material_stock_params
                UNION
                SELECT warehouse_id, material_id FROM trx_stock_ledger
            ),
            stock AS (
                SELECT warehouse_id, material_id,
                       COALESCE(SUM(qty_kg) FILTER (WHERE stock_status = 'good'), 0) AS stock_good_kg,
                       COALESCE(SUM(qty_kg) FILTER (WHERE stock_status = 'reject'), 0) AS stock_reject_kg
                FROM trx_stock_ledger
                GROUP BY warehouse_id, material_id
            ),
            usage_all AS (
                SELECT l.warehouse_id, l.material_id, -SUM(l.qty_kg) AS used_kg
                FROM trx_stock_ledger l, settings s
                WHERE l.movement_type = 'issue' AND l.txn_date >= s.window_from AND l.txn_date < s.window_to
                GROUP BY l.warehouse_id, l.material_id
                UNION ALL
                SELECT h.warehouse_id, h.material_id, SUM(h.used_kg)
                FROM trx_usage_history h, settings s
                WHERE h.period >= to_char(s.window_from, 'YYYY-MM') AND h.period < to_char(s.window_to, 'YYYY-MM')
                GROUP BY h.warehouse_id, h.material_id
            ),
            usage AS (
                SELECT warehouse_id, material_id, SUM(used_kg) AS used_12m_kg FROM usage_all GROUP BY warehouse_id, material_id
            ),
            first_usage AS (
                SELECT warehouse_id, MIN(first_date) AS first_date FROM (
                    SELECT warehouse_id, MIN(txn_date) AS first_date FROM trx_stock_ledger WHERE movement_type = 'issue' GROUP BY warehouse_id
                    UNION ALL
                    SELECT warehouse_id, MIN(to_date(period || '-01', 'YYYY-MM-DD')) FROM trx_usage_history GROUP BY warehouse_id
                ) x GROUP BY warehouse_id
            ),
            history AS (
                SELECT f.warehouse_id,
                       LEAST(12, GREATEST(0,
                           (EXTRACT(YEAR FROM age(s.window_to, date_trunc('month', f.first_date))) * 12
                            + EXTRACT(MONTH FROM age(s.window_to, date_trunc('month', f.first_date))))::int
                       )) AS months_available
                FROM first_usage f, settings s
            ),
            open_orders AS (
                SELECT warehouse_id, material_id, SUM(open_kg) AS open_order_kg
                FROM vw_open_orders
                WHERE open_kg > 0
                GROUP BY warehouse_id, material_id
            ),
            base AS (
                SELECT pr.warehouse_id, pr.material_id,
                       COALESCE(st.stock_good_kg, 0) AS stock_good_kg,
                       COALESCE(st.stock_reject_kg, 0) AS stock_reject_kg,
                       COALESCE(oo.open_order_kg, 0) AS open_order_kg,
                       COALESCE(p.buffer_kg, 0) AS buffer_kg,
                       p.movement_class,
                       COALESCE(us.used_12m_kg, 0) AS used_12m_kg,
                       COALESCE(h.months_available, 0) AS months_available,
                       COALESCE(sup.lead_time_days, s.default_lead_time) AS lead_time_days,
                       s.watch_factor
                FROM pairs pr
                CROSS JOIN settings s
                LEFT JOIN stock st ON st.warehouse_id = pr.warehouse_id AND st.material_id = pr.material_id
                LEFT JOIN open_orders oo ON oo.warehouse_id = pr.warehouse_id AND oo.material_id = pr.material_id
                LEFT JOIN md_material_stock_params p ON p.warehouse_id = pr.warehouse_id AND p.material_id = pr.material_id
                LEFT JOIN md_suppliers sup ON sup.id = p.preferred_supplier_id
                LEFT JOIN usage us ON us.warehouse_id = pr.warehouse_id AND us.material_id = pr.material_id
                LEFT JOIN history h ON h.warehouse_id = pr.warehouse_id
            ),
            calc AS (
                SELECT b.*,
                       CASE WHEN b.months_available > 0 THEN b.used_12m_kg / b.months_available END AS avg_monthly_kg
                FROM base b
            ),
            planned AS (
                SELECT c.*,
                       c.avg_monthly_kg / 30 AS daily_kg,
                       (c.stock_good_kg + c.open_order_kg) / NULLIF(c.avg_monthly_kg, 0) AS runway_months,
                       COALESCE(c.avg_monthly_kg / 30 * c.lead_time_days, 0) + c.buffer_kg AS reorder_point_kg
                FROM calc c
            )
            SELECT pl.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name, pl.material_id,
                   m.code AS material_code, m.display_name AS material_name,
                   pl.stock_good_kg, pl.stock_reject_kg, pl.open_order_kg, pl.buffer_kg, pl.movement_class,
                   pl.used_12m_kg, pl.months_available, pl.avg_monthly_kg, pl.lead_time_days,
                   pl.runway_months, pl.reorder_point_kg,
                   CASE
                       WHEN pl.stock_good_kg < 0 OR pl.stock_reject_kg < 0 THEN 'kritis'
                       WHEN pl.movement_class = 'dead' OR pl.used_12m_kg <= 0 THEN 'tidak_dihitung'
                       WHEN pl.months_available < 3 THEN 'riwayat_kurang'
                       WHEN pl.stock_good_kg < pl.buffer_kg OR pl.stock_good_kg + pl.open_order_kg < pl.reorder_point_kg THEN 'kritis'
                       WHEN pl.stock_good_kg + pl.open_order_kg < pl.reorder_point_kg * pl.watch_factor THEN 'waspada'
                       ELSE 'aman'
                   END AS status,
                   CASE
                       WHEN pl.stock_good_kg < 0 OR pl.stock_reject_kg < 0 THEN 'minus'
                       WHEN pl.movement_class = 'dead' OR pl.used_12m_kg <= 0 OR pl.months_available < 3 THEN NULL
                       WHEN pl.stock_good_kg < pl.buffer_kg THEN 'di_bawah_buffer'
                       WHEN pl.stock_good_kg + pl.open_order_kg < pl.reorder_point_kg THEN 'lewat_titik_order'
                       WHEN pl.stock_good_kg + pl.open_order_kg < pl.reorder_point_kg * pl.watch_factor THEN 'mendekati_titik_order'
                   END AS alert_reason
            FROM planned pl
            JOIN md_warehouses w ON w.id = pl.warehouse_id
            JOIN md_materials m ON m.id = pl.material_id
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_reorder_alert AS
            SELECT * FROM vw_stock_runway WHERE status IN ('kritis', 'waspada')
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_runway_warehouse AS
            WITH counted AS (
                SELECT * FROM vw_stock_runway WHERE status IN ('aman', 'waspada', 'kritis')
            ),
            totals AS (
                SELECT warehouse_id, warehouse_code, warehouse_name,
                       SUM(stock_good_kg) AS stock_good_kg,
                       SUM(open_order_kg) AS open_order_kg,
                       SUM(buffer_kg) AS buffer_kg,
                       SUM(avg_monthly_kg) AS avg_monthly_kg,
                       SUM(reorder_point_kg) AS reorder_point_kg,
                       COUNT(*) FILTER (WHERE stock_good_kg < 0 OR stock_reject_kg < 0) AS minus_count,
                       COUNT(*) AS material_count
                FROM counted
                GROUP BY warehouse_id, warehouse_code, warehouse_name
            )
            SELECT t.*,
                   (t.stock_good_kg + t.open_order_kg) / NULLIF(t.avg_monthly_kg, 0) AS runway_months,
                   CASE
                       WHEN t.minus_count > 0 OR t.stock_good_kg < t.buffer_kg
                            OR t.stock_good_kg + t.open_order_kg < t.reorder_point_kg THEN 'kritis'
                       WHEN t.stock_good_kg + t.open_order_kg
                            < t.reorder_point_kg * COALESCE((SELECT value::numeric FROM app_settings WHERE key = 'watch_factor'), 1.25) THEN 'waspada'
                       ELSE 'aman'
                   END AS status
            FROM totals t
        SQL);
    }

    public function down(): void
    {
        foreach ($this->views as $view) {
            DB::unprepared("DROP VIEW IF EXISTS {$view}");
        }
    }
};
