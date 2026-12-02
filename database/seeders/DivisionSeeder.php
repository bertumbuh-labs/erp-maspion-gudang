<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class DivisionSeeder extends Seeder
{
    /**
     * LIS 2 tidak ikut sistem. `OTHER` menampung kode AA, AMI, SS, PLASTIC sementara
     * (docs 05 butir A2); gudangnya AA dan bisa diubah.
     */
    public function run(): void
    {
        $divisions = [
            ['AA-LOCAL', 'AA Local', 'AA', ['AA LOCAL']],
            ['AA-YAPAN', 'AA Yapan', 'AA', ['AA YAPAN']],
            ['AIII', 'Aluminium III', 'A3', ['AIII']],
            ['A3-MIKADO', 'A3 Mikado', 'A3-MKD', ['A3-MIKADO', 'MIKADO']],
            ['BLG', 'BLG (Metal Ware)', 'BLG', ['BLG']],
            ['OTHER', 'Divisi lain', 'AA', ['AA', 'AMI', 'SS', 'PLASTIC']],
        ];

        $warehouses = Warehouse::pluck('id', 'code');

        foreach ($divisions as [$code, $name, $warehouse, $aliases]) {
            Division::firstOrCreate(['code' => $code], [
                'name' => $name,
                'warehouse_id' => $warehouses[$warehouse],
                'po_aliases' => $aliases,
            ]);
        }
    }
}
