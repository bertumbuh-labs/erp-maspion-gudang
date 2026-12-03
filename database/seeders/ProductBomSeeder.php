<?php

namespace Database\Seeders;

use App\Enums\ProductComponentType;
use App\Enums\ProductNameStatus;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use App\Models\ProductComponent;
use App\Models\Temper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Produk, alias, dan BOM dari seed 3 Desember 2026 (02b, 02d, 02e). Bahan harus sudah ada
 * (RealMasterDataSeeder). Aman dijalankan ulang: data yang sudah ada dilewati. Untuk mengganti
 * isi lama, kosongkan dulu dengan `php artisan master:reset --produk`.
 *
 * Aturan (docs 03 bagian 4.8):
 * - Satu barang jadi punya satu nama baku untuk semua divisi. BOM per divisi.
 * - Nama lama dan kode barang jadi per divisi masuk sebagai alias.
 * - Produk berstatus perlu_cek diimpor apa adanya untuk dirapikan dari halaman produk.
 * - Lembar per unit masih 1 untuk semua (file gudang tidak mencatatnya).
 * - Nama yang bukan nama barang (angka, kode, satu huruf) tidak diimpor (02h_tidak_diimpor.csv).
 */
class ProductBomSeeder extends Seeder
{
    use ReadsSeedCsv;

    /** @var array<string, string> */
    private const array DIVISION_CODES = [
        'AA LOCAL' => 'AA-LOCAL',
        'AA YAPAN' => 'AA-YAPAN',
        'AIII' => 'AIII',
        'A3-MIKADO' => 'A3-MIKADO',
        'BLG' => 'BLG',
    ];

    public function run(): void
    {
        $this->call(ProductCategorySeeder::class);

        DB::transaction(function (): void {
            $materialIds = $this->materialIdsByKey();
            $productIds = $this->importProducts();
            $this->importComponents($materialIds, $productIds);
            $this->importAliases($productIds);
        });
    }

    /**
     * Mencari bahan di master untuk setiap key di 01_bahan_baku.csv, dengan aturan temper yang sama
     * seperti saat bahan diimpor.
     *
     * @return array<string, int> id bahan per key sumber
     */
    private function materialIdsByKey(): array
    {
        $alloys = Alloy::pluck('id', 'code');
        $tempers = Temper::pluck('id', 'code');
        $ids = [];

        foreach ($this->readCsv('01_bahan_baku.csv') as $row) {
            [$temperCode] = RealMasterDataSeeder::resolveTemper($row['temper']);

            $material = Material::findDuplicate([
                'form' => RealMasterDataSeeder::materialForm($row['form']),
                'alloy_id' => $alloys[$row['alloy']],
                'temper_id' => $tempers[$temperCode],
                'thickness_mm' => $row['thickness_mm'],
                'diameter_mm' => $this->nullable($row['diameter_mm']),
                'width_mm' => $this->nullable($row['width_mm']),
                'length_mm' => $this->nullable($row['length_mm']),
            ]);

            if ($material === null) {
                throw new \RuntimeException("Bahan {$row['key']} belum ada di master. Jalankan RealMasterDataSeeder dulu.");
            }

            $ids[$row['key']] = $material->id;
        }

        return $ids;
    }

    /**
     * @return array<string, int> id produk per kode produk
     */
    private function importProducts(): array
    {
        $categories = ProductCategory::pluck('id', 'name');
        $ids = [];

        foreach ($this->readCsv('02b_produk_baku.csv') as $row) {
            $product = Product::firstOrCreate(['code' => $row['product_code']], [
                'name' => $row['product_name'],
                'category_id' => $categories[$row['category']],
                'size_label' => $this->nullable($row['size_label']),
                'name_status' => ProductNameStatus::from($row['status']),
                'notes' => $this->nullable($row['note']),
            ]);

            $ids[$row['product_code']] = $product->id;
        }

        return $ids;
    }

    /**
     * BOM per divisi. Baris sumber yang berbeda nama asli tetapi menunjuk produk, divisi, komponen,
     * dan bahan yang sama menjadi satu baris BOM. Divisi pembuat produk ikut tercatat otomatis.
     *
     * @param  array<string, int>  $materialIds
     * @param  array<string, int>  $productIds
     */
    private function importComponents(array $materialIds, array $productIds): void
    {
        $divisions = Division::pluck('id', 'code');

        foreach ($this->readCsv('02e_bom_baku.csv') as $row) {
            ProductComponent::firstOrCreate([
                'product_id' => $productIds[$row['product_code']],
                'division_id' => $divisions[self::DIVISION_CODES[$row['division']]],
                'component' => ProductComponentType::from($row['component']),
                'material_id' => $materialIds[$row['material_key']],
            ], [
                'pieces_per_unit' => (float) $row['pieces_per_unit'],
                'notes' => "Sumber: {$row['source']}. Nama asli: {$row['raw_name']}. Jumlah lembar per unit diasumsikan 1.",
            ]);
        }
    }

    /**
     * Nama lama per divisi dan kode barang jadi. Alias kembar di divisi yang sama (misalnya satu nama
     * hutang produksi dengan dua kode barang jadi) digabung, kodenya dipisah koma.
     *
     * @param  array<string, int>  $productIds
     */
    private function importAliases(array $productIds): void
    {
        $divisions = Division::pluck('id', 'code');

        foreach ($this->readCsv('02d_alias_produk.csv') as $row) {
            $divisionId = $divisions[self::DIVISION_CODES[$row['division']]];
            $alias = ProductAlias::where('alias_norm', ProductAlias::normalize($row['alias']))
                ->where('division_id', $divisionId)
                ->first() ?? new ProductAlias(['division_id' => $divisionId]);

            $salesCodes = array_filter([...explode(', ', (string) $alias->sales_code), $row['sales_code']]);

            $alias->fill([
                'product_id' => $alias->product_id ?? $productIds[$row['product_code']],
                'alias' => $alias->alias ?? $row['alias'],
                'alias_type' => $alias->alias_type ?? $row['alias_type'],
                'source' => $alias->source ?? $row['source'],
                'sales_code' => $salesCodes === [] ? null : implode(', ', array_unique($salesCodes)),
            ])->save();
        }
    }
}
