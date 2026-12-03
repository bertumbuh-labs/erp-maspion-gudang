<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

class ProductCategorySeeder extends Seeder
{
    /**
     * Kategori produk dari seed 3 Desember 2026 (02c_kategori_produk.csv).
     * "Tutup" dan "Sarangan" bukan kategori melainkan komponen BOM.
     *
     * @var array<string, string> kode per nama kategori
     */
    private const array CATEGORY_CODES = [
        'Teko & ketel' => 'TEKO', 'Panci' => 'PANCI', 'Cetakan kue' => 'CETAKAN', 'Wajan' => 'WAJAN',
        'Baskom' => 'BASKOM', 'Dandang' => 'DANDANG', 'Wakul' => 'WAKUL', 'Loyang' => 'LOYANG',
        'Corong' => 'CORONG', 'Gayung' => 'GAYUNG', 'Saringan' => 'SARINGAN',
        'Rantang' => 'RANTANG', 'Lainnya' => 'LAINNYA',
    ];

    public function run(): void
    {
        foreach (self::CATEGORY_CODES as $name => $code) {
            ProductCategory::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
