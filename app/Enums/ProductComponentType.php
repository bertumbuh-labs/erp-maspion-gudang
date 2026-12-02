<?php

namespace App\Enums;

/**
 * Jenis komponen dalam BOM (docs 03 bagian 4.9).
 */
enum ProductComponentType: string
{
    case Body = 'body';
    case Lid = 'lid';
    case Strainer = 'strainer';
    case Base = 'base';
    case Handle = 'handle';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Body => 'Body',
            self::Lid => 'Tutup',
            self::Strainer => 'Sarangan',
            self::Base => 'Pantat',
            self::Handle => 'Pegangan',
            self::Other => 'Lainnya',
        };
    }
}
