<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu divisi bisa memakai beberapa gudang, dan satu gudang bisa dipakai beberapa divisi.
 * `md_divisions.warehouse_id` tetap ada sebagai gudang utama (dipakai sisa order dan gudang bawaan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('md_division_warehouse', function (Blueprint $table) {
            $table->foreignId('division_id')->constrained('md_divisions')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->timestampsTz();
            $table->primary(['division_id', 'warehouse_id']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO md_division_warehouse (division_id, warehouse_id, created_at, updated_at)
            SELECT id, warehouse_id, now(), now() FROM md_divisions
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('md_division_warehouse');
    }
};
