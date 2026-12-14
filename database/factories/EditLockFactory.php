<?php

namespace Database\Factories;

use App\Models\EditLock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EditLock>
 */
class EditLockFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lockable_type' => 'trx_purchase_orders',
            'lockable_id' => fake()->unique()->numberBetween(1, 1_000_000),
            'user_id' => User::factory(),
            'token' => Str::random(40),
            'acquired_at' => now(),
            'heartbeat_at' => now(),
        ];
    }

    /** Pemegangnya sudah berhenti mengirim denyut (tab mati atau koneksi putus). */
    public function expired(): static
    {
        return $this->state(fn () => ['heartbeat_at' => now()->subMinutes(10)]);
    }
}
