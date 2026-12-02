<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok untuk konektor Claude dan hak baca `erp_readonly` (docs 06 bagian 4 dan 6).
 *
 * Setiap view baru wajib ditambahkan ke daftar `$readonlyViews` di migration-nya sendiri.
 * Role `erp_readonly` dibuat sekali oleh superuser PostgreSQL. Bila belum ada, grant dilewati.
 */
return new class extends Migration
{
    private const READONLY_ROLE = 'erp_readonly';

    /** @var list<string> */
    private array $readonlyViews = [
        'vw_materials', 'vw_products_bom', 'vw_material_usage_map',
        'vw_stock_current', 'vw_stock_monthly', 'vw_monthly_usage',
        'vw_open_orders', 'vw_incoming', 'vw_receipt_variance',
        'vw_stock_runway', 'vw_stock_runway_warehouse', 'vw_reorder_alert',
        'vw_stock_card',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_stock_card AS
            SELECT l.id AS ledger_id, l.txn_date, l.posted_at, l.warehouse_id, w.code AS warehouse_code,
                   l.material_id, m.code AS material_code, m.display_name AS material_name,
                   l.stock_status, l.movement_type, l.is_reversal, l.ref_doc_no,
                   d.code AS division_code, l.qty_kg,
                   GREATEST(l.qty_kg, 0) AS in_kg,
                   GREATEST(-l.qty_kg, 0) AS out_kg,
                   SUM(l.qty_kg) OVER (
                       PARTITION BY l.warehouse_id, l.material_id, l.stock_status
                       ORDER BY l.txn_date, l.id
                   ) AS balance_kg
            FROM trx_stock_ledger l
            JOIN md_warehouses w ON w.id = l.warehouse_id
            JOIN md_materials m ON m.id = l.material_id
            LEFT JOIN md_divisions d ON d.id = l.division_id
        SQL);

        if (! $this->readonlyRoleExists()) {
            return;
        }

        $role = self::READONLY_ROLE;

        DB::unprepared("DO \$\$ BEGIN EXECUTE format('GRANT CONNECT ON DATABASE %I TO {$role}', current_database()); END \$\$");
        DB::unprepared("GRANT USAGE ON SCHEMA public TO {$role}");
        DB::unprepared('GRANT SELECT ON '.implode(', ', $this->readonlyViews)." TO {$role}");
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS vw_stock_card');

        if (! $this->readonlyRoleExists()) {
            return;
        }

        $views = array_diff($this->readonlyViews, ['vw_stock_card']);

        DB::unprepared('REVOKE SELECT ON '.implode(', ', $views).' FROM '.self::READONLY_ROLE);
    }

    private function readonlyRoleExists(): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [self::READONLY_ROLE]) !== null;
    }
};
