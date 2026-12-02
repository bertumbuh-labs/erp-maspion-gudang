<?php

namespace Database\Factories;

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Models\Alloy;
use App\Models\Material;
use App\Models\Temper;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Kode, nama, dan berat diisi otomatis oleh model saat disimpan.
 *
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'form' => MaterialForm::Circle,
            'cast_type' => CastType::CC,
            'alloy_id' => Alloy::factory(),
            'temper_id' => Temper::factory(),
            'thickness_mm' => fake()->unique()->randomFloat(2, 0.2, 3),
            'diameter_mm' => fake()->randomFloat(0, 150, 900),
            'is_active' => true,
        ];
    }

    public function coil(): static
    {
        return $this->state(fn () => ['form' => MaterialForm::Coil, 'diameter_mm' => null, 'width_mm' => 110]);
    }

    public function rectangle(): static
    {
        return $this->state(fn () => [
            'form' => MaterialForm::Rectangle, 'cast_type' => CastType::DC,
            'diameter_mm' => null, 'width_mm' => 500, 'length_mm' => 750,
        ]);
    }
}
