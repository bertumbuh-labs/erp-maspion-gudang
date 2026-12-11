<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mencari bahan dari tulisan bebas (docs 06 bagian 6, aturan 1): kode ERP, kode gudang lama,
 * atau ukuran seperti "0,5 x 460", "0.50 X 460 soft", "3003 H14 0,8x520".
 *
 * Kode tanpa akhiran jenis cor ("1100-H0-0.75x400") menemukan versi CC dan DC-nya sekaligus,
 * karena keduanya bahan terpisah dan pengguna yang harus memilih.
 *
 * Hasil bisa nol, satu, atau banyak bahan. Pemanggil yang menentukan: kosong berarti tidak
 * ditemukan, lebih dari satu berarti minta pengguna memilih (jangan menebak). Hanya membaca
 * view `vw_materials` lewat koneksi read-only.
 */
final class MaterialParser
{
    public const CONNECTION = 'pgsql_readonly';

    private const NUMBER = '\d+(?:[.,]\d+)?';

    /** @var array<string, string> */
    private const ALLOYS = ['1100' => '1100', '3003' => '3003', '3S' => '3003', '5052' => '5052', '5S' => '5052'];

    /** @var array<string, string> */
    private const TEMPERS = ['H0' => 'H0', 'SOFT' => 'H0', 'H12' => 'H12', 'H14' => 'H14'];

    /**
     * @return Collection<int, object{id: int, code: string, display_name: string, form: string, alloy: string, temper: string}>
     */
    public static function match(string $text): Collection
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) > 60) {
            return collect();
        }

        $byCode = self::byCode($text);

        if ($byCode->isNotEmpty()) {
            return $byCode;
        }

        return self::bySize($text);
    }

    /**
     * Angka dari tulisan Indonesia atau internasional: "0,50" dan "0.50" sama-sama 0.5.
     */
    public static function number(string $text): float
    {
        return (float) str_replace(',', '.', $text);
    }

    /**
     * Nama alloy baku dari tulisan bebas ("3S" menjadi "3003"), atau null bila tidak dikenal.
     */
    public static function alloy(string $text): ?string
    {
        return self::ALLOYS[mb_strtoupper(trim($text))] ?? null;
    }

    /**
     * Temper baku dari tulisan bebas ("soft" menjadi "H0"), atau null bila tidak dikenal.
     */
    public static function temper(string $text): ?string
    {
        $text = preg_replace(['#1/4\s*HARD#', '#1/2\s*HARD#'], ['H12', 'H14'], mb_strtoupper(trim($text)));

        return self::TEMPERS[$text] ?? null;
    }

    /**
     * @return Collection<int, object>
     */
    private static function byCode(string $text): Collection
    {
        $compact = preg_replace('/\s+/', '', mb_strtoupper($text));

        return self::materials()
            ->where(function (Builder $query) use ($compact): void {
                $query->whereRaw('upper(code) IN (?, ?, ?)', [$compact, "{$compact}-CC", "{$compact}-DC"])
                    ->orWhereRaw("? = ANY(string_to_array(regexp_replace(upper(legacy_codes), '\\s+', '', 'g'), ','))", [$compact]);
            })
            ->orderBy('code')
            ->get();
    }

    /**
     * @return Collection<int, object>
     */
    private static function bySize(string $text): Collection
    {
        $number = self::NUMBER;
        $pattern = "/({$number})\\s*[x×*]\\s*({$number})(?:\\s*[x×*]\\s*({$number}))?/iu";

        if (! preg_match($pattern, $text, $size)) {
            return collect();
        }

        $qualifiers = self::qualifiers(str_replace($size[0], ' ', $text));
        $thickness = self::number($size[1]);
        $first = self::number($size[2]);
        $second = isset($size[3]) ? self::number($size[3]) : null;

        $query = fn (): Builder => self::materials()
            ->where('thickness_mm', $thickness)
            ->when($qualifiers['alloy'], fn (Builder $query, string $alloy) => $query->where('alloy', $alloy))
            ->when($qualifiers['temper'], fn (Builder $query, string $temper) => $query->where('temper', $temper))
            ->orderBy('code');

        if ($second !== null) {
            return $query()
                ->whereIn('form', $qualifiers['form'] === 'oval' ? ['oval'] : ['rectangle', 'oval'])
                ->where('width_mm', $first)
                ->where('length_mm', $second)
                ->get();
        }

        $circles = fn () => $query()->where('form', 'circle')->where('diameter_mm', $first)->get();
        $coils = fn () => $query()->where('form', 'coil')->where('width_mm', $first)->get();

        return match ($qualifiers['form']) {
            'coil' => $coils(),
            'circle' => $circles(),
            default => $circles()->whenEmpty($coils),
        };
    }

    /**
     * Sisa tulisan setelah ukuran dibuang: alloy, temper, dan kata bentuk. Kata lain diabaikan.
     *
     * @return array{alloy: ?string, temper: ?string, form: ?string}
     */
    private static function qualifiers(string $rest): array
    {
        $rest = mb_strtoupper($rest);
        $rest = preg_replace('#1/4\s*HARD#', 'H12', $rest);
        $rest = preg_replace('#1/2\s*HARD#', 'H14', $rest);

        $qualifiers = ['alloy' => null, 'temper' => null, 'form' => null];

        foreach (preg_split('/[^A-Z0-9]+/', $rest, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $qualifiers['alloy'] ??= self::ALLOYS[$token] ?? null;
            $qualifiers['temper'] ??= self::TEMPERS[$token] ?? null;

            if (in_array($token, ['CIRCLE', 'LINGKARAN'], true)) {
                $qualifiers['form'] = 'circle';
            } elseif (in_array($token, ['COIL', 'OVAL'], true)) {
                $qualifiers['form'] = strtolower($token);
            }
        }

        return $qualifiers;
    }

    private static function materials(): Builder
    {
        return DB::connection(self::CONNECTION)
            ->table('vw_materials')
            ->where('is_active', true)
            ->select(['id', 'code', 'display_name', 'form', 'alloy', 'temper']);
    }
}
