<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci edit: satu record (dokumen atau master) hanya diedit satu orang pada satu waktu.
 * Baris kunci hanya menyimpan siapa yang memegang dan kapan terakhir aktif, tanpa data bisnis,
 * jadi aman dikosongkan kapan saja (semua orang cukup membuka halamannya lagi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trx_edit_locks', function (Blueprint $table) {
            $table->id();
            $table->string('lockable_type', 60);
            $table->unsignedBigInteger('lockable_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 64);
            $table->timestampTz('acquired_at');
            $table->timestampTz('heartbeat_at');

            $table->unique(['lockable_type', 'lockable_id']);
            $table->index('token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trx_edit_locks');
    }
};
