<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master data phase 1 (docs 03). Kode unik hanya di antara baris yang belum dihapus.
 * Foreign key memakai restrict: master yang sudah dipakai tidak bisa dihapus permanen.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tablesWithCode = [
        'md_divisions', 'md_suppliers', 'md_alloys', 'md_tempers', 'md_materials',
        'md_machines', 'md_product_categories', 'md_products',
    ];

    public function up(): void
    {
        Schema::create('md_divisions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 80);
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->jsonb('po_aliases')->default('[]');
            $this->standardColumns($table);
        });

        Schema::create('md_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->char('country', 2);
            $table->string('type', 10);
            $table->char('currency', 3);
            $table->string('contract_prefix', 10)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('payment_terms', 80)->nullable();
            $table->foreignId('parent_supplier_id')->nullable()->constrained('md_suppliers');
            $table->string('contact_name', 80)->nullable();
            $table->string('contact_email', 120)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $this->standardColumns($table);
        });

        Schema::create('md_alloys', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('name', 80);
            $table->decimal('density', 5, 3);
            $this->standardColumns($table);
        });

        Schema::create('md_tempers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('name', 40);
            $table->jsonb('aliases')->default('[]');
            $this->standardColumns($table);
        });

        Schema::create('md_materials', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('form', 12);
            $table->string('cast_type', 2);
            $table->foreignId('alloy_id')->constrained('md_alloys');
            $table->foreignId('temper_id')->constrained('md_tempers');
            $table->decimal('thickness_mm', 5, 2);
            $table->decimal('diameter_mm', 7, 1)->nullable();
            $table->decimal('width_mm', 7, 1)->nullable();
            $table->decimal('length_mm', 7, 1)->nullable();
            $table->decimal('weight_per_piece_kg', 10, 4)->nullable();
            $table->boolean('weight_override')->default(false);
            $table->string('display_name', 80);
            $this->standardColumns($table);
        });

        Schema::create('md_material_stock_params', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('md_materials');
            $table->foreignId('warehouse_id')->constrained('md_warehouses');
            $table->string('movement_class', 10)->default('normal');
            $table->decimal('buffer_kg', 12, 2)->default(0);
            $table->decimal('order_multiple_kg', 12, 2)->nullable();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('md_suppliers');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['material_id', 'warehouse_id']);
        });

        Schema::create('md_machines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 80);
            $table->foreignId('division_id')->constrained('md_divisions');
            $this->standardColumns($table);
        });

        Schema::create('md_product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 80);
            $this->standardColumns($table);
        });

        Schema::create('md_products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->foreignId('category_id')->constrained('md_product_categories');
            $table->foreignId('division_id')->constrained('md_divisions');
            $table->string('size_label', 20)->nullable();
            $table->string('sku_sales', 30)->nullable();
            $this->standardColumns($table);
        });

        Schema::create('md_product_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('md_products')->cascadeOnDelete();
            $table->string('component', 10);
            $table->foreignId('material_id')->constrained('md_materials');
            $table->decimal('pieces_per_unit', 6, 2);
            $table->decimal('scrap_pct', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['product_id', 'component', 'material_id']);
        });

        foreach ($this->tablesWithCode as $table) {
            DB::statement("CREATE UNIQUE INDEX {$table}_code_unique ON {$table} (code) WHERE deleted_at IS NULL");
        }

        // Kolom ukuran boleh kosong, jadi NULL dianggap sama supaya spesifikasi kembar ditolak.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX md_materials_spec_unique
            ON md_materials (form, cast_type, alloy_id, temper_id, thickness_mm, diameter_mm, width_mm, length_mm)
            NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        SQL);

        DB::statement("ALTER TABLE md_materials ADD CONSTRAINT md_materials_form_check CHECK (form IN ('circle','coil','sheet','rectangle','other'))");
        DB::statement("ALTER TABLE md_materials ADD CONSTRAINT md_materials_cast_check CHECK (cast_type IN ('CC','DC'))");
        DB::statement("ALTER TABLE md_suppliers ADD CONSTRAINT md_suppliers_type_check CHECK (type IN ('import','local'))");
        DB::statement("ALTER TABLE md_material_stock_params ADD CONSTRAINT md_stock_params_class_check CHECK (movement_class IN ('fast','normal','slow','dead'))");
        DB::statement("ALTER TABLE md_product_components ADD CONSTRAINT md_product_components_type_check CHECK (component IN ('body','lid','strainer','base','handle','other'))");
    }

    public function down(): void
    {
        foreach (['md_product_components', 'md_products', 'md_product_categories', 'md_machines',
            'md_material_stock_params', 'md_materials', 'md_tempers', 'md_alloys',
            'md_suppliers', 'md_divisions'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function standardColumns(Blueprint $table): void
    {
        $table->boolean('is_active')->default(true);
        $table->text('notes')->nullable();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampsTz();
        $table->softDeletesTz();
    }
};
