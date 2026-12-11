<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trx_shipments', function (Blueprint $table) {
            $table->string('vessel_name', 60)->nullable()->after('container_no');
        });
    }

    public function down(): void
    {
        Schema::table('trx_shipments', function (Blueprint $table) {
            $table->dropColumn('vessel_name');
        });
    }
};
