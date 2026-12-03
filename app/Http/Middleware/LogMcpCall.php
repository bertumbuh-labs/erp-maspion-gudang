<?php

namespace App\Http\Middleware;

use App\Models\McpLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mencatat setiap panggilan tool Claude ke trx_mcp_logs (docs 06 bagian 7).
 * Dipasang setelah login OAuth tetapi sebelum pemeriksaan akses, supaya penolakan ikut tercatat.
 * Kegagalan mencatat tidak boleh membuat panggilan Claude gagal.
 */
class LogMcpCall
{
    private const DENIED_STATUS_CODES = [403, 429];

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $response = $next($request);

        $call = $request->json()->all();

        if (($call['method'] ?? null) === 'tools/call' && is_string($call['params']['name'] ?? null)) {
            try {
                $this->record($request, $response, $call['params'], (int) ((hrtime(true) - $startedAt) / 1_000_000));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }

    /**
     * @param  array{name: string, arguments?: mixed}  $params
     */
    private function record(Request $request, Response $response, array $params, int $durationMs): void
    {
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        McpLog::create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'tool' => mb_substr($params['name'], 0, 60),
            'arguments' => $arguments === [] ? null : $arguments,
            'result_rows' => $this->resultRows($response),
            'status' => $this->status($response),
            'duration_ms' => $durationMs,
        ]);
    }

    private function status(Response $response): string
    {
        if (in_array($response->getStatusCode(), self::DENIED_STATUS_CODES, true)) {
            return McpLog::STATUS_DENIED;
        }

        $body = $this->body($response);
        $failed = ! $response->isSuccessful() || isset($body['error']) || ($body['result']['isError'] ?? false) === true;

        return $failed ? McpLog::STATUS_ERROR : McpLog::STATUS_OK;
    }

    /**
     * Jumlah baris data yang dikembalikan: daftar terpanjang di tingkat atas keluaran terstruktur.
     */
    private function resultRows(Response $response): ?int
    {
        $structured = $this->body($response)['result']['structuredContent'] ?? null;

        if (! is_array($structured)) {
            return null;
        }

        return max(0, ...array_values(array_map(
            fn (mixed $value): int => is_array($value) && array_is_list($value) ? count($value) : 0,
            $structured,
        )));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Response $response): array
    {
        if (! $response instanceof JsonResponse && $response->headers->get('Content-Type') !== 'application/json') {
            return [];
        }

        $decoded = json_decode((string) $response->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
