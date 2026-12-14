<?php

namespace App\Jobs;

use App\Models\ChatMessage;
use App\Services\AiHelp\AiHelpAssistant;
use App\Services\AiHelp\AiHelpException;
use App\Services\Chat\ChatMessages;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menjawab pesan chat yang menyebut @bantuan atau @ai. Berjalan di antrean karena Claude
 * bisa butuh puluhan detik. Hanya dicoba sekali supaya satu pertanyaan tidak dijawab ganda.
 */
class AnswerChatQuestion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $questionId) {}

    public function handle(AiHelpAssistant $assistant, ChatMessages $chat): void
    {
        $question = ChatMessage::query()->with('user')->find($this->questionId);

        if ($question === null || $question->user === null || $question->reply()->exists()) {
            return;
        }

        $name = AiHelpAssistant::personaName();
        $text = $chat->questionText($question->body);

        try {
            $answer = $assistant->ask(
                $question->user,
                $chat->assistantHistory($question->user, $question),
                $text !== '' ? $text : 'Halo',
                'Chat room',
            );
        } catch (AiHelpException $exception) {
            $answer = $exception->getMessage();
        }

        $chat->postAssistantReply($question, $name, $answer);
    }

    /**
     * Kegagalan tak terduga: tetap beri balasan supaya "sedang mengetik" tidak menggantung.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Chat: asisten gagal menjawab.', ['question' => $this->questionId, 'error' => $exception?->getMessage()]);

        $question = ChatMessage::query()->find($this->questionId);

        if ($question !== null && ! $question->reply()->exists()) {
            app(ChatMessages::class)->postAssistantReply(
                $question,
                AiHelpAssistant::personaName(),
                'Maaf, saya gagal menjawab. Coba tanya lagi sebentar lagi.',
            );
        }
    }
}
