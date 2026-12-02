<?php

namespace Database\Factories;

use App\Enums\SupplierType;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('S????')),
            'name' => fake()->unique()->company(),
            'country' => 'CN',
            'type' => SupplierType::Import,
            'currency' => 'USD',
            'lead_time_days' => 90,
            'is_active' => true,
        ];
    }

    public function local(): static
    {
        return $this->state(fn () => ['country' => 'ID', 'type' => SupplierType::Local, 'currency' => 'IDR']);
    }
}
