<?php

namespace App\Support;

use App\Enums\MovementType;
use App\Enums\StockStatus;

/**
 * Satu gerakan stok yang akan ditulis ke buku stok. Jumlah bertanda: + masuk, − keluar.
 */
final readonly class StockMovement
{
    public function __construct(
        public int $warehouseId,
        public int $materialId,
        public StockStatus $status,
        public float $qtyKg,
        public MovementType $type,
        public string $refTable,
        public ?int $refLineId,
        public ?int $divisionId = null,
    ) {}

    public function key(): string
    {
        return $this->warehouseId.':'.$this->materialId.':'.$this->status->value;
    }
}
