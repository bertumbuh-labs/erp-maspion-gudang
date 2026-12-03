<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Konversi bahan (plong, potong pinggir): satu bahan asal menjadi satu atau beberapa bahan hasil.
     * Selisih berat asal dan hasil adalah afalan dan disimpan di `scrap_kg`.
     */
    public function up(): void
    {
        Schema::create('trx_conversions', function (Blueprint $table) {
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
            $table->foreignId('source_material_id')->constrained('md_materials');
            $table->string('stock_status', 10)->default('good');
            $table->decimal('source_kg', 14, 3);
            $table->decimal('scrap_kg', 14, 3)->default(0);
            $table->string('negative_override_reason', 160)->nullable();
            $table->index(['status', 'doc_date']);
        });

        Schema::create('trx_conversion_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversion_id')->constrained('trx_conversions')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->decimal('result_kg', 14, 3);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE trx_conversions ADD CONSTRAINT trx_conversions_status_check CHECK (status IN ('draft','posted','void'))");
        DB::statement("ALTER TABLE trx_conversions ADD CONSTRAINT trx_conversions_stock_status_check CHECK (stock_status IN ('good','reject'))");

        DB::statement('ALTER TABLE trx_stock_ledger DROP CONSTRAINT trx_stock_ledger_type_check');
        DB::statement("ALTER TABLE trx_stock_ledger ADD CONSTRAINT trx_stock_ledger_type_check CHECK (movement_type IN ('receipt','issue','transfer_out','transfer_in','adjustment','conversion_out','conversion_in'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE trx_stock_ledger DROP CONSTRAINT trx_stock_ledger_type_check');
        DB::statement("ALTER TABLE trx_stock_ledger ADD CONSTRAINT trx_stock_ledger_type_check CHECK (movement_type IN ('receipt','issue','transfer_out','transfer_in','adjustment'))");

        Schema::dropIfExists('trx_conversion_lines');
        Schema::dropIfExists('trx_conversions');
    }
};
