<?php

namespace App\Enums;

use App\Support\Fmt;

/**
 * Satuan berat yang ditampilkan dan diinput di layar. Database selalu menyimpan kg;
 * enum ini hanya menerjemahkan antara kg dan satuan pilihan user.
 */
enum WeightUnit: string
{
    case Kg = 'kg';
    case Ton = 'ton';

    private const KG_PER_TON = 1000;

    /** Satuan pilihan user yang sedang login, kg bila belum memilih. */
    public static function current(): self
    {
        $unit = auth()->user()?->weight_unit;

        return $unit instanceof self ? $unit : self::Kg;
    }

    public function label(): string
    {
        return $this->value;
    }

    /** Singkatan di samping angka. Contoh: kg, t */
    public function symbol(): string
    {
        return match ($this) {
            self::Kg => 'kg',
            self::Ton => 't',
        };
    }

    public function isTon(): bool
    {
        return $this === self::Ton;
    }

    public function fromKg(float $kg): float
    {
        return $this->isTon() ? $kg / self::KG_PER_TON : $kg;
    }

    /** Ubah angka di satuan ini menjadi kg, dibulatkan ke 3 desimal seperti kolom database. */
    public function toKg(float $value): float
    {
        return $this->isTon() ? round($value * self::KG_PER_TON, 3) : $value;
    }

    /**
     * Angka dengan pemisah Indonesia. Ton mendapat 3 desimal lebih banyak supaya ketelitian kg
     * tidak hilang (1.245 kg menjadi 1,245 t).
     */
    public function format(float $kg, int $kgPrecision = 0): string
    {
        return Fmt::number($this->fromKg($kg), $kgPrecision + ($this->isTon() ? 3 : 0));
    }

    public function formatWithSymbol(float $kg, int $kgPrecision = 0): string
    {
        return $this->format($kg, $kgPrecision).' '.$this->symbol();
    }

    /** Ganti "(kg)" pada label kolom atau isian menjadi satuan ini. */
    public function relabel(string $label): string
    {
        return $this->isTon() ? str_replace('(kg)', '(ton)', $label) : $label;
    }

    /**
     * Nilai di database (kg) menjadi isi kolom input di satuan ini, berupa angka polos tanpa
     * pemisah ribuan. Teks kosong atau bukan angka dikembalikan apa adanya.
     */
    public function inputFromKg(string $kg): string
    {
        if (! is_numeric($kg)) {
            return $kg;
        }

        return $this->isTon() ? self::plain((float) $kg / self::KG_PER_TON, 6) : self::plain((float) $kg, 3);
    }

    /** Isi kolom input di satuan ini menjadi nilai yang disimpan (kg). */
    public function inputToKg(string $input): string
    {
        $input = trim($input);

        if (! is_numeric($input)) {
            return $input;
        }

        return $this->isTon() ? self::plain($this->toKg((float) $input), 3) : $input;
    }

    /** Pindahkan isi kolom input dari satuan lama ke satuan baru tanpa mengubah beratnya. */
    public function convertInputTo(self $target, string $input): string
    {
        if ($this === $target || ! is_numeric(trim($input))) {
            return $input;
        }

        $kg = $this->isTon() ? (float) $input * self::KG_PER_TON : (float) $input;

        return $target->inputFromKg(self::plain($kg, 6));
    }

    private static function plain(float $value, int $precision): string
    {
        $text = number_format(round($value, $precision), $precision, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
