<?php

namespace Database\Seeders;

use App\Models\Coating;
use Illuminate\Database\Seeder;

class CoatingSeeder extends Seeder
{
    /**
     * Plain selalu ada. Warna lain ditambah dari menu Master data > Coating.
     */
    public function run(): void
    {
        Coating::plain();
    }
}
