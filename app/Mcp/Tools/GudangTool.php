<?php

namespace App\Mcp\Tools;

use App\Support\MaterialParser;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Dasar semua tool konektor Claude (docs 06 bagian 6). Semua tool wajib membaca lewat
 * koneksi read-only, hanya dari view vw_*: lihat `database()`.
 */
abstract class GudangTool extends Tool
{
    /** Batas baris keluaran per tool. */
    protected const MAX_ROWS = 200;

    protected function database(): ConnectionInterface
    {
        return DB::connection(MaterialParser::CONNECTION);
    }

    protected function asOf(): CarbonImmutable
    {
        return CarbonImmutable::now();
    }

    /**
     * @return list<string>
     */
    protected function warehouseCodes(): array
    {
        return $this->database()->table('vw_warehouses')->orderBy('code')->pluck('code')->all();
    }

    /**
     * Aturan dan pesan validasi untuk input `warehouse` (opsional).
     *
     * @return array{0: array<string, list<mixed>>, 1: array<string, string>}
     */
    protected function warehouseValidation(): array
    {
        $codes = $this->warehouseCodes();

        return [
            ['warehouse' => ['nullable', 'string', Rule::in($codes)]],
            ['warehouse.in' => "Gudang ':input' tidak ada. Pilihan: ".implode(', ', $codes).'.'],
        ];
    }

    /**
     * Mencari satu supplier atau divisi dari tulisan bebas ("yoto", "AA local", "ningbo jinyi").
     * Cocok persis pada kode atau nama dulu, lalu sebagian. Nol atau lebih dari satu hasil
     * ditolak dengan daftar pilihan, tidak ditebak.
     *
     * @param  'vw_suppliers'|'vw_divisions'  $view
     *
     * @throws ValidationException
     */
    protected function resolveCode(string $view, string $field, string $label, string $input): string
    {
        $candidates = $this->database()->table($view)->orderBy('code')->get(['code', 'name']);
        $needle = $this->compact($input);

        $matches = $candidates->filter(fn (object $row): bool => $needle !== ''
            && ($this->compact($row->code) === $needle || $this->compact($row->name) === $needle));

        if ($matches->isEmpty()) {
            $matches = $candidates->filter(fn (object $row): bool => $needle !== ''
                && (str_contains($this->compact($row->code), $needle) || str_contains($this->compact($row->name), $needle)));
        }

        if ($matches->count() === 1) {
            return $matches->first()->code;
        }

        $choices = $candidates->pluck('code')->implode(', ');

        throw ValidationException::withMessages([$field => $matches->isEmpty()
            ? "{$label} '{$input}' tidak ada. Pilihan: {$choices}."
            : "{$label} '{$input}' cocok dengan beberapa: {$matches->pluck('code')->implode(', ')}. Sebutkan lebih lengkap.",
        ]);
    }

    /**
     * Satu bahan dari tulisan bebas. Bila tidak ketemu atau ambigu, yang dikembalikan adalah
     * jawaban siap kirim (galat atau daftar pilihan), bukan bahan.
     */
    protected function resolveMaterial(string $text): object
    {
        $matches = MaterialParser::match($text);

        if ($matches->isEmpty()) {
            return Response::error("Bahan \"{$text}\" tidak ditemukan. Coba tulis tebal x diameter, misalnya 0,50 x 460.");
        }

        if ($matches->count() > 1) {
            return Response::structured([
                'as_of' => $this->asOf()->toDateString(),
                'message' => 'Ada beberapa bahan yang cocok. Sebutkan alloy atau temper-nya.',
                'total_options' => $matches->count(),
                'options' => $matches->take(self::MAX_ROWS)->map(fn (object $material): array => [
                    'name' => $material->display_name,
                    'code' => $material->code,
                ])->values()->all(),
            ]);
        }

        return $matches->first();
    }

    /**
     * Hasil resolveMaterial() yang berupa jawaban (bukan bahan) langsung dikirim ke Claude.
     */
    protected function isAnswer(object $resolved): bool
    {
        return $resolved instanceof Response || $resolved instanceof ResponseFactory;
    }

    /**
     * Batasi baris keluaran dan beri tahu jumlah totalnya.
     *
     * @param  Collection<int, mixed>  $rows
     * @return array{rows: list<mixed>, total_rows: int, truncated: bool}
     */
    protected function page(Collection $rows): array
    {
        return [
            'rows' => $rows->take(self::MAX_ROWS)->values()->all(),
            'total_rows' => $rows->count(),
            'truncated' => $rows->count() > self::MAX_ROWS,
        ];
    }

    protected function kg(mixed $value): float
    {
        return round((float) $value, 3);
    }

    protected function months(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 1);
    }

    private function compact(string $text): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($text));
    }
}
