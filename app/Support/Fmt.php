<?php

namespace App\Support;

use App\Enums\WeightUnit;
use Carbon\CarbonInterface;
use Illuminate\Support\Number;

/**
 * Format angka, satuan, dan tanggal sesuai docs 02 bagian 5 (id-ID).
 * Pemisah ribuan dan desimal diserahkan ke Intl, bukan diformat manual.
 */
final class Fmt
{
    private const LOCALE = 'id';

    /** Berat di ringkasan: ton, 1 desimal. Contoh: 282,9 t */
    public static function tons(float $value, int $precision = 1): string
    {
        return self::signed($value, $precision).' t';
    }

    /** Berat di detail ukuran: kg, tanpa desimal. Contoh: 1.245 kg */
    public static function kg(float $value): string
    {
        return self::signed($value, 0).' kg';
    }

    /**
     * Berat sesuai pilihan satuan user (kg atau ton). Nilai masuk selalu dalam kg.
     * Contoh: 1.245 kg atau 1,245 t.
     */
    public static function weight(float $kg, int $kgPrecision = 0): string
    {
        return WeightUnit::current()->formatWithSymbol($kg, $kgPrecision);
    }

    /** Berat tanpa satuan untuk sel tabel, mengikuti pilihan satuan user. */
    public static function weightNumber(float $kg, int $kgPrecision = 0): string
    {
        return WeightUnit::current()->format($kg, $kgPrecision);
    }

    /**
     * Total atau saldo yang bukan angka satu baris: mengikuti kg atau ton. Bila user memilih lembar,
     * totalnya tetap kg dan satuannya ditulis di belakang angka karena judul kolomnya "(lembar)".
     */
    public static function weightTotal(float $kg, int $kgPrecision = 0): string
    {
        $unit = WeightUnit::current();

        return $unit->isPieces() ? self::signed($kg, $kgPrecision).' kg' : $unit->format($kg, $kgPrecision);
    }

    /** Judul kolom atau isian berat. "Stok good (kg)" menjadi "Stok good (ton)" bila user memilih ton. */
    public static function weightLabel(string $label): string
    {
        return WeightUnit::current()->relabel($label);
    }

    /**
     * Judul kolom berat yang berisi satu bahan per baris. "Stok good (kg)" menjadi "Stok good (lembar)"
     * bila user memilih lembar, dan "(ton)" bila memilih ton.
     */
    public static function weightRowLabel(string $label): string
    {
        return WeightUnit::current()->relabelForRows($label);
    }

    /**
     * Berat satu baris bahan, untuk sel tabel. Bila user memilih lembar dan bahannya punya berat per
     * lembar, hasilnya jumlah lembar (dibulatkan). Bahan tanpa rumus tetap kg, dengan satuan di belakang
     * angka supaya jelas. Total dan angka gabungan beberapa bahan tidak lewat sini, tetap kg atau ton.
     */
    public static function weightRowNumber(float $kg, ?float $perPieceKg, int $kgPrecision = 0): string
    {
        $unit = WeightUnit::current();

        if (! $unit->isPieces()) {
            return $unit->format($kg, $kgPrecision);
        }

        if ($perPieceKg === null || $perPieceKg <= 0) {
            return self::signed($kg, $kgPrecision).' kg';
        }

        return self::signed((float) (int) round($kg / $perPieceKg), 0);
    }

    /** Daya tahan: bulan, 1 desimal. Contoh: 4,5 bln */
    public static function months(?float $value): string
    {
        return $value === null ? '— bln' : self::signed($value, 1).' bln';
    }

    /** Angka saja tanpa satuan, untuk tampilan angka besar. Contoh: 4,5 */
    public static function number(float $value, int $precision = 1): string
    {
        return self::signed($value, $precision);
    }

    public static function percent(float $value): string
    {
        return self::signed($value, 0).'%';
    }

    /** Tanggal: 2 Des 2026 */
    public static function date(CarbonInterface $date): string
    {
        return $date->copy()->locale(self::LOCALE)->translatedFormat('j M Y');
    }

    /** Tanggal dan jam: 2 Des 2026, 14.05 */
    public static function dateTime(CarbonInterface $date): string
    {
        return $date->copy()->locale(self::LOCALE)->translatedFormat('j M Y, H.i');
    }

    /** Bulan dan tahun: Feb 2027 */
    public static function monthYear(CarbonInterface $date): string
    {
        return $date->copy()->locale(self::LOCALE)->translatedFormat('M Y');
    }

    /** Angka dengan tanda minus asli (−), bukan tanda hubung. */
    private static function signed(float $value, int $precision): string
    {
        $formatted = Number::format($value, precision: $precision, locale: self::LOCALE);

        return str_starts_with($formatted, '-') ? '−'.substr($formatted, 1) : $formatted;
    }
}
