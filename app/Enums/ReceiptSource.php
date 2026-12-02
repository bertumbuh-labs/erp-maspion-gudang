<?php

namespace App\Enums;

enum ReceiptSource: string
{
    case ImportShipment = 'import_shipment';
    case LocalSupplier = 'local_supplier';
    case ProductionReturn = 'production_return';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ImportShipment => 'Kiriman impor',
            self::LocalSupplier => 'Supplier lokal',
            self::ProductionReturn => 'Retur produksi',
            self::Other => 'Lainnya',
        };
    }

    public function needsSupplier(): bool
    {
        return in_array($this, [self::ImportShipment, self::LocalSupplier], true);
    }
}
