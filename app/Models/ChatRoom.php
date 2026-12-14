<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu ruang obrolan. Saat ini hanya ada room umum (`kind` = umum) untuk semua user.
 */
#[Table('chat_rooms')]
#[Unguarded]
class ChatRoom extends Model
{
    public const KIND_GENERAL = 'umum';

    public $timestamps = false;

    public static function general(): self
    {
        return self::query()->firstOrCreate(['kind' => self::KIND_GENERAL], ['name' => 'Umum']);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }
}
