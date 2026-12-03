<?php

namespace App\Enums;

/**
 * Status kebakuan nama produk (docs 03 bagian 4.8).
 */
enum ProductNameStatus: string
{
    case Baku = 'baku';
    case Usulan = 'usulan';
    case PerluCek = 'perlu_cek';

    public function label(): string
    {
        return match ($this) {
            self::Baku => 'Baku',
            self::Usulan => 'Usulan',
            self::PerluCek => 'Perlu dicek',
        };
    }
}
