<?php

namespace App\Enums;

enum SupplierType: string
{
    case Import = 'import';
    case Local = 'local';

    public function label(): string
    {
        return match ($this) {
            self::Import => 'Impor',
            self::Local => 'Lokal',
        };
    }
}
