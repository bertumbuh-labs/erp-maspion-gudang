<?php

namespace App\Enums;

/**
 * Status stok: hanya `good` yang siap pakai (docs 04 bagian 5).
 */
enum StockStatus: string
{
    case Good = 'good';
    case Reject = 'reject';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::Reject => 'Reject',
        };
    }
}
