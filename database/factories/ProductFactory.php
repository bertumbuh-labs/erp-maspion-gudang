<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('P??-###')),
            'name' => 'Produk '.fake()->unique()->word(),
            'category_id' => ProductCategory::factory(),
            'name_status' => 'baku',
            'is_active' => true,
        ];
    }
}
