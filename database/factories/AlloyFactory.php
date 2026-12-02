<?php

namespace Database\Factories;

use App\Models\Alloy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alloy>
 */
class AlloyFactory extends Factory
{
    public function definition(): array
    {
        $code = (string) fake()->unique()->numberBetween(1000, 8999);

        return ['code' => $code, 'name' => "Aluminium {$code}", 'density' => 2.70, 'is_active' => true];
    }
}
