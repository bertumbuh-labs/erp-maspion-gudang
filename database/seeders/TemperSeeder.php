<?php

namespace Database\Seeders;

use App\Models\Temper;
use Illuminate\Database\Seeder;

class TemperSeeder extends Seeder
{
    /**
     * Alias dari penulisan di file gudang. `3S` dan `5S` adalah alloy (3003 dan 5052), bukan temper.
     * H11, H22, dan T6 tercatat di order YOTO, SHENMA, dan satu plat 6061.
     */
    public function run(): void
    {
        $tempers = [
            ['code' => 'H0', 'name' => 'Soft / annealed', 'aliases' => ['H-0', 'H-O', 'HO', 'O', 'SF']],
            ['code' => 'H12', 'name' => 'H12 (¼ hard)', 'aliases' => ['H-12', '¼']],
            ['code' => 'H14', 'name' => 'H14 (½ hard)', 'aliases' => ['H-14', '½ H']],
            ['code' => 'H18', 'name' => 'H18 (full hard)', 'aliases' => ['H-18']],
            ['code' => 'H11', 'name' => 'H11', 'aliases' => ['H-11']],
            ['code' => 'H22', 'name' => 'H22', 'aliases' => ['H-22']],
            ['code' => 'T6', 'name' => 'T6 (solution treated)', 'aliases' => []],
        ];

        foreach ($tempers as $temper) {
            Temper::firstOrCreate(['code' => $temper['code']], $temper);
        }
    }
}
