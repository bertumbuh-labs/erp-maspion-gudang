<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\Machine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Machine>
 */
class MachineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('M?????')),
            'name' => 'Mesin '.fake()->word(),
            'division_id' => Division::factory(),
            'is_active' => true,
        ];
    }
}
