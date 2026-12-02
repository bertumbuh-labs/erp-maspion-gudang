<?php

namespace App\Support;

use RuntimeException;

/**
 * Pelanggaran aturan transaksi stok. Pesannya berbahasa Indonesia dan aman ditampilkan ke user.
 */
class StockException extends RuntimeException {}
