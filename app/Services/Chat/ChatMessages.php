<?php

namespace App\Services\Chat;

use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Logika chat room: kirim pesan, penanda "sudah dibaca", dan pembersihan pesan lama.
 *
 * ID pesan terbaru tiap room disimpan di cache supaya polling dari browser cukup
 * membandingkan dua angka tanpa menyentuh database selama belum ada pesan baru.
 */
class ChatMessages
{
    /** Sebutan yang memanggil asisten: @bantuan atau @ai (huruf besar/kecil sama saja). */
    private const MENTION_PATTERN = '/(?<![\w@])@(?:bantuan|ai)(?![\w])/iu';

    public function post(User $user, int $roomId, string $body, bool $asksAssistant = false): ChatMessage
    {
        return $this->store([
            'chat_room_id' => $roomId,
            'user_id' => $user->id,
            'body' => $body,
            'asks_assistant' => $asksAssistant,
        ]);
    }

    /**
     * Balasan asisten untuk satu pertanyaan. Tampil di room yang sama dengan pertanyaannya.
     */
    public function postAssistantReply(ChatMessage $question, string $assistantName, string $body): ChatMessage
    {
        return $this->store([
            'chat_room_id' => $question->chat_room_id,
            'user_id' => null,
            'assistant_name' => $assistantName,
            'body' => $body,
            'reply_to_id' => $question->id,
        ]);
    }

    /**
     * Pesan yang menyebut @bantuan atau @ai memanggil asisten.
     */
    public function mentionsAssistant(string $body): bool
    {
        return preg_match(self::MENTION_PATTERN, $body) === 1;
    }

    /**
     * Pertanyaan tanpa sebutan @bantuan/@ai, yang dikirim ke asisten.
     */
    public function questionText(string $body): string
    {
        return trim(preg_replace('/[ \t]+/u', ' ', (string) preg_replace(self::MENTION_PATTERN, ' ', $body)));
    }

    /**
     * Percakapan sebelumnya antara satu user dan asisten di chat room, urut lama ke baru.
     * Asisten tidak pernah melihat obrolan orang lain di room.
     *
     * @return list<array{role: string, content: string}>
     */
    public function assistantHistory(User $user, ChatMessage $question): array
    {
        $pairs = ChatMessage::query()
            ->where('user_id', $user->id)
            ->where('asks_assistant', true)
            ->where('id', '<', $question->id)
            ->where('created_at', '>=', now()->subDay())
            ->whereHas('reply')
            ->with('reply')
            ->latest('id')
            ->limit((int) config('erp.chat.assistant_history_pairs'))
            ->get()
            ->reverse();

        $history = [];

        foreach ($pairs as $pair) {
            $history[] = ['role' => 'user', 'content' => $this->questionText($pair->body)];
            $history[] = ['role' => 'assistant', 'content' => $pair->reply->body];
        }

        return $history;
    }

    /**
     * Apakah ada pertanyaan ke asisten di room ini yang belum dijawab (asisten "sedang mengetik").
     */
    public function assistantIsAnswering(int $roomId): bool
    {
        return ChatMessage::query()
            ->where('chat_room_id', $roomId)
            ->where('asks_assistant', true)
            ->where('created_at', '>=', now()->subMinutes((int) config('erp.chat.assistant_pending_minutes')))
            ->whereDoesntHave('reply')
            ->exists();
    }

    public function latestId(int $roomId): int
    {
        return (int) Cache::rememberForever(
            $this->latestKey($roomId),
            fn () => (int) ChatMessage::query()->where('chat_room_id', $roomId)->max('id'),
        );
    }

    /**
     * ID pesan terakhir yang sudah dibaca user di room ini. Baris dibuat saat pertama kali
     * user melihat chat, dengan posisi "sudah membaca semuanya", jadi user baru tidak
     * langsung punya puluhan pesan belum dibaca.
     */
    public function lastReadId(User $user, int $roomId): int
    {
        $existing = DB::table('chat_reads')
            ->where('user_id', $user->id)
            ->where('chat_room_id', $roomId)
            ->value('last_read_message_id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $latest = $this->latestId($roomId);
        $this->markRead($user, $roomId, $latest);

        return $latest;
    }

    public function markRead(User $user, int $roomId, int $messageId): void
    {
        DB::table('chat_reads')->upsert(
            [['user_id' => $user->id, 'chat_room_id' => $roomId, 'last_read_message_id' => $messageId]],
            ['user_id', 'chat_room_id'],
            ['last_read_message_id'],
        );
    }

    public function unreadCount(User $user, int $roomId, int $lastReadId): int
    {
        if ($this->latestId($roomId) <= $lastReadId) {
            return 0;
        }

        return ChatMessage::query()
            ->where('chat_room_id', $roomId)
            ->where('id', '>', $lastReadId)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->count();
    }

    /**
     * Hapus pesan yang lebih tua dari masa simpan dan tidak disimpan siapa pun.
     *
     * @return int jumlah pesan yang dihapus
     */
    public function prune(?int $days = null): int
    {
        $days ??= (int) config('erp.chat.retention_days');

        $deleted = ChatMessage::query()
            ->where('created_at', '<', now()->subDays($days))
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('chat_saved_messages')
                    ->whereColumn('chat_saved_messages.chat_message_id', 'chat_messages.id');
            })
            ->delete();

        if ($deleted > 0) {
            ChatRoom::query()->pluck('id')->each(fn (int $roomId) => Cache::forget($this->latestKey($roomId)));
        }

        return $deleted;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(array $attributes): ChatMessage
    {
        $message = ChatMessage::query()->create([...$attributes, 'created_at' => now()]);

        Cache::forever($this->latestKey($message->chat_room_id), $message->id);

        return $message;
    }

    private function latestKey(int $roomId): string
    {
        return "chat:latest:{$roomId}";
    }
}
