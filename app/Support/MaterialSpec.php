<?php

namespace App\Support;

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Models\Coating;

/**
 * Kode, nama tampilan, dan berat per lembar bahan baku (docs 03 bagian 4.5).
 * Satu-satunya tempat rumus ini ditulis, dipakai model, form, impor, dan tes.
 *
 * Jenis cor (CC/DC) bagian dari identitas bahan karena gudang memisahkan stoknya: bahan CC dan DC
 * dengan ukuran sama adalah dua bahan, dan jenis cor ditulis di belakang kode dan nama.
 * Bahan lama yang jenis cornya belum diketahui (null) tetap memakai kode dan nama tanpa akhiran.
 *
 * Coating (warna) juga bagian dari identitas, ditulis setelah jenis cor: "1100-H0-0.70x315-CC-VIOLET".
 * Coating Plain tidak menambah akhiran, jadi kode dan nama bahan lama tetap sama.
 */
final class MaterialSpec
{
    /**
     * Kode otomatis. Ketebalan dua desimal, ukuran tanpa desimal bila bulat.
     * Jenis cor ditambahkan di belakang, misalnya "1100-H0-0.75x400-CC", lalu coating bila bukan Plain,
     * misalnya "1100-H0-0.70x315-CC-VIOLET".
     */
    public static function code(
        MaterialForm $form,
        string $alloy,
        string $temper,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
        ?CastType $castType = null,
        ?Coating $coating = null,
    ): string {
        $head = "{$alloy}-{$temper}-".number_format($thickness, 2, '.', '');

        $code = match ($form) {
            MaterialForm::Circle => $head.'x'.self::dimension($diameter),
            MaterialForm::Rectangle => $head.'x'.self::dimension($width).'x'.self::dimension($length),
            MaterialForm::Oval => $head.'x'.self::dimension($width).'x'.self::dimension($length).'-OVAL',
            MaterialForm::Coil => $head.'xW'.self::dimension($width).'-COIL',
            MaterialForm::Sheet => $head.'-SHEET',
            MaterialForm::Other => $head.'-OTHER',
        };

        $code = $castType ? "{$code}-{$castType->value}" : $code;

        return $coating && ! $coating->is_plain ? "{$code}-{$coating->code}" : $code;
    }

    /**
     * Nama tampilan, misalnya "0,50 × 460 · 1100 H0 · CC", atau "0,70 × 315 · 1100 H0 · CC · Violet".
     */
    public static function displayName(
        MaterialForm $form,
        string $alloy,
        string $temper,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
        ?CastType $castType = null,
        ?Coating $coating = null,
    ): string {
        $thick = number_format($thickness, 2, ',', '');
        $size = match ($form) {
            MaterialForm::Circle => ' × '.self::dimension($diameter, ','),
            MaterialForm::Rectangle => ' × '.self::dimension($width, ',').' × '.self::dimension($length, ','),
            MaterialForm::Oval => ' × '.self::dimension($width, ',').' × '.self::dimension($length, ',').' oval',
            MaterialForm::Coil => ' × '.self::dimension($width, ',').' coil',
            MaterialForm::Sheet => ' sheet',
            MaterialForm::Other => ' lainnya',
        };

        $name = "{$thick}{$size} · {$alloy} {$temper}";

        $name = $castType ? "{$name} · {$castType->value}" : $name;

        return $coating && ! $coating->is_plain ? "{$name} · {$coating->name}" : $name;
    }

    /**
     * Ukuran saja untuk kolom SIZE di dokumen keluar, misalnya "0,40 x 315" (ketebalan x diameter).
     * Persegi dan oval ditulis ketebalan x lebar x panjang, coil ketebalan x lebar.
     */
    public static function size(
        MaterialForm $form,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
        string $decimal = ',',
    ): string {
        $thick = number_format($thickness, 2, $decimal, '');

        $parts = match ($form) {
            MaterialForm::Circle => [$diameter],
            MaterialForm::Rectangle, MaterialForm::Oval => [$width, $length],
            MaterialForm::Coil => [$width],
            default => [],
        };

        return implode(' x ', [$thick, ...array_map(fn (?float $value) => self::dimension($value, $decimal), $parts)]);
    }

    /**
     * Berat per lembar dalam kg, atau null bila bentuk ini tidak punya rumus.
     *
     * circle    : π/4 × D² × t × ρ / 1.000.000
     * rectangle : P × L × t × ρ / 1.000.000
     * oval      : π/4 × P × L × t × ρ / 1.000.000
     */
    public static function weightPerPiece(
        MaterialForm $form,
        float $density,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
    ): ?float {
        $weight = match ($form) {
            MaterialForm::Circle => $diameter === null
                ? null
                : M_PI / 4 * $diameter ** 2 * $thickness * $density / 1_000_000,
            MaterialForm::Rectangle => $width === null || $length === null
                ? null
                : $width * $length * $thickness * $density / 1_000_000,
            MaterialForm::Oval => $width === null || $length === null
                ? null
                : M_PI / 4 * $width * $length * $thickness * $density / 1_000_000,
            default => null,
        };

        return $weight === null ? null : round($weight, 4);
    }

    private static function dimension(?float $value, string $decimal = '.'): string
    {
        if ($value === null) {
            return '';
        }

        $text = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');

        return $decimal === '.' ? $text : str_replace('.', $decimal, $text);
    }
}
