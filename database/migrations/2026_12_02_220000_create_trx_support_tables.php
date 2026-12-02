<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pendukung transaksi (docs 04 bagian 10 dan 11): pengaturan, penghitung nomor,
 * audit, notifikasi, kunci periode, riwayat pemakaian, dan log impor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 200);
            $table->string('description', 200)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        DB::table('app_settings')->insert([
            ['key' => 'receipt_variance_pct', 'value' => '1', 'description' => 'Toleransi selisih timbang terhadap packing list (%)', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'default_lead_time_days', 'value' => '90', 'description' => 'Lead time bila supplier utama kosong (hari)', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'watch_factor', 'value' => '1.25', 'description' => 'Pengali titik order ulang untuk status waspada', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('trx_document_counters', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 5);
            $table->foreignId('warehouse_id')->nullable()->constrained('md_warehouses');
            $table->char('period', 4);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX trx_document_counters_unique ON trx_document_counters (doc_type, warehouse_id, period) NULLS NOT DISTINCT');

        Schema::create('trx_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('table_name', 60);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['table_name', 'record_id']);
        });

        Schema::create('trx_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->nullable();
            $table->string('type', 40);
            $table->text('message');
            $table->jsonb('data')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('trx_period_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->char('period', 7);
            $table->timestampTz('closed_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reopen_reason', 160)->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX trx_period_closings_open_unique ON trx_period_closings (warehouse_id, period) WHERE reopened_at IS NULL');

        Schema::create('trx_usage_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->foreignId('material_id')->constrained('md_materials');
            $table->char('period', 7);
            $table->decimal('used_kg', 14, 3);
            $table->timestampsTz();
            $table->unique(['warehouse_id', 'material_id', 'period']);
        });

        Schema::create('trx_import_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 40);
            $table->string('file_name', 200);
            $table->unsignedInteger('rows_new')->default(0);
            $table->unsignedInteger('rows_existing')->default(0);
            $table->unsignedInteger('rows_problem')->default(0);
            $table->jsonb('problems')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION trx_forbid_change() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% bersifat hanya-tambah: % tidak diizinkan', TG_TABLE_NAME, TG_OP;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::unprepared('CREATE TRIGGER trx_audit_logs_immutable BEFORE UPDATE OR DELETE ON trx_audit_logs FOR EACH ROW EXECUTE FUNCTION trx_forbid_change()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trx_audit_logs_immutable ON trx_audit_logs');

        foreach (['trx_import_logs', 'trx_usage_history', 'trx_period_closings', 'trx_notifications', 'trx_audit_logs', 'trx_document_counters', 'app_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS trx_forbid_change()');
    }
};
