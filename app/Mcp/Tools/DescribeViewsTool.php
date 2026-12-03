<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('describe_views')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Daftar view data (vw_*) beserta kolom, tipe, dan artinya. Panggil ini sebelum query_sql atau saat perlu tahu data apa yang tersedia di ERP. Isi "view" untuk melihat satu view saja.')]
class DescribeViewsTool extends GudangTool
{
    /** Arti tiap view, untuk Claude. View baru tetap tampil walau belum ada di daftar ini. */
    private const DESCRIPTIONS = [
        'vw_warehouses' => 'Daftar gudang: kode dan nama.',
        'vw_suppliers' => 'Daftar supplier: kode dan nama.',
        'vw_divisions' => 'Daftar divisi: kode dan nama.',
        'vw_materials' => 'Master bahan aktif: kode, nama, bentuk, alloy, temper, ukuran (mm), dan kode lama.',
        'vw_products_bom' => 'Resep bahan (BOM) per produk dan divisi: satu baris per komponen (body, tutup, sarangan, pantat, pegangan, dan lain-lain). Produk punya satu nama baku untuk semua divisi, BOM-nya bisa beda per divisi.',
        'vw_material_usage_map' => 'Peta pemakaian: produk dan divisi mana memakai bahan mana, per komponen.',
        'vw_product_aliases' => 'Nama lama produk per divisi dan kode barang jadi (sales_code, contoh DEKO36 di AA, DEKOB36 di AIII). alias_norm = huruf besar tanpa titik, untuk pencarian.',
        'vw_stock_current' => 'Stok saat ini per gudang, bahan, dan status stok (good atau reject), dalam kg, dari buku stok.',
        'vw_stock_monthly' => 'Stok per bulan per gudang, bahan, dan status: saldo awal, masuk, keluar, saldo akhir (kg).',
        'vw_stock_card' => 'Kartu stok: tiap mutasi buku stok dengan saldo berjalan per gudang, bahan, dan status.',
        'vw_monthly_usage' => 'Pemakaian bersih (pengeluaran barang dikurangi retur bahan yang sama dari produksi) per bulan, gudang, divisi, dan bahan, dalam kg. Retur tidak punya divisi, jadi tampil sebagai baris tanpa divisi dengan nilai negatif. Bulan berjalan belum penuh.',
        'vw_open_orders' => 'Sisa order per baris PO. open_kg bisa negatif bila penerimaan melebihi order; pakai open_kg > 0 untuk yang belum datang.',
        'vw_incoming' => 'Kiriman yang belum diterima penuh dengan ETA atau tanggal tiba dalam 30 hari, termasuk yang lewat ETA.',
        'vw_receipt_variance' => 'Selisih timbang penerimaan terhadap packing list, dengan penanda melebihi toleransi.',
        'vw_stock_runway' => 'Daya tahan stok per gudang dan bahan: stok, sisa order, rata-rata pemakaian per bulan, runway (bulan), status.',
        'vw_supplier_performance' => 'Satu baris per kiriman yang final: ETD, ETA, tanggal tiba sebenarnya (atau penerimaan pertama), days_late (negatif = lebih cepat), transit_days, berat packing list dan berat terima. Kiriman yang belum tiba punya has_arrived = false.',
        'vw_stock_adjustments' => 'Penyesuaian stok yang final per baris: type (opening, stock_count, correction, scrap, reclass), stok sistem, hasil hitung, selisih (adjust_kg), dan alasan.',
        'vw_production_returns' => 'Retur produksi yang final ke gudang bahan, satu baris per bahan: bahan yang dikeluarkan, bahan yang kembali, berat (returned_kg), kualitas, offsets_usage (true bila bahan sama dan baik sehingga mengurangi pemakaian), dan changed_form (true bila bentuk berubah). Divisi boleh kosong.',
        'vw_material_conversions' => 'Konversi bahan yang final (plong, potong pinggir), satu baris per dokumen: bahan asal, berat asal, jumlah berat hasil, afalan (scrap_kg) dan persentasenya. Konversi bukan pemakaian. Untuk total afalan jumlahkan scrap_kg di view ini, bukan di vw_material_conversion_results.',
        'vw_material_conversion_results' => 'Bahan hasil tiap konversi yang final, satu baris per bahan hasil: bahan asal, bahan hasil, dan berat hasil (result_kg). Jangan menjumlahkan berat asal dari view ini.',
        'vw_po_reconciliation' => 'Rekonsiliasi per baris PO yang final: dipesan, diterima sebelum go-live, dikirim (kiriman final), dalam perjalanan (dikirim tapi belum diterima), diterima, selisih timbang penerimaan terhadap packing list (receipt_diff_kg, negatif = kurang), ditutup kurang, sisa (open_kg), dan sisa yang belum dikirim (not_shipped_kg). Jumlahkan per contract_no untuk satu kontrak.',
        'vw_period_closings' => 'Kunci periode per gudang dan bulan (period YYYY-MM): is_locked true bila masih terkunci, false bila sudah dibuka kembali (lengkap dengan alasannya). Periode yang tidak ada di view ini belum pernah ditutup. PO dan kiriman tidak terkena kunci periode.',
        'vw_stock_runway_warehouse' => 'Ringkasan daya tahan stok per gudang.',
        'vw_reorder_alert' => 'Bahan berstatus kritis atau waspada dari vw_stock_runway, lengkap dengan alasannya.',
    ];

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'view' => ['nullable', 'string', 'max:64'],
        ]);

        $columns = $this->database()->table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', 'like', 'vw\_%')
            ->orderBy('table_name')
            ->orderBy('ordinal_position')
            ->get(['table_name', 'column_name', 'data_type'])
            ->groupBy('table_name');

        $filter = filled($data['view'] ?? null) ? mb_strtolower(trim($data['view'])) : null;

        if ($filter !== null) {
            $columns = $columns->filter(fn ($rows, string $name): bool => str_contains($name, $filter));

            if ($columns->isEmpty()) {
                return Response::error("View \"{$data['view']}\" tidak ditemukan. Kosongkan \"view\" untuk melihat semua.");
            }
        }

        $views = $columns->map(fn ($rows, string $name): array => [
            'view' => $name,
            'description' => self::DESCRIPTIONS[$name] ?? null,
            'columns' => $rows->map(fn (object $row): string => "{$row->column_name} ({$row->data_type})")->all(),
        ])->values()->all();

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => count($views).' view tersedia. Semua hanya bisa dibaca; jumlah dalam kg.',
            'views' => $views,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'view' => $schema->string()->description('Nama view atau sebagian namanya, misalnya "stock" atau "vw_open_orders". Kosongkan untuk semua view.'),
        ];
    }
}
