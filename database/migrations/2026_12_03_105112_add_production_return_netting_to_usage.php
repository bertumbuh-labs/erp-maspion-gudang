<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ISSUE_ONLY = "l.movement_type::text = 'issue'::text";

    private const ISSUE_AND_RETURN = "l.movement_type::text = ANY (ARRAY['issue'::text, 'return'::text])";

    /**
     * Retur bahan yang sama dari produksi ke gudang. Barisnya bertanda `return_form = same`, ditulis ke
     * buku stok sebagai gerakan `return`, dan mengurangi pemakaian bulanan serta rata-rata pemakaian
     * (pemakaian bersih = pemakaian - retur). Bahan yang kembali dengan bentuk lain tetap penerimaan biasa.
     */
    public function up(): void
    {
        Schema::table('trx_receipt_lines', function (Blueprint $table) {
            $table->string('return_form', 10)->nullable()->after('quality_note');
        });

        DB::statement("ALTER TABLE trx_receipt_lines ADD CONSTRAINT trx_receipt_lines_return_form_check CHECK (return_form IS NULL OR return_form IN ('same','changed'))");

        $this->replaceLedgerTypeCheck(['receipt', 'issue', 'transfer_out', 'transfer_in', 'adjustment', 'conversion_out', 'conversion_in', 'return']);

        $this->replaceInView('vw_monthly_usage', self::ISSUE_ONLY, self::ISSUE_AND_RETURN);
        $this->replaceInView('vw_stock_runway', self::ISSUE_ONLY.' AND l.txn_date', self::ISSUE_AND_RETURN.' AND l.txn_date');
    }

    public function down(): void
    {
        if (DB::table('trx_stock_ledger')->where('movement_type', 'return')->exists()) {
            throw new RuntimeException('Buku stok sudah berisi gerakan retur, migrasi tidak bisa dibatalkan.');
        }

        $this->restoreIssueOnly('vw_stock_runway');
        $this->restoreIssueOnly('vw_monthly_usage');

        $this->replaceLedgerTypeCheck(['receipt', 'issue', 'transfer_out', 'transfer_in', 'adjustment', 'conversion_out', 'conversion_in']);

        DB::statement('ALTER TABLE trx_receipt_lines DROP CONSTRAINT trx_receipt_lines_return_form_check');

        Schema::table('trx_receipt_lines', function (Blueprint $table) {
            $table->dropColumn('return_form');
        });
    }

    /** @param  list<string>  $types */
    private function replaceLedgerTypeCheck(array $types): void
    {
        DB::statement('ALTER TABLE trx_stock_ledger DROP CONSTRAINT trx_stock_ledger_type_check');
        DB::statement("ALTER TABLE trx_stock_ledger ADD CONSTRAINT trx_stock_ledger_type_check CHECK (movement_type IN ('".implode("','", $types)."'))");
    }

    private function restoreIssueOnly(string $view): void
    {
        $definition = DB::selectOne('SELECT pg_get_viewdef(?::regclass, true) AS definition', [$view])->definition;
        $restored = preg_replace('/l\\.movement_type::text = ANY \\(ARRAY\\[[^\\]]*\\]\\)/', self::ISSUE_ONLY, $definition);

        DB::unprepared("CREATE OR REPLACE VIEW {$view} AS ".rtrim(trim($restored), ';'));
    }

    /**
     * Ubah satu potongan di definisi view yang sedang berlaku. Kolomnya tidak berubah, jadi view lain
     * yang bergantung padanya dan hak akses `erp_readonly` tetap utuh.
     */
    private function replaceInView(string $view, string $search, string $replace): void
    {
        $definition = DB::selectOne('SELECT pg_get_viewdef(?::regclass, true) AS definition', [$view])->definition;

        if (! str_contains($definition, $search)) {
            throw new RuntimeException("Definisi {$view} tidak berisi potongan yang diharapkan: {$search}");
        }

        $replaced = str_replace($search, $replace, $definition);

        DB::unprepared("CREATE OR REPLACE VIEW {$view} AS ".rtrim(trim($replaced), ';'));
    }
};
