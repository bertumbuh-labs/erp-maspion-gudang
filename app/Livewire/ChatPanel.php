<?php

namespace App\Livewire;

use App\Jobs\AnswerChatQuestion;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use App\Services\AiHelp\AiHelpAssistant;
use App\Services\Chat\ChatMessages;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tombol melayang Chat dan panel obrolan di sisi kanan. Saat ini satu room umum untuk semua user.
 *
 * Pesan baru diambil lewat polling: 4 detik selagi panel terbuka, 30 detik selagi tertutup
 * (hanya untuk penanda belum dibaca). Selama belum ada pesan baru, polling tidak merender ulang.
 */
class ChatPanel extends Component
{
    public const TAB_ALL = 'semua';

    public const TAB_SAVED = 'tersimpan';

    public bool $open = false;

    public string $tab = self::TAB_ALL;

    public string $body = '';

    #[Locked]
    public int $roomId = 0;

    #[Locked]
    public int $lastReadId = 0;

    #[Locked]
    public int $seenLatestId = 0;

    public function mount(ChatMessages $chat): void
    {
        $user = $this->user();
        $room = ChatRoom::general();

        $this->roomId = $room->id;
        $this->lastReadId = $chat->lastReadId($user, $room->id);
        $this->seenLatestId = $chat->latestId($room->id);
    }

    /**
     * Dipanggil browser saat panel dibuka. Menutup panel tidak perlu ke server.
     */
    public function setOpen(ChatMessages $chat, bool $open): void
    {
        $this->open = $open;

        if ($open) {
            $this->markAsRead($chat);
        }
    }

    public function showTab(string $tab): void
    {
        $this->tab = $tab === self::TAB_SAVED ? self::TAB_SAVED : self::TAB_ALL;
    }

    /**
     * Polling. Tidak merender ulang selama belum ada pesan baru di room.
     */
    public function refresh(ChatMessages $chat): void
    {
        $latest = $chat->latestId($this->roomId);

        if ($latest === $this->seenLatestId) {
            $this->skipRender();

            return;
        }

        $this->seenLatestId = $latest;

        if ($this->open) {
            $this->markAsRead($chat);
        }
    }

    public function send(ChatMessages $chat, AiHelpAssistant $assistant): void
    {
        $user = $this->user();
        $body = trim($this->body);

        if ($body === '') {
            return;
        }

        $maxLength = (int) config('erp.chat.max_message_length');

        if (mb_strlen($body) > $maxLength) {
            $this->dispatch('toast', message: "Pesan terlalu panjang. Maksimal {$maxLength} karakter.", kind: 'error');

            return;
        }

        $rateKey = "chat:minute:{$user->id}";

        if (RateLimiter::tooManyAttempts($rateKey, (int) config('erp.chat.per_minute'))) {
            $this->dispatch('toast', message: 'Terlalu cepat. Tunggu sebentar lalu kirim lagi.', kind: 'error');

            return;
        }

        RateLimiter::hit($rateKey, 60);

        $asksAssistant = $chat->mentionsAssistant($body) && $this->assistantMayAnswer($assistant, $user);

        $message = $chat->post($user, $this->roomId, $body, $asksAssistant);

        if ($asksAssistant) {
            AnswerChatQuestion::dispatch($message->id);
        }

        $this->body = '';
        $this->tab = self::TAB_ALL;
        $this->markAsRead($chat);
        $this->dispatch('chat-updated');
    }

    /**
     * Simpan atau lepas simpan satu pesan untuk user yang sedang masuk saja.
     */
    public function toggleSaved(int $messageId): void
    {
        $user = $this->user();

        $message = ChatMessage::query()->find($messageId);

        if ($message === null) {
            $this->dispatch('toast', message: 'Pesan itu sudah dihapus.', kind: 'error');

            return;
        }

        try {
            $user->savedChatMessages()->toggle($message->id);
        } catch (QueryException) {
            $this->dispatch('toast', message: 'Pesan itu sudah dihapus.', kind: 'error');
        }
    }

    public function render()
    {
        $user = $this->user();
        $chat = app(ChatMessages::class);
        $savedIds = [];
        $messages = collect();

        if ($this->open) {
            $savedIds = $user->savedChatMessages()->pluck('chat_messages.id')->all();

            $messages = $this->tab === self::TAB_SAVED
                ? $user->savedChatMessages()->with('user:id,name')->orderBy('chat_messages.id')->get()
                : ChatMessage::query()
                    ->with('user:id,name')
                    ->where('chat_room_id', $this->roomId)
                    ->latest('id')
                    ->limit((int) config('erp.chat.history_limit'))
                    ->get()
                    ->reverse()
                    ->values();
        }

        return view('livewire.chat-panel', [
            'assistantAnswering' => $this->open && $this->tab === self::TAB_ALL && $chat->assistantIsAnswering($this->roomId),
            'assistantName' => AiHelpAssistant::personaName(),
            'messages' => $messages,
            'savedIds' => array_flip($savedIds),
            'unread' => $this->open ? 0 : $chat->unreadCount($user, $this->roomId, $this->lastReadId),
            'currentUserId' => $user->id,
        ]);
    }

    /**
     * Sebutan @bantuan/@ai hanya dijawab bila asisten aktif dan batas pertanyaan user belum habis.
     * Pesannya sendiri tetap terkirim; alasan penolakan muncul sebagai toast.
     */
    private function assistantMayAnswer(AiHelpAssistant $assistant, User $user): bool
    {
        if (! $assistant->isConfigured()) {
            $this->dispatch('toast', message: 'Bantuan belum diaktifkan. Hubungi administrator.', kind: 'error');

            return false;
        }

        $throttled = $assistant->throttle($user->id);

        if ($throttled !== null) {
            $this->dispatch('toast', message: $throttled, kind: 'error');
        }

        return $throttled === null;
    }

    private function markAsRead(ChatMessages $chat): void
    {
        $latest = $chat->latestId($this->roomId);

        $this->seenLatestId = $latest;

        if ($latest > $this->lastReadId) {
            $chat->markRead($this->user(), $this->roomId, $latest);
            $this->lastReadId = $latest;
        }
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        return $user;
    }
}
