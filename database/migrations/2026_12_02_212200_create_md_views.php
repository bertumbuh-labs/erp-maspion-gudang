<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * View untuk dashboard dan konektor MCP (docs 03 bagian 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW vw_materials AS
            SELECT m.id, m.code, m.display_name, m.form, m.cast_type,
                   a.code AS alloy, t.code AS temper,
                   m.thickness_mm, m.diameter_mm, m.width_mm, m.length_mm,
                   m.weight_per_piece_kg, m.weight_override, m.is_active
            FROM md_materials m
            JOIN md_alloys a ON a.id = m.alloy_id
            JOIN md_tempers t ON t.id = m.temper_id
            WHERE m.deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW vw_products_bom AS
            SELECT p.id AS product_id, p.code AS product_code, p.name AS product_name,
                   c.name AS category, d.code AS division,
                   pc.component, m.id AS material_id, m.code AS material_code,
                   m.display_name AS material_name, pc.pieces_per_unit, m.weight_per_piece_kg,
                   ROUND(pc.pieces_per_unit * m.weight_per_piece_kg, 4) AS kg_per_unit,
                   pc.scrap_pct
            FROM md_product_components pc
            JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
            JOIN md_product_categories c ON c.id = p.category_id
            JOIN md_divisions d ON d.id = p.division_id
            JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW vw_material_usage_map AS
            SELECT m.id AS material_id, m.code AS material_code, m.display_name AS material_name,
                   p.id AS product_id, p.code AS product_code, p.name AS product_name,
                   d.code AS division, pc.component, pc.pieces_per_unit
            FROM md_product_components pc
            JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
            JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
            JOIN md_divisions d ON d.id = p.division_id
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS vw_material_usage_map');
        DB::statement('DROP VIEW IF EXISTS vw_products_bom');
        DB::statement('DROP VIEW IF EXISTS vw_materials');
    }
};
