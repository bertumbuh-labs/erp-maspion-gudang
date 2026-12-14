<?php

namespace Database\Factories;

use App\Models\Coating;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coating>
 */
class CoatingFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->lexify('Warna ????');

        return ['code' => strtoupper(str_replace(' ', '', $name)), 'name' => $name, 'is_active' => true];
    }
}
