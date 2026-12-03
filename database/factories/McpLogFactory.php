<?php

namespace Database\Factories;

use App\Models\McpLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<McpLog>
 */
class McpLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tool' => fake()->randomElement(['check_stock', 'warehouse_summary', 'open_orders']),
            'arguments' => ['warehouse' => 'AA'],
            'result_rows' => fake()->numberBetween(0, 25),
            'status' => McpLog::STATUS_OK,
            'duration_ms' => fake()->numberBetween(5, 400),
        ];
    }

    public function denied(): static
    {
        return $this->state(fn () => ['status' => McpLog::STATUS_DENIED, 'result_rows' => null]);
    }
}
