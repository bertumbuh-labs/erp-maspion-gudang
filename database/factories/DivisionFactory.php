<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Division>
 */
class DivisionFactory extends Factory
{
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('D???'));

        return [
            'code' => $code,
            'name' => 'Divisi '.$code,
            'warehouse_id' => Warehouse::factory(),
            'po_aliases' => [$code],
            'is_active' => true,
        ];
    }
}
