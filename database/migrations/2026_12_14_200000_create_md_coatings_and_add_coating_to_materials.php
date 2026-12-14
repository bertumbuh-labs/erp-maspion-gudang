<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Coating (lapisan warna) menjadi bagian identitas bahan, misalnya circle berwarna Violet atau Hijau.
 *
 * Semua bahan yang sudah ada otomatis berstatus Plain (tanpa coating). Kode dan nama tampilan
 * bahan Plain tidak berubah sama sekali, hanya bahan berwarna yang diberi akhiran warna.
 * Tidak ada data yang dihapus, digabung, atau dipindahkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_coatings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 40);
            $table->boolean('is_plain')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        DB::statement('CREATE UNIQUE INDEX md_coatings_code_unique ON md_coatings (code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX md_coatings_single_plain ON md_coatings (is_plain) WHERE is_plain AND deleted_at IS NULL');

        $plainId = DB::table('md_coatings')->insertGetId([
            'code' => 'PLAIN',
            'name' => 'Plain',
            'is_plain' => true,
            'is_active' => true,
            'notes' => 'Tanpa coating. Bawaan semua bahan.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('md_materials', function (Blueprint $table) {
            $table->foreignId('coating_id')->nullable()->after('cast_type')->constrained('md_coatings');
        });

        DB::table('md_materials')->update(['coating_id' => $plainId]);

        DB::statement('ALTER TABLE md_materials ALTER COLUMN coating_id SET NOT NULL');

        DB::statement('DROP INDEX md_materials_spec_unique');

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, cast_type, coating_id, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW vw_materials AS
            SELECT m.id, m.code, m.display_name, m.form, m.cast_type, a.code AS alloy, t.code AS temper,
                   m.thickness_mm, m.diameter_mm, m.width_mm, m.length_mm, m.weight_per_piece_kg,
                   m.weight_override, m.is_active, m.legacy_codes, c.name AS coating
            FROM md_materials m
            JOIN md_alloys a ON a.id = m.alloy_id
            JOIN md_tempers t ON t.id = m.temper_id
            JOIN md_coatings c ON c.id = m.coating_id
            WHERE m.deleted_at IS NULL
        SQL);
    }

    /**
     * Gagal dengan sengaja bila sudah ada bahan berwarna, karena kolom coating dibuang dan bahan
     * berwarna akan bertabrakan dengan bahan Plain berukuran sama. Hapus atau nonaktifkan dulu.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW vw_materials');

        DB::statement(<<<'SQL'
            CREATE VIEW vw_materials AS
            SELECT m.id, m.code, m.display_name, m.form, m.cast_type, a.code AS alloy, t.code AS temper,
                   m.thickness_mm, m.diameter_mm, m.width_mm, m.length_mm, m.weight_per_piece_kg,
                   m.weight_override, m.is_active, m.legacy_codes
            FROM md_materials m
            JOIN md_alloys a ON a.id = m.alloy_id
            JOIN md_tempers t ON t.id = m.temper_id
            WHERE m.deleted_at IS NULL
        SQL);

        if (DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null) {
            DB::unprepared('GRANT SELECT ON vw_materials TO erp_readonly');
        }

        DB::statement('DROP INDEX md_materials_spec_unique');

        Schema::table('md_materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coating_id');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, cast_type, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

        Schema::dropIfExists('md_coatings');
    }
};
