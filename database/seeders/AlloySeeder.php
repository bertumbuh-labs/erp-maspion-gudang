<?php

namespace Database\Seeders;

use App\Models\Alloy;
use Illuminate\Database\Seeder;

class AlloySeeder extends Seeder
{
    /**
     * Density 2,70 untuk semua alloy: berat timbangan gudang memakai angka ini
     * (selisih dengan rumus <= 1%, data seed 2 Desember 2026).
     */
    public function run(): void
    {
        $alloys = [
            ['code' => '1100', 'name' => 'Aluminium 1100', 'density' => 2.70],
            ['code' => '3003', 'name' => 'Aluminium 3003', 'density' => 2.70],
            ['code' => '5052', 'name' => 'Aluminium 5052', 'density' => 2.70],
            ['code' => '6061', 'name' => 'Aluminium 6061', 'density' => 2.70],
        ];

        foreach ($alloys as $alloy) {
            Alloy::firstOrCreate(['code' => $alloy['code']], $alloy);
        }
    }
}
