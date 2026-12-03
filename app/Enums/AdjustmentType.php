<?php

namespace App\Enums;

/**
 * Jenis penyesuaian stok (docs 04 bagian 8). Hanya super user yang boleh memfinalkan.
 */
enum AdjustmentType: string
{
    case Opening = 'opening';
    case StockCount = 'stock_count';
    case Correction = 'correction';
    case Scrap = 'scrap';
    case Reclass = 'reclass';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Saldo awal',
            self::StockCount => 'Opname',
            self::Correction => 'Koreksi',
            self::Scrap => 'Afalan / rusak',
            self::Reclass => 'Pindah status',
        };
    }

    /** Jenis yang jumlahnya dihitung dari hasil hitung fisik dikurangi stok sistem. */
    public function usesCount(): bool
    {
        return in_array($this, [self::Opening, self::StockCount], true);
    }

    public function needsReason(): bool
    {
        return in_array($this, [self::Correction, self::Scrap], true);
    }
}
