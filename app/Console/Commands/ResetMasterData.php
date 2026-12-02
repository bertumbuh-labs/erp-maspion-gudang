<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('master:reset {--force : Lewati pertanyaan konfirmasi}')]
#[Description('Kosongkan master data (bahan, produk, BOM, supplier, dan sebagainya). User, role, dan gudang tidak disentuh.')]
class ResetMasterData extends Command
{
    /**
     * Tabel yang dikosongkan. Gudang, user, dan role sengaja tidak ada di sini.
     *
     * @var list<string>
     */
    public const TABLES = [
        'md_product_components', 'md_material_stock_params', 'md_products', 'md_materials',
        'md_machines', 'md_product_categories', 'md_divisions', 'md_suppliers',
        'md_alloys', 'md_tempers',
    ];

    /** Tabel trx_ yang bukan dokumen transaksi, boleh berisi saat master direset. */
    private const NON_DOCUMENT_TABLES = ['trx_login_logs', 'trx_audit_logs', 'trx_import_logs', 'trx_notifications', 'trx_document_counters'];

    public function handle(): int
    {
        if ($blocking = $this->tablesWithTransactions()) {
            $this->error('Master tidak bisa direset karena sudah ada transaksi di: '.implode(', ', $blocking).'.');
            $this->line('Hapus atau arsipkan transaksi lebih dulu.');

            return self::FAILURE;
        }

        $this->table(['Tabel', 'Baris'], collect(self::TABLES)->map(
            fn (string $table) => [$table, DB::table($table)->count()],
        )->all());

        if (! $this->option('force') && ! $this->confirm('Kosongkan semua tabel di atas? Tindakan ini tidak bisa dibatalkan.')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        DB::statement('TRUNCATE '.implode(', ', self::TABLES).' RESTART IDENTITY CASCADE');

        $this->info('Master data dikosongkan. User, role, dan gudang tetap ada.');

        return self::SUCCESS;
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
