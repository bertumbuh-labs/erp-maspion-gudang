<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat room: saat ini satu room umum untuk semua user. Tabel room dibuat terpisah supaya nanti
 * bisa ditambah room per gudang, per divisi, dan pesan langsung tanpa mengubah tabel pesan.
 * Pesan dihapus otomatis setelah beberapa hari kecuali ada user yang menyimpannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('umum');
            $table->string('name', 80);
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['chat_room_id', 'id']);
            $table->index('created_at');
        });

        Schema::create('chat_saved_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chat_message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['user_id', 'chat_message_id']);
            $table->index('chat_message_id');
        });

        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);

            $table->unique(['user_id', 'chat_room_id']);
        });

        DB::table('chat_rooms')->insert(['kind' => 'umum', 'name' => 'Umum']);
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_saved_messages');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_rooms');
    }
};
