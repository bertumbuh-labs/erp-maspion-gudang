<?php

namespace App\Services\AiHelp;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pemanggil Claude (Anthropic Messages API) untuk widget AI Help.
 * Knowledge dikirim sebagai blok system yang di-cache, jadi pesan berikutnya murah.
 */
class AiHelpAssistant
{
    public function __construct(private readonly KnowledgeBase $knowledge) {}

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * @param  list<array{role: string, content: string}>  $history  Percakapan sebelumnya, urut lama ke baru.
     */
    public function ask(User $user, array $history, string $question, ?string $page = null): string
    {
        if (! $this->isConfigured()) {
            throw new AiHelpException('AI Help belum diaktifkan. Hubungi administrator.');
        }

        $response = $this->send([
            'model' => config('services.anthropic.model'),
            'max_tokens' => (int) config('erp.ai_help.max_output_tokens'),
            'temperature' => 0.2,
            'system' => [
                [
                    'type' => 'text',
                    'text' => $this->knowledge->systemText(),
                    'cache_control' => ['type' => 'ephemeral'],
                ],
                [
                    'type' => 'text',
                    'text' => $this->contextText($user, $page),
                ],
            ],
            'messages' => $this->messages($history, $question),
        ]);

        $answer = trim(collect($response->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode("\n"));

        if ($answer === '') {
            throw new AiHelpException('AI Help tidak memberi jawaban. Coba ulangi pertanyaan Anda.');
        }

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload): Response
    {
        try {
            $response = Http::baseUrl((string) config('services.anthropic.base_url'))
                ->withHeaders([
                    'x-api-key' => (string) config('services.anthropic.key'),
                    'anthropic-version' => '2023-06-01',
                ])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('erp.ai_help.timeout_seconds'))
                ->post('/v1/messages', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('AI Help: tidak bisa terhubung ke Claude.', ['error' => $exception->getMessage()]);

            throw new AiHelpException('AI Help sedang tidak bisa dihubungi. Coba lagi sebentar lagi.');
        }

        if ($response->failed()) {
            Log::error('AI Help: Claude menolak permintaan.', [
                'status' => $response->status(),
                'type' => $response->json('error.type'),
                'message' => $response->json('error.message'),
            ]);

            throw new AiHelpException(match (true) {
                $response->status() === 429 || $response->status() === 529 => 'AI Help sedang ramai. Coba lagi sebentar lagi.',
                default => 'AI Help sedang bermasalah. Hubungi administrator bila terus terjadi.',
            });
        }

        return $response;
    }

    /**
     * Hanya peran user/assistant yang dipercaya, teks dipotong, dan harus berselang-seling
     * diawali pesan user (syarat Messages API).
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function messages(array $history, string $question): array
    {
        $limit = (int) config('erp.ai_help.max_history_messages');
        $maxLength = (int) config('erp.ai_help.max_question_length') * 4;

        $messages = [];

        foreach (array_slice($history, -$limit) as $message) {
            $role = $message['role'] ?? null;
            $content = trim((string) ($message['content'] ?? ''));

            if (! in_array($role, ['user', 'assistant'], true) || $content === '') {
                continue;
            }

            if ($messages !== [] && end($messages)['role'] === $role) {
                continue;
            }

            if ($messages === [] && $role !== 'user') {
                continue;
            }

            $messages[] = ['role' => $role, 'content' => Str::limit($content, $maxLength, '')];
        }

        if ($messages !== [] && end($messages)['role'] === 'user') {
            array_pop($messages);
        }

        $messages[] = ['role' => 'user', 'content' => $question];

        return $messages;
    }

    private function contextText(User $user, ?string $page): string
    {
        $lines = [
            '# KONTEKS PENGGUNA (dari aplikasi)',
            'Tanggal hari ini: '.now()->translatedFormat('j F Y'),
            'Level akun: '.$user->roleLabel(),
            'Gudang akun: '.($user->warehouse?->code ?? 'semua gudang'),
        ];

        if (filled($page)) {
            $lines[] = 'Halaman yang sedang dibuka: '.$page;
        }

        return implode("\n", $lines);
    }
}
