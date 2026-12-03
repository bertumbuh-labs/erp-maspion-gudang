<?php

namespace Database\Factories;

use App\Enums\ProductComponentType;
use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductComponent>
 */
class ProductComponentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'division_id' => Division::factory(),
            'component' => ProductComponentType::Body,
            'material_id' => Material::factory(),
            'pieces_per_unit' => 1,
        ];
    }
}
