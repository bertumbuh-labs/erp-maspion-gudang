<?php

namespace App\Livewire;

use App\Services\AiHelp\AiHelpAssistant;
use App\Services\AiHelp\AiHelpException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tombol melayang Bantuan dan panel tanya-jawab di sisi kanan.
 * Percakapan disimpan di session supaya tidak hilang saat pindah halaman.
 */
class AiHelp extends Component
{
    private const SESSION_KEY = 'ai_help.messages';

    /**
     * @var list<array{role: string, content: string}>
     */
    #[Locked]
    public array $messages = [];

    public string $question = '';

    public ?string $page = null;

    public function mount(?string $page = null): void
    {
        $this->page = $page;
        $this->messages = session(self::SESSION_KEY, []);
    }

    public function send(AiHelpAssistant $assistant): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        $question = trim($this->question);

        if ($question === '') {
            return;
        }

        $maxLength = (int) config('erp.ai_help.max_question_length');

        if (mb_strlen($question) > $maxLength) {
            $this->dispatch('toast', message: "Pertanyaan terlalu panjang. Maksimal {$maxLength} karakter.", kind: 'error');

            return;
        }

        if (($throttled = $assistant->throttle($user->id)) !== null) {
            $this->dispatch('toast', message: $throttled, kind: 'error');

            return;
        }

        try {
            $answer = $assistant->ask($user, $this->messages, $question, $this->page);
        } catch (AiHelpException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), kind: 'error');

            return;
        }

        $this->messages = array_slice([
            ...$this->messages,
            ['role' => 'user', 'content' => $question],
            ['role' => 'assistant', 'content' => $answer],
        ], -(int) config('erp.ai_help.max_history_messages') * 2);

        session([self::SESSION_KEY => $this->messages]);

        $this->question = '';
        $this->dispatch('ai-help-updated');
    }

    public function clear(): void
    {
        $this->messages = [];
        $this->question = '';

        session()->forget(self::SESSION_KEY);
    }

    public function render()
    {
        return view('livewire.ai-help', [
            'assistantName' => AiHelpAssistant::personaName(),
            'suggestions' => [
                'Bagaimana cara mencatat penerimaan bahan?',
                'Kenapa pemakaian saya ditolak karena stok tidak cukup?',
                'Cara menghitung berat bahan circle?',
                'Apa bedanya Draft dan Final?',
            ],
        ]);
    }
}
