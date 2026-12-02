<?php

namespace App\Support;

use App\Enums\MaterialForm;

/**
 * Kode, nama tampilan, dan berat per lembar bahan baku (docs 03 bagian 4.5).
 * Satu-satunya tempat rumus ini ditulis, dipakai model, form, impor, dan tes.
 *
 * Jenis cor (CC/DC) bukan bagian kode maupun aturan unik: stok gudang tidak mencatatnya.
 */
final class MaterialSpec
{
    /**
     * Kode otomatis. Ketebalan dua desimal, ukuran tanpa desimal bila bulat.
     */
    public static function code(
        MaterialForm $form,
        string $alloy,
        string $temper,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
    ): string {
        $head = "{$alloy}-{$temper}-".number_format($thickness, 2, '.', '');

        return match ($form) {
            MaterialForm::Circle => $head.'x'.self::dimension($diameter),
            MaterialForm::Rectangle => $head.'x'.self::dimension($width).'x'.self::dimension($length),
            MaterialForm::Oval => $head.'x'.self::dimension($width).'x'.self::dimension($length).'-OVAL',
            MaterialForm::Coil => $head.'xW'.self::dimension($width).'-COIL',
            MaterialForm::Sheet => $head.'-SHEET',
            MaterialForm::Other => $head.'-OTHER',
        };
    }

    /**
     * Nama tampilan, misalnya "0,50 × 460 · 1100 H0".
     */
    public static function displayName(
        MaterialForm $form,
        string $alloy,
        string $temper,
        float $thickness,
        ?float $diameter = null,
        ?float $width = null,
        ?float $length = null,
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

        return "{$thick}{$size} · {$alloy} {$temper}";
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
