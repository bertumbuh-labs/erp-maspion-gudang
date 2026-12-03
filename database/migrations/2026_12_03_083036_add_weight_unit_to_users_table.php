<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pilihan satuan tampilan berat per user. Database tetap menyimpan kg, kolom ini hanya
     * menentukan satuan yang dilihat dan diinput user di layar.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('weight_unit', 3)->default('kg')->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('weight_unit');
        });
    }
};
