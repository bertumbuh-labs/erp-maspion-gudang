<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase membungkus tiap tes dalam satu transaksi di koneksi bawaan. Koneksi
     * `pgsql_readonly` berbagi PDO yang sama supaya kode MCP melihat data tes yang belum di-commit.
     * Hak role `erp_readonly` yang sebenarnya diuji terpisah di tests/Feature/Mcp/ReadonlyDatabaseTest.php.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $readonly = DB::connection('pgsql_readonly');
        $readonly->setPdo(fn () => DB::connection()->getPdo());
        $readonly->setReadPdo(fn () => DB::connection()->getPdo());
    }
}
