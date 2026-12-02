<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        $warehouses = [
            'AA' => 'Gudang Bahan AA (Lokal + Yapan)',
            'A3' => 'Gudang Bahan A3',
            'A3-MKD' => 'Gudang Bahan A3 MKD',
            'BLG' => 'Gudang Bahan BLG',
        ];

        foreach ($warehouses as $code => $name) {
            Warehouse::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }
    }
}
