<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asisten Bantuan ikut di chat room. Balasannya disimpan sebagai pesan tanpa pengirim
 * (`user_id` kosong) dengan nama asistennya, dan menunjuk pesan yang ditanyakan (`reply_to_id`).
 * `asks_assistant` menandai pesan user yang menyebut @bantuan atau @ai.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE chat_messages ALTER COLUMN user_id DROP NOT NULL');

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->string('assistant_name', 40)->nullable()->after('user_id');
            $table->boolean('asks_assistant')->default(false)->after('body');
            $table->foreignId('reply_to_id')->nullable()->after('asks_assistant')
                ->constrained('chat_messages')->nullOnDelete();

            $table->index('reply_to_id');
        });
    }

    public function down(): void
    {
        DB::table('chat_messages')->whereNull('user_id')->delete();

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_id');
            $table->dropColumn(['assistant_name', 'asks_assistant']);
        });

        DB::statement('ALTER TABLE chat_messages ALTER COLUMN user_id SET NOT NULL');
    }
};
