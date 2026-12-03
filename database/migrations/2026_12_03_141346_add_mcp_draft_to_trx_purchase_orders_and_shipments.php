<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda draft yang dibuat lewat Claude dan belum disentuh manusia. Hanya draft bertanda ini yang boleh
 * diubah lewat tool MCP update_*_draft; begitu manusia menyimpan draft di ERP, penandanya dilepas.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['trx_purchase_orders', 'trx_shipments'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->boolean('mcp_draft')->default(false);
            });

            DB::table($table)
                ->where('status', 'draft')
                ->where('notes', 'like', '%Draft dibuat lewat Claude dari dokumen sumber%')
                ->update(['mcp_draft' => true]);
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('mcp_draft');
            });
        }
    }
};
