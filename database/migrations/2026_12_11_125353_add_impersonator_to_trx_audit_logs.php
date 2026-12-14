<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menandai catatan audit yang dibuat saat administrator masuk sebagai user lain.
     * user_id tetap user yang dipakai, impersonator_id adalah administrator yang sebenarnya.
     */
    public function up(): void
    {
        Schema::table('trx_audit_logs', function (Blueprint $table) {
            $table->foreignId('impersonator_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trx_audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('impersonator_id');
        });
    }
};
