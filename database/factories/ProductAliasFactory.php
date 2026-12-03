<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductAlias>
 */
class ProductAliasFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'alias' => strtoupper(fake()->unique()->bothify('ALIAS ??? ##')),
            'division_id' => null,
            'alias_type' => 'lainnya',
        ];
    }
}
