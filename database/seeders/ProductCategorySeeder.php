<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

class ProductCategorySeeder extends Seeder
{
    /**
     * Kategori yang terbentuk dari data gudang (02c_kategori_produk_usulan.csv).
     * "Tutup" bukan kategori melainkan komponen BOM.
     */
    public function run(): void
    {
        $categories = [
            'TEKO' => 'Teko & ketel', 'PANCI' => 'Panci', 'CETAKAN' => 'Cetakan kue', 'WAJAN' => 'Wajan',
            'WASKOM' => 'Waskom', 'DANDANG' => 'Dandang', 'WAKUL' => 'Wakul', 'LOYANG' => 'Loyang',
            'CORONG' => 'Corong', 'GAYUNG' => 'Gayung', 'SARSANTAN' => 'Sar santan',
            'RANTANG' => 'Rantang & veldfles', 'KUKUSAN' => 'Kukusan', 'KOMPONEN' => 'Komponen/plat',
            'LAINNYA' => 'Lainnya',
        ];

        foreach ($categories as $code => $name) {
            ProductCategory::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
