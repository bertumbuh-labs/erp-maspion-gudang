<?php

namespace App\Enums;

/**
 * Kelas pemakaian bahan per gudang (docs 03 bagian 4.6).
 */
enum MovementClass: string
{
    case Fast = 'fast';
    case Normal = 'normal';
    case Slow = 'slow';
    case Dead = 'dead';

    public function label(): string
    {
        return match ($this) {
            self::Fast => 'Fast moving',
            self::Normal => 'Normal',
            self::Slow => 'Slow moving',
            self::Dead => 'Tidak bergerak',
        };
    }
}
