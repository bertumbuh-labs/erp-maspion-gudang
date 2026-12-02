<?php

namespace App\Enums;

/**
 * Jenis dokumen transaksi dan awalan nomornya (docs 04 bagian 2, "Penomoran dokumen").
 */
enum DocumentType: string
{
    case PurchaseOrder = 'PO';
    case Shipment = 'SHP';
    case Receipt = 'GR';
    case Issue = 'IS';
    case Transfer = 'TRF';
    case Adjustment = 'ADJ';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseOrder => 'Order (PO)',
            self::Shipment => 'Kiriman',
            self::Receipt => 'Penerimaan',
            self::Issue => 'Pemakaian',
            self::Transfer => 'Transfer',
            self::Adjustment => 'Opname & koreksi',
        };
    }

    /** PO dan kiriman tidak terikat gudang, tidak mengubah stok, dan tidak dikunci periode. */
    public function isStockDocument(): bool
    {
        return ! in_array($this, [self::PurchaseOrder, self::Shipment], true);
    }

    public function hasWarehouseInNumber(): bool
    {
        return $this->isStockDocument();
    }
}
