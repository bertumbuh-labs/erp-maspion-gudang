<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen transaksi dan buku stok (docs 04 bagian 3 sampai 9).
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $headers = [
        'trx_purchase_orders', 'trx_shipments', 'trx_receipts', 'trx_issues', 'trx_transfers', 'trx_adjustments',
    ];

    public function up(): void
    {
        Schema::create('trx_purchase_orders', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('supplier_id')->constrained('md_suppliers');
            $table->string('contract_no', 40);
            $table->string('order_seq', 10)->nullable();
            $table->date('etd_date')->nullable();
            $table->char('currency', 3);
            $table->string('payment_terms', 80)->nullable();
            $table->string('lc_no', 40)->nullable();
            $table->unique(['supplier_id', 'contract_no']);
        });

        Schema::create('trx_purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('po_id')->constrained('trx_purchase_orders')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('division_id')->constrained('md_divisions');
            $table->foreignId('material_id')->constrained('md_materials');
            $table->decimal('ordered_kg', 14, 3);
            $table->decimal('unit_price_per_ton', 14, 4)->nullable();
            $table->decimal('received_before_golive_kg', 14, 3)->default(0);
            $table->decimal('closed_short_kg', 14, 3)->default(0);
            $table->string('closed_short_reason', 160)->nullable();
            $table->timestampTz('closed_short_at')->nullable();
            $table->foreignId('closed_short_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['po_id', 'line_no']);
        });

        Schema::create('trx_shipments', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('supplier_id')->constrained('md_suppliers');
            $table->string('shipment_ref', 40);
            $table->string('container_no', 20)->nullable();
            $table->string('bl_no', 40)->nullable();
            $table->string('customs_aju_no', 40)->nullable();
            $table->date('etd_date')->nullable();
            $table->date('eta_date')->nullable();
            $table->date('arrival_date')->nullable();
            $table->unique(['supplier_id', 'shipment_ref']);
        });

        Schema::create('trx_shipment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('trx_shipments')->cascadeOnDelete();
            $table->foreignId('po_line_id')->constrained('trx_purchase_order_lines');
            $table->foreignId('material_id')->constrained('md_materials');
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->decimal('packing_list_kg', 14, 3);
            $table->unsignedInteger('pieces')->nullable();
            $table->timestampsTz();
        });

        Schema::create('trx_receipts', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->string('source', 20);
            $table->foreignId('shipment_id')->nullable()->constrained('trx_shipments');
            $table->foreignId('supplier_id')->nullable()->constrained('md_suppliers');
            $table->string('delivery_note_no', 40)->nullable();
            $table->string('negative_override_reason', 160)->nullable();
        });

        Schema::create('trx_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('trx_receipts')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->foreignId('po_line_id')->nullable()->constrained('trx_purchase_order_lines');
            $table->foreignId('shipment_line_id')->nullable()->constrained('trx_shipment_lines');
            $table->decimal('received_kg', 14, 3);
            $table->unsignedInteger('pieces')->nullable();
            $table->string('quality', 10)->default('good');
            $table->string('quality_note', 160)->nullable();
            $table->timestampsTz();
        });

        Schema::create('trx_issues', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->foreignId('division_id')->constrained('md_divisions');
            $table->unsignedSmallInteger('shift')->nullable();
            $table->string('negative_override_reason', 160)->nullable();
        });

        Schema::create('trx_issue_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('trx_issues')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->foreignId('machine_id')->nullable()->constrained('md_machines');
            $table->decimal('issued_kg', 14, 3);
            $table->unsignedInteger('pieces')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('md_products');
            $table->timestampsTz();
        });

        Schema::create('trx_transfers', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('from_warehouse_id')->constrained('md_warehouses');
            $table->foreignId('to_warehouse_id')->constrained('md_warehouses');
            $table->string('negative_override_reason', 160)->nullable();
        });

        Schema::create('trx_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained('trx_transfers')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->decimal('qty_kg', 14, 3);
            $table->string('stock_status', 10)->default('good');
            $table->timestampsTz();
        });

        Schema::create('trx_adjustments', function (Blueprint $table) {
            $this->documentColumns($table);
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->string('type', 20);
            $table->string('negative_override_reason', 160)->nullable();
        });

        Schema::create('trx_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adjustment_id')->constrained('trx_adjustments')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->string('stock_status', 10)->default('good');
            $table->string('to_stock_status', 10)->nullable();
            $table->decimal('system_kg', 14, 3)->nullable();
            $table->decimal('counted_kg', 14, 3)->nullable();
            $table->decimal('adjust_kg', 14, 3)->nullable();
            $table->string('reason', 160)->nullable();
            $table->timestampsTz();
        });

        Schema::create('trx_stock_ledger', function (Blueprint $table) {
            $table->id();
            $table->date('txn_date');
            $table->timestampTz('posted_at')->useCurrent();
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->foreignId('material_id')->constrained('md_materials');
            $table->string('stock_status', 10);
            $table->decimal('qty_kg', 14, 3);
            $table->string('movement_type', 20);
            $table->boolean('is_reversal')->default(false);
            $table->foreignId('division_id')->nullable()->constrained('md_divisions');
            $table->string('ref_table', 40);
            $table->unsignedBigInteger('ref_line_id')->nullable();
            $table->string('ref_doc_no', 30);
            $table->foreignId('reverses_ledger_id')->nullable()->constrained('trx_stock_ledger');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['warehouse_id', 'material_id', 'txn_date']);
            $table->index(['material_id', 'txn_date']);
            $table->index(['ref_table', 'ref_line_id']);
            $table->index('ref_doc_no');
        });

        foreach ($this->headers as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft','posted','void'))");
        }

        DB::statement("ALTER TABLE trx_receipts ADD CONSTRAINT trx_receipts_source_check CHECK (source IN ('import_shipment','local_supplier','production_return','other'))");
        DB::statement("ALTER TABLE trx_receipt_lines ADD CONSTRAINT trx_receipt_lines_quality_check CHECK (quality IN ('good','reject'))");
        DB::statement("ALTER TABLE trx_transfer_lines ADD CONSTRAINT trx_transfer_lines_status_check CHECK (stock_status IN ('good','reject'))");
        DB::statement("ALTER TABLE trx_transfers ADD CONSTRAINT trx_transfers_distinct_check CHECK (from_warehouse_id <> to_warehouse_id)");
        DB::statement("ALTER TABLE trx_adjustments ADD CONSTRAINT trx_adjustments_type_check CHECK (type IN ('opening','stock_count','correction','scrap','reclass'))");
        DB::statement("ALTER TABLE trx_adjustment_lines ADD CONSTRAINT trx_adjustment_lines_status_check CHECK (stock_status IN ('good','reject') AND (to_stock_status IS NULL OR to_stock_status IN ('good','reject')))");
        DB::statement("ALTER TABLE trx_stock_ledger ADD CONSTRAINT trx_stock_ledger_status_check CHECK (stock_status IN ('good','reject'))");
        DB::statement("ALTER TABLE trx_stock_ledger ADD CONSTRAINT trx_stock_ledger_type_check CHECK (movement_type IN ('receipt','issue','transfer_out','transfer_in','adjustment'))");

        DB::unprepared('CREATE TRIGGER trx_stock_ledger_immutable BEFORE UPDATE OR DELETE ON trx_stock_ledger FOR EACH ROW EXECUTE FUNCTION trx_forbid_change()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trx_stock_ledger_immutable ON trx_stock_ledger');

        foreach ([
            'trx_stock_ledger', 'trx_adjustment_lines', 'trx_adjustments', 'trx_transfer_lines', 'trx_transfers',
            'trx_issue_lines', 'trx_issues', 'trx_receipt_lines', 'trx_receipts', 'trx_shipment_lines',
            'trx_shipments', 'trx_purchase_order_lines', 'trx_purchase_orders',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** Kolom standar header dokumen (docs 04 bagian 2). */
    private function documentColumns(Blueprint $table): void
    {
        $table->id();
        $table->string('doc_no', 30)->unique();
        $table->date('doc_date');
        $table->string('status', 10)->default('draft');
        $table->timestampTz('posted_at')->nullable();
        $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('voided_at')->nullable();
        $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
        $table->string('void_reason', 160)->nullable();
        $table->text('notes')->nullable();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampsTz();
        $table->index(['status', 'doc_date']);
    }
};
