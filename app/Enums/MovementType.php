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
    case ConversionOut = 'conversion_out';
    case ConversionIn = 'conversion_in';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Penerimaan',
            self::Issue => 'Pemakaian',
            self::TransferOut => 'Transfer keluar',
            self::TransferIn => 'Transfer masuk',
            self::Adjustment => 'Penyesuaian',
            self::ConversionOut => 'Konversi keluar',
            self::ConversionIn => 'Konversi masuk',
            self::Return => 'Retur produksi',
        };
    }
}
