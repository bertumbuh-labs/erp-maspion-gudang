<?php

namespace App\Services\Orders;

use Carbon\CarbonInterface;

/**
 * Pemformat bersama untuk dokumen keluar (PDF dan Excel): angka, tanggal, nama negara, dan bentuk bahan
 * menurut bahasa dokumen ('id' atau 'en').
 */
trait FormatsExportDocuments
{
    public function number(float $value, string $language, int $decimals): string
    {
        return $language === 'id'
            ? number_format($value, $decimals, ',', '.')
            : number_format($value, $decimals, '.', ',');
    }

    private function description(string $displayName, string $language): string
    {
        return $language === 'en' ? preg_replace('/(\d),(\d)/', '$1.$2', $displayName) : $displayName;
    }

    private function formLabel(string $form, string $language): string
    {
        $labels = [
            'circle' => ['Aluminium Circle', 'Circle Aluminium'],
            'coil' => ['Aluminium Coil', 'Coil Aluminium'],
            'sheet' => ['Aluminium Sheet', 'Sheet Aluminium'],
            'rectangle' => ['Aluminium Sheet', 'Sheet Aluminium'],
            'oval' => ['Aluminium Oval', 'Oval Aluminium'],
            'other' => ['Aluminium', 'Aluminium'],
        ];

        return $labels[$form][$language === 'en' ? 0 : 1] ?? 'Aluminium';
    }

    private function countryName(string $code, string $language): string
    {
        $names = [
            'CN' => ['China', 'Tiongkok'],
            'ID' => ['Indonesia', 'Indonesia'],
            'IN' => ['India', 'India'],
            'JP' => ['Japan', 'Jepang'],
            'KR' => ['Korea', 'Korea'],
            'TH' => ['Thailand', 'Thailand'],
            'VN' => ['Vietnam', 'Vietnam'],
            'MY' => ['Malaysia', 'Malaysia'],
            'SG' => ['Singapore', 'Singapura'],
        ];

        return $names[$code][$language === 'en' ? 0 : 1] ?? $code;
    }

    private function date(CarbonInterface $date, string $language): string
    {
        return $language === 'id'
            ? $date->copy()->locale('id')->translatedFormat('d F Y')
            : $date->copy()->locale('en')->translatedFormat('d F Y');
    }
}
