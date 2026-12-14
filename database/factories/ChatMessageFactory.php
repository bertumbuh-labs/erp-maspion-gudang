<?php

namespace Database\Factories;

use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'chat_room_id' => fn () => ChatRoom::general()->id,
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
            'created_at' => now(),
        ];
    }

    /** Balasan asisten, tanpa pengirim. */
    public function fromAssistant(string $name = 'Karjo'): static
    {
        return $this->state(fn () => ['user_id' => null, 'assistant_name' => $name]);
    }

    /** Pesan yang sudah lewat masa simpan. */
    public function oldDays(int $days): static
    {
        return $this->state(fn () => ['created_at' => now()->subDays($days)]);
    }
}
