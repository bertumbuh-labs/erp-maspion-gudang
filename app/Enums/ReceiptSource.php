<?php

namespace App\Enums;

enum ReceiptSource: string
{
    case ImportShipment = 'import_shipment';
    case LocalSupplier = 'local_supplier';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ImportShipment => 'Kiriman impor',
            self::LocalSupplier => 'Supplier lokal',
            self::Other => 'Lainnya',
        };
    }

    public function needsSupplier(): bool
    {
        return in_array($this, [self::ImportShipment, self::LocalSupplier], true);
    }
}
