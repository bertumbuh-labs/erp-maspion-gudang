<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data gudang tidak mencatat jenis cor (CC/DC), jadi jenis cor menjadi atribut opsional
 * dan keluar dari aturan unik bahan. Ditambah bentuk oval dan kolom kode lama gudang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX md_materials_spec_unique');
        DB::statement('ALTER TABLE md_materials ALTER COLUMN cast_type DROP NOT NULL');
        DB::statement('ALTER TABLE md_materials ADD COLUMN legacy_codes TEXT NULL');

        DB::statement('ALTER TABLE md_materials DROP CONSTRAINT md_materials_form_check');
        DB::statement("ALTER TABLE md_materials ADD CONSTRAINT md_materials_form_check CHECK (form IN ('circle','coil','sheet','rectangle','oval','other'))");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW vw_materials AS
            SELECT m.id, m.code, m.display_name, m.form, m.cast_type,
                   a.code AS alloy, t.code AS temper,
                   m.thickness_mm, m.diameter_mm, m.width_mm, m.length_mm,
                   m.weight_per_piece_kg, m.weight_override, m.is_active,
                   m.legacy_codes
            FROM md_materials m
            JOIN md_alloys a ON a.id = m.alloy_id
            JOIN md_tempers t ON t.id = m.temper_id
            WHERE m.deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS vw_materials');
        DB::statement('DROP INDEX md_materials_spec_unique');
        DB::statement('ALTER TABLE md_materials DROP COLUMN legacy_codes');
        DB::statement("UPDATE md_materials SET cast_type = 'CC' WHERE cast_type IS NULL");
        DB::statement('ALTER TABLE md_materials ALTER COLUMN cast_type SET NOT NULL');
        DB::statement('ALTER TABLE md_materials DROP CONSTRAINT md_materials_form_check');
        DB::statement("ALTER TABLE md_materials ADD CONSTRAINT md_materials_form_check CHECK (form IN ('circle','coil','sheet','rectangle','other'))");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, cast_type, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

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
    }
};
