<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci baris PO draft oleh super user atau administrator. Baris terkunci tidak bisa diubah atau dihapus
 * sebelum kuncinya dibuka lagi. Kunci hanya berlaku selama PO masih draft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trx_purchase_order_lines', function (Blueprint $table): void {
            $table->timestampTz('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trx_purchase_order_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('locked_by');
            $table->dropColumn('locked_at');
        });
    }
};
