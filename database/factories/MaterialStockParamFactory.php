<?php

namespace Database\Factories;

use App\Enums\MovementClass;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaterialStockParam>
 */
class MaterialStockParamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'material_id' => Material::factory(),
            'warehouse_id' => Warehouse::factory(),
            'movement_class' => MovementClass::Normal,
            'buffer_kg' => 0,
        ];
    }
}
