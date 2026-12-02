<?php

namespace App\Enums;

/**
 * Jenis gerakan di buku stok. Jenis asli dipertahankan juga pada jurnal pembalik.
 */
enum MovementType: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Penerimaan',
            self::Issue => 'Pemakaian',
            self::TransferOut => 'Transfer keluar',
            self::TransferIn => 'Transfer masuk',
            self::Adjustment => 'Penyesuaian',
        };
    }
}
