<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Melengkapi md_warehouses dengan kolom standar master (docs 03 bagian 3).
 * Kode unik hanya di antara baris yang belum dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('md_warehouses', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->string('location', 120)->nullable()->after('name');
            $table->text('notes')->nullable()->after('is_active');
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->softDeletesTz();
        });

        DB::statement('CREATE UNIQUE INDEX md_warehouses_code_unique ON md_warehouses (code) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS md_warehouses_code_unique');

        Schema::table('md_warehouses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropSoftDeletesTz();
            $table->dropColumn(['location', 'notes']);
            $table->unique('code');
        });
    }
};
