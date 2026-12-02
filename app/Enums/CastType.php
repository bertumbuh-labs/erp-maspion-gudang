<?php

namespace App\Enums;

enum CastType: string
{
    case CC = 'CC';
    case DC = 'DC';

    public function label(): string
    {
        return match ($this) {
            self::CC => 'CC (continuous cast)',
            self::DC => 'DC (direct chill)',
        };
    }
}
