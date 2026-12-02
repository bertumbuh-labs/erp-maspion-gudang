<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * LIS 2 tidak ikut sistem (keputusan pemilik, dokumen 05 butir A1).
 * User yang terikat ke gudang ini otomatis menjadi "semua gudang" lewat nullOnDelete.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('md_warehouses')->where('code', 'LIS2')->delete();
    }

    public function down(): void
    {
        DB::table('md_warehouses')->insertOrIgnore([
            'code' => 'LIS2',
            'name' => 'Gudang Bahan LIS 2',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
