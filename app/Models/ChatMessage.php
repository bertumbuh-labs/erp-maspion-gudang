<?php

namespace App\Models;

use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu pesan teks di chat room. Dihapus otomatis setelah masa simpan habis,
 * kecuali masih disimpan (diberi bintang) oleh minimal satu user.
 */
#[Table('chat_messages')]
#[Unguarded]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'asks_assistant' => 'boolean'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoom::class, 'chat_room_id');
    }

    /**
     * Balasan asisten untuk pesan ini (bila pesan ini bertanya ke asisten).
     */
    public function reply(): HasOne
    {
        return $this->hasOne(self::class, 'reply_to_id');
    }

    /**
     * Pesan dari asisten Bantuan: tidak punya pengirim, hanya nama asistennya.
     */
    public function isFromAssistant(): bool
    {
        return $this->assistant_name !== null;
    }

    public function senderName(): string
    {
        return $this->assistant_name ?? $this->user?->name ?? 'User dihapus';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * User yang menyimpan pesan ini. Penandanya pribadi, user lain tidak melihatnya.
     */
    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_saved_messages', 'chat_message_id', 'user_id');
    }
}
