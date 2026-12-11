<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komponen BOM yang dipakai pada baris pemakaian (sarangan, tutup, body, dan sebagainya).
     * Opsional dan tanpa pembatas nilai: bahan pengganti di lapangan tetap boleh dicatat.
     */
    public function up(): void
    {
        Schema::table('trx_issue_lines', function (Blueprint $table) {
            $table->string('component', 10)->nullable()->after('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('trx_issue_lines', function (Blueprint $table) {
            $table->dropColumn('component');
        });
    }
};
