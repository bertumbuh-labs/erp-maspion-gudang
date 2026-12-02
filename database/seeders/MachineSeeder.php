<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\Machine;
use Illuminate\Database\Seeder;

class MachineSeeder extends Seeder
{
    /**
     * Dari laporan pemakaian yapan.xls (sheet PAKAI) dan lokal.xls (sheet MLYW).
     * "Pounch" (Yapan) dan "Pound" (Local) dibuat terpisah karena milik divisi berbeda;
     * belum pasti keduanya mesin yang sama. Mesin A3 dan BLG menunggu data gudang.
     */
    public function run(): void
    {
        $machines = [
            ['YPN-PRESS', 'Mesin Press', 'AA-YAPAN'],
            ['YPN-POUNCH', 'Mesin Pounch', 'AA-YAPAN'],
            ['YPN-TEKO', 'Teko', 'AA-YAPAN'],
            ['LOC-PRESS', 'Mesin Press', 'AA-LOCAL'],
            ['LOC-POUND', 'Mesin Pound', 'AA-LOCAL'],
            ['LOC-TUMBUK', 'Tumbuk', 'AA-LOCAL'],
        ];

        $divisions = Division::pluck('id', 'code');

        foreach ($machines as [$code, $name, $divisionCode]) {
            if (! isset($divisions[$divisionCode])) {
                continue;
            }

            Machine::firstOrCreate(['code' => $code], ['name' => $name, 'division_id' => $divisions[$divisionCode]]);
        }
    }
}
