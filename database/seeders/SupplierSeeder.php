<?php

namespace Database\Seeders;

use App\Enums\SupplierType;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * Dari data seed 2 Desember 2026 (folder PO AluCircle). Nama resmi dan mata uang yang
     * belum pasti dijelaskan di catatan supaya mudah dicari dan dikonfirmasi.
     */
    public function run(): void
    {
        $suppliers = [
            ['YOTO', 'YOTO', 'CN', SupplierType::Import, 'CNY', 'SLPT', 90, 'LC (lama hari belum diketahui)',
                'Nama resmi belum diketahui (lihat kontrak SLPT). Harga 2024 tercatat USD (±3.035/t), file order 2026 ±30.020/t kemungkinan CNY: konfirmasi mata uang. Lead time ±90 hari sampai order lengkap.'],
            ['SHENMA', 'SHENMA', 'CN', SupplierType::Import, 'CNY', 'CM46', 150, 'LC 180 hari setelah B/L (sama dengan Ningbo Jinyi, perlu konfirmasi)',
                'Nama resmi belum diketahui. Harga 28.300-29.500 RMB/t. Lead time ±150 hari.'],
            ['NINGBO-JINYI', 'Ningbo Jinyi Import and Export Co., Ltd', 'CN', SupplierType::Import, 'CNY', 'CM46', 150, 'LC 180 hari setelah B/L, CIF Surabaya',
                'Kemungkinan eksportir untuk SHENMA. Rincian ukuran order A3 tidak terbaca (PI scan buram).'],
            ['LANREN', 'LANREN', 'CN', SupplierType::Import, 'CNY', 'HXF, LJY', null, null,
                'Nama resmi, mata uang, dan syarat bayar belum diketahui (mata uang sementara CNY). Order 2024-2025: HXF20240429, LJY20250303, LJY20251106.'],
            ['CHIMA', 'CHIMA', 'CN', SupplierType::Import, 'CNY', null, null, null,
                'Hanya disebut di judul rekap, tidak ada data order. Negara dan mata uang belum dikonfirmasi.'],
            ['HENAN-YONGYANG', 'HENAN-YONGYANG', 'CN', SupplierType::Import, 'CNY', null, null, null,
                'Order #39 (6 April 2026, 20,45 t DC 3003, AIII) tidak tercatat di rekap. Nama resmi dan mata uang belum diketahui.'],
            ['INTIBUMI', 'PT Intibumi Alumindotama Industry', 'ID', SupplierType::Local, 'IDR', 'Q-', null, 'SKBDN (L/C dalam negeri)',
                '8 order tercatat (mill certificate, kontrak, invoice, SKBDN).'],
            ['ALUMINDO', 'ALUMINDO', 'ID', SupplierType::Local, 'IDR', null, null, null,
                'Nama resmi perkiraan PT Alumindo Light Metal Industry: konfirmasi. Terbukti dari stok gudang (kode akhiran A, akhiran /AL di BLG).'],
        ];

        foreach ($suppliers as [$code, $name, $country, $type, $currency, $prefix, $leadTime, $terms, $notes]) {
            Supplier::firstOrCreate(['code' => $code], [
                'name' => $name,
                'country' => $country,
                'type' => $type,
                'currency' => $currency,
                'contract_prefix' => $prefix,
                'lead_time_days' => $leadTime,
                'payment_terms' => $terms,
                'notes' => $notes,
            ]);
        }

        $parent = Supplier::where('code', 'SHENMA')->first();
        Supplier::where('code', 'NINGBO-JINYI')->whereNull('parent_supplier_id')
            ->update(['parent_supplier_id' => $parent?->id]);
    }
}
