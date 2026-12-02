<?php

namespace Database\Factories;

use App\Models\Temper;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Temper>
 */
class TemperFactory extends Factory
{
    public function definition(): array
    {
        $code = 'H'.fake()->unique()->numberBetween(20, 99);

        return ['code' => $code, 'name' => "Temper {$code}", 'aliases' => [], 'is_active' => true];
    }
}
