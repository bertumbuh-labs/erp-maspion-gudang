<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('master:reset {--produk : Hanya produk, BOM, alias, dan kategori produk (aman walau transaksi sudah ada)} {--semua : Master dan SEMUA transaksi (PO, kiriman, stok, log) dikosongkan. User, role, gudang, dan riwayat login tetap} {--force : Lewati pertanyaan konfirmasi}')]
#[Description('Kosongkan master data (bahan, produk, BOM, supplier, dan sebagainya). User, role, dan gudang tidak disentuh.')]
class ResetMasterData extends Command
{
    /**
     * Tabel yang dikosongkan. Gudang, user, dan role sengaja tidak ada di sini.
     *
     * @var list<string>
     */
    public const TABLES = [
        'md_product_aliases', 'md_product_components', 'md_product_divisions', 'md_material_stock_params',
        'md_products', 'md_materials', 'md_machines', 'md_product_categories', 'md_division_warehouse', 'md_divisions',
        'md_suppliers', 'md_alloys', 'md_tempers', 'md_coatings',
    ];

    /**
     * Tabel produk saja, urutan hapus dari anak ke induk. Transaksi mencatat bahan, bukan produk
     * (docs 03), jadi bagian ini boleh direset walau transaksi sudah ada.
     *
     * @var list<string>
     */
    public const PRODUCT_TABLES = [
        'md_product_aliases', 'md_product_components', 'md_product_divisions', 'md_products', 'md_product_categories',
    ];

    /** Tabel trx_ yang tetap ada pada reset --semua karena milik user, bukan transaksi gudang. */
    private const KEPT_ON_FULL_RESET = ['trx_login_logs'];

    /** Tabel trx_ yang bukan dokumen transaksi, boleh berisi saat master direset. */
    private const NON_DOCUMENT_TABLES = ['trx_login_logs', 'trx_audit_logs', 'trx_import_logs', 'trx_notifications', 'trx_document_counters'];

    public function handle(): int
    {
        $productOnly = (bool) $this->option('produk');
        $everything = (bool) $this->option('semua');

        if ($productOnly && $everything) {
            $this->error('Pilih salah satu: --produk atau --semua.');

            return self::FAILURE;
        }

        $tables = match (true) {
            $productOnly => self::PRODUCT_TABLES,
            $everything => [...self::TABLES, ...$this->transactionTables()],
            default => self::TABLES,
        };

        if ($everything) {
            $this->warn('Reset menyeluruh: master DAN seluruh transaksi akan hilang (PO, kiriman, penerimaan, pemakaian, buku stok, log, penomoran dokumen).');
        } elseif ($productOnly) {
            if (DB::table('trx_issue_lines')->whereNotNull('product_id')->exists()) {
                $this->error('Produk tidak bisa direset karena ada pemakaian bahan yang mencatat produk (trx_issue_lines.product_id).');

                return self::FAILURE;
            }
        } elseif (! $everything && $blocking = $this->tablesWithTransactions()) {
            $this->error('Master tidak bisa direset karena sudah ada transaksi di: '.implode(', ', $blocking).'.');
            $this->line('Reset produk saja dengan opsi --produk, atau kosongkan semuanya dengan opsi --semua.');

            return self::FAILURE;
        }

        $this->table(['Tabel', 'Baris'], collect($tables)->map(
            fn (string $table) => [$table, DB::table($table)->count()],
        )->all());

        if (! $this->option('force') && ! $this->confirm('Kosongkan semua tabel di atas? Tindakan ini tidak bisa dibatalkan.')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        if ($productOnly) {
            $this->clearProductTables();
            $this->info('Produk, BOM, alias, dan kategori produk dikosongkan. Bahan, transaksi, user, role, dan gudang tetap ada.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($tables, $everything): void {
            // Log audit dilindungi trigger TRUNCATE; hanya reset menyeluruh yang sengaja membukanya.
            if ($everything) {
                DB::statement("SELECT set_config('app.allow_audit_truncate', 'on', true)");
            }

            DB::statement('TRUNCATE '.implode(', ', $tables).' RESTART IDENTITY CASCADE');

            DB::table('trx_audit_logs')->insert([
                'action' => 'reset',
                'table_name' => $everything ? 'master+transaksi' : 'master',
                'new_values' => json_encode(['tabel' => $tables]),
                'created_at' => now(),
            ]);
        });

        $this->info($everything
            ? 'Master dan seluruh transaksi dikosongkan. User, role, gudang, dan riwayat login tetap ada.'
            : 'Master data dikosongkan. User, role, dan gudang tetap ada.');

        return self::SUCCESS;
    }

    /**
     * Hapus per tabel, bukan TRUNCATE ... CASCADE, supaya tabel transaksi yang menunjuk produk tidak ikut terhapus.
     */
    private function clearProductTables(): void
    {
        DB::transaction(function (): void {
            foreach (self::PRODUCT_TABLES as $table) {
                DB::table($table)->delete();
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), 1, false)");
            }
        });
    }

    /**
     * Semua tabel trx_ yang ikut dikosongkan pada reset --semua.
     *
     * @return list<string>
     */
    private function transactionTables(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table) => str_starts_with($table, 'trx_') && ! in_array($table, self::KEPT_ON_FULL_RESET, true))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function tablesWithTransactions(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table) => str_starts_with($table, 'trx_') && ! in_array($table, self::NON_DOCUMENT_TABLES, true))
            ->filter(fn (string $table) => DB::table($table)->exists())
            ->values()
            ->all();
    }
}
