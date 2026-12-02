<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 120)->change();
            $table->string('email', 160)->nullable()->change();
            $table->string('username', 40)->unique()->after('name');
            $table->foreignId('warehouse_id')->nullable()->after('password')
                ->constrained('md_warehouses')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('warehouse_id');
            $table->boolean('must_change_password')->default(true)->after('is_active');
            $table->timestampTz('last_login_at')->nullable()->after('must_change_password');
            $table->ipAddress('last_login_ip')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropColumn([
                'username', 'is_active', 'must_change_password', 'last_login_at', 'last_login_ip',
            ]);
        });
    }
};
