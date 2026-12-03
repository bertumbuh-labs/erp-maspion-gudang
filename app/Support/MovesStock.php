<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Dokumen yang mengubah stok dan menulis ke buku stok saat finalisasi.
 */
interface MovesStock
{
    /**
     * Gerakan stok dari isi dokumen saat ini, dengan jumlah bertanda.
     *
     * @return Collection<int, StockMovement>
     */
    public function stockMovements(): Collection;

    /**
     * Gudang yang periodenya harus terbuka agar dokumen ini boleh diubah.
     *
     * @return list<int>
     */
    public function warehouseIds(): array;

    /** Periksa aturan bisnis khusus jenis dokumen sebelum difinalkan. Lempar StockException bila gagal. */
    public function assertPostable(): void;
}
