<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gudang memisahkan stok CC dan DC, jadi jenis cor kembali menjadi bagian identitas bahan.
 * Bahan CC dan DC dengan ukuran sama boleh ada berdampingan, dan kode serta nama tampilannya
 * diberi akhiran jenis cor ("1100-H0-0.75x400-CC", "0,75 × 400 · 1100 H0 · CC").
 *
 * Bahan yang jenis cornya masih kosong tidak diubah. Tidak ada data yang dihapus atau digabung.
 * Jenis cor kosong dihitung sebagai nilai tersendiri oleh indeks (NULLS NOT DISTINCT).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX md_materials_spec_unique');

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, cast_type, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            UPDATE md_materials
            SET code = code || '-' || cast_type,
                display_name = display_name || ' · ' || cast_type
            WHERE cast_type IS NOT NULL
        SQL);
    }

    /**
     * Gagal dengan sengaja bila sudah ada bahan CC dan DC berukuran sama, karena indeks lama
     * melarangnya. Gabungkan atau hapus salah satunya dulu sebelum membatalkan migrasi ini.
     */
    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE md_materials
            SET code = left(code, length(code) - 3),
                display_name = left(display_name, length(display_name) - 5)
            WHERE cast_type IS NOT NULL
              AND right(code, 3) = '-' || cast_type
        SQL);

        DB::statement('DROP INDEX md_materials_spec_unique');

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);
    }
};
