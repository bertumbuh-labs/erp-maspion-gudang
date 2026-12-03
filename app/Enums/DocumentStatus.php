<?php

namespace App\Enums;

/**
 * Status dokumen transaksi (docs 04 bagian 2): draft, final (kode `posted`), batal (kode `void`).
 */
enum DocumentStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Posted => 'Final',
            self::Void => 'Batal',
        };
    }

    public function level(): string
    {
        return match ($this) {
            self::Draft => 'watch',
            self::Posted => 'ok',
            self::Void => 'neutral',
        };
    }
}
