<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Produk lintas divisi (docs 03 revisi 3 Desember 2026, bagian 1, 4.8 sampai 4.10).
 *
 * Satu barang jadi punya satu nama baku. Divisi pembuat ada di `md_product_divisions`,
 * BOM dipisah per divisi (`md_product_components.division_id`), dan nama lama serta kode
 * barang jadi per divisi ada di `md_product_aliases`.
 *
 * Data produk, BOM, dan alias lama DIKOSONGKAN di sini (langkah 4 catatan revisi docs 03):
 * nama lama per divisi tidak bisa digabung otomatis menjadi satu nama baku. Isi ulang dengan
 * `php artisan db:seed --class=RealMasterDataSeeder`. Bila ada pemakaian yang masih menunjuk
 * produk (trx_issue_lines.product_id), migration berhenti dengan galat dan tidak mengubah apa pun.
 */
return new class extends Migration
{
    private const READONLY_ROLE = 'erp_readonly';

    /** @var list<string> */
    private array $readonlyViews = ['vw_products_bom', 'vw_material_usage_map', 'vw_product_aliases'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->dropViews();

            DB::table('md_product_components')->delete();
            DB::table('md_products')->delete();

            Schema::create('md_product_divisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('md_products')->cascadeOnDelete();
                $table->foreignId('division_id')->constrained('md_divisions');
                $table->boolean('is_active')->default(true);
                $table->timestampsTz();
                $table->unique(['product_id', 'division_id']);
            });

            Schema::create('md_product_aliases', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('md_products')->cascadeOnDelete();
                $table->string('alias', 120);
                $table->string('alias_norm', 120)->index();
                $table->foreignId('division_id')->nullable()->constrained('md_divisions');
                $table->string('alias_type', 30);
                $table->string('sales_code', 30)->nullable();
                $table->string('source', 60)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();
            });

            // Alias yang sama boleh ada di divisi berbeda, tetapi tidak dobel di divisi yang sama.
            DB::statement('CREATE UNIQUE INDEX md_product_aliases_norm_division_unique ON md_product_aliases (alias_norm, division_id) NULLS NOT DISTINCT');
            DB::statement("ALTER TABLE md_product_aliases ADD CONSTRAINT md_product_aliases_type_check CHECK (alias_type IN ('nama_daftar_bahan','nama_hutang_produksi','nama_gudang','lainnya'))");

            Schema::table('md_products', function (Blueprint $table) {
                $table->dropConstrainedForeignId('division_id');
                $table->dropColumn('sku_sales');
                $table->string('name_status', 12)->default('usulan');
            });

            DB::statement("ALTER TABLE md_products ADD CONSTRAINT md_products_name_status_check CHECK (name_status IN ('baku','usulan','perlu_cek'))");
            DB::statement('CREATE UNIQUE INDEX md_products_name_unique ON md_products (name) WHERE deleted_at IS NULL');

            Schema::table('md_product_components', function (Blueprint $table) {
                $table->dropUnique(['product_id', 'component', 'material_id']);
                $table->foreignId('division_id')->after('product_id')->constrained('md_divisions');
                $table->unique(['product_id', 'division_id', 'component', 'material_id']);
            });

            DB::statement('ALTER TABLE md_product_components DROP CONSTRAINT md_product_components_type_check');
            DB::statement("ALTER TABLE md_product_components ADD CONSTRAINT md_product_components_type_check CHECK (component IN ('body','lid','strainer','base','handle','middle','bottom','tray','spout','other'))");

            $this->createViews();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $this->dropViews();
            DB::statement('DROP VIEW IF EXISTS vw_product_aliases');

            DB::table('md_product_components')->delete();
            DB::table('md_products')->delete();

            Schema::dropIfExists('md_product_aliases');
            Schema::dropIfExists('md_product_divisions');

            DB::statement('ALTER TABLE md_product_components DROP CONSTRAINT md_product_components_type_check');
            DB::statement("ALTER TABLE md_product_components ADD CONSTRAINT md_product_components_type_check CHECK (component IN ('body','lid','strainer','base','handle','other'))");

            Schema::table('md_product_components', function (Blueprint $table) {
                $table->dropUnique(['product_id', 'division_id', 'component', 'material_id']);
                $table->dropConstrainedForeignId('division_id');
                $table->unique(['product_id', 'component', 'material_id']);
            });

            DB::statement('DROP INDEX md_products_name_unique');
            DB::statement('ALTER TABLE md_products DROP CONSTRAINT md_products_name_status_check');

            Schema::table('md_products', function (Blueprint $table) {
                $table->dropColumn('name_status');
                $table->string('sku_sales', 30)->nullable();
                $table->foreignId('division_id')->constrained('md_divisions');
            });

            DB::statement(<<<'SQL'
                CREATE VIEW vw_products_bom AS
                SELECT p.id AS product_id, p.code AS product_code, p.name AS product_name,
                       c.name AS category, d.code AS division,
                       pc.component, m.id AS material_id, m.code AS material_code,
                       m.display_name AS material_name, pc.pieces_per_unit, m.weight_per_piece_kg,
                       ROUND(pc.pieces_per_unit * m.weight_per_piece_kg, 4) AS kg_per_unit,
                       pc.scrap_pct
                FROM md_product_components pc
                JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
                JOIN md_product_categories c ON c.id = p.category_id
                JOIN md_divisions d ON d.id = p.division_id
                JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
            SQL);

            DB::statement(<<<'SQL'
                CREATE VIEW vw_material_usage_map AS
                SELECT m.id AS material_id, m.code AS material_code, m.display_name AS material_name,
                       p.id AS product_id, p.code AS product_code, p.name AS product_name,
                       d.code AS division, pc.component, pc.pieces_per_unit
                FROM md_product_components pc
                JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
                JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
                JOIN md_divisions d ON d.id = p.division_id
            SQL);

            $this->grantReadonly(['vw_products_bom', 'vw_material_usage_map']);
        });
    }

    private function dropViews(): void
    {
        DB::statement('DROP VIEW IF EXISTS vw_material_usage_map');
        DB::statement('DROP VIEW IF EXISTS vw_products_bom');
    }

    private function createViews(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW vw_products_bom AS
            SELECT p.id AS product_id, p.code AS product_code, p.name AS product_name,
                   c.name AS category, d.code AS division,
                   pc.component, m.id AS material_id, m.code AS material_code,
                   m.display_name AS material_name, pc.pieces_per_unit, m.weight_per_piece_kg,
                   ROUND(pc.pieces_per_unit * m.weight_per_piece_kg, 4) AS kg_per_unit,
                   pc.scrap_pct, p.name_status
            FROM md_product_components pc
            JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
            JOIN md_product_categories c ON c.id = p.category_id
            JOIN md_divisions d ON d.id = pc.division_id
            JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW vw_material_usage_map AS
            SELECT m.id AS material_id, m.code AS material_code, m.display_name AS material_name,
                   p.id AS product_id, p.code AS product_code, p.name AS product_name,
                   d.code AS division, pc.component, pc.pieces_per_unit
            FROM md_product_components pc
            JOIN md_materials m ON m.id = pc.material_id AND m.deleted_at IS NULL
            JOIN md_products p ON p.id = pc.product_id AND p.deleted_at IS NULL
            JOIN md_divisions d ON d.id = pc.division_id
        SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW vw_product_aliases AS
            SELECT p.id AS product_id, p.code AS product_code, p.name AS product_name,
                   a.alias, a.alias_norm, d.code AS division, a.alias_type, a.sales_code, a.source
            FROM md_product_aliases a
            JOIN md_products p ON p.id = a.product_id AND p.deleted_at IS NULL
            LEFT JOIN md_divisions d ON d.id = a.division_id
        SQL);

        $this->grantReadonly($this->readonlyViews);
    }

    /**
     * Role `erp_readonly` dibuat sekali oleh superuser PostgreSQL. Bila belum ada, grant dilewati.
     *
     * @param  list<string>  $views
     */
    private function grantReadonly(array $views): void
    {
        $exists = DB::selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [self::READONLY_ROLE]) !== null;

        if ($exists) {
            DB::unprepared('GRANT SELECT ON '.implode(', ', $views).' TO '.self::READONLY_ROLE);
        }
    }
};
