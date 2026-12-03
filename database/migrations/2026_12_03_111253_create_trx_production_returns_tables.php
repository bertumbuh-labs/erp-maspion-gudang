<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const VIEWS = ['vw_production_returns'];

    /**
     * Retur produksi menjadi dokumen sendiri (RET-*), tidak lagi sumber di Penerimaan. Tiap baris mencatat
     * bahan yang dikeluarkan dan bahan yang kembali. Kolom `return_form` dari versi sebelumnya dihapus.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE trx_receipt_lines DROP CONSTRAINT IF EXISTS trx_receipt_lines_return_form_check');
        Schema::table('trx_receipt_lines', function (Blueprint $table) {
            $table->dropColumn('return_form');
        });

        DB::statement('ALTER TABLE trx_receipts DROP CONSTRAINT trx_receipts_source_check');
        DB::statement("ALTER TABLE trx_receipts ADD CONSTRAINT trx_receipts_source_check CHECK (source IN ('import_shipment','local_supplier','other'))");

        Schema::create('trx_production_returns', function (Blueprint $table) {
            $table->id();
            $table->string('doc_no', 30)->unique();
            $table->date('doc_date');
            $table->string('status', 10)->default('draft');
            $table->timestampTz('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 160)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->foreignId('division_id')->nullable()->constrained('md_divisions');
            $table->string('negative_override_reason', 160)->nullable();
            $table->index(['status', 'doc_date']);
        });

        Schema::create('trx_production_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_return_id')->constrained('trx_production_returns')->cascadeOnDelete();
            $table->foreignId('issued_material_id')->constrained('md_materials');
            $table->foreignId('material_id')->constrained('md_materials');
            $table->decimal('returned_kg', 14, 3);
            $table->string('quality', 10)->default('good');
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE trx_production_returns ADD CONSTRAINT trx_production_returns_status_check CHECK (status IN ('draft','posted','void'))");
        DB::statement("ALTER TABLE trx_production_return_lines ADD CONSTRAINT trx_production_return_lines_quality_check CHECK (quality IN ('good','reject'))");

        DB::unprepared(<<<'SQL'
            CREATE VIEW vw_production_returns AS
            SELECT r.id AS production_return_id, r.doc_no, r.doc_date, r.posted_at,
                   r.warehouse_id, w.code AS warehouse_code,
                   r.division_id, d.code AS division_code,
                   rl.id AS return_line_id,
                   rl.issued_material_id, im.code AS issued_material_code, im.display_name AS issued_material_name,
                   rl.material_id AS returned_material_id, rm.code AS returned_material_code, rm.display_name AS returned_material_name,
                   rl.quality, rl.returned_kg,
                   (rl.issued_material_id = rl.material_id AND rl.quality = 'good') AS offsets_usage,
                   (rl.issued_material_id <> rl.material_id) AS changed_form
            FROM trx_production_return_lines rl
            JOIN trx_production_returns r ON r.id = rl.production_return_id AND r.status = 'posted'
            JOIN md_warehouses w ON w.id = r.warehouse_id
            LEFT JOIN md_divisions d ON d.id = r.division_id
            JOIN md_materials im ON im.id = rl.issued_material_id
            JOIN md_materials rm ON rm.id = rl.material_id
        SQL);

        DB::unprepared("COMMENT ON COLUMN vw_production_returns.returned_kg IS 'Berat yang kembali ke gudang (kg)'");
        DB::unprepared("COMMENT ON COLUMN vw_production_returns.offsets_usage IS 'true bila bahan kembali sama dengan yang dikeluarkan dan berkualitas baik: mengurangi pemakaian'");
        DB::unprepared("COMMENT ON COLUMN vw_production_returns.changed_form IS 'true bila bahan yang kembali berbeda dari yang dikeluarkan (bentuk berubah)'");

        if (DB::selectOne("SELECT 1 AS found FROM pg_roles WHERE rolname = 'erp_readonly'") !== null) {
            DB::unprepared('GRANT SELECT ON '.implode(', ', self::VIEWS).' TO erp_readonly');
        }
    }

    public function down(): void
    {
        foreach (self::VIEWS as $view) {
            DB::unprepared("DROP VIEW IF EXISTS {$view}");
        }

        Schema::dropIfExists('trx_production_return_lines');
        Schema::dropIfExists('trx_production_returns');

        DB::statement('ALTER TABLE trx_receipts DROP CONSTRAINT trx_receipts_source_check');
        DB::statement("ALTER TABLE trx_receipts ADD CONSTRAINT trx_receipts_source_check CHECK (source IN ('import_shipment','local_supplier','production_return','other'))");

        Schema::table('trx_receipt_lines', function (Blueprint $table) {
            $table->string('return_form', 10)->nullable();
        });
    }
};
