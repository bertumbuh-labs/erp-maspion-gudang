<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan yang diubah administrator lewat halaman Pengaturan: identitas perusahaan di kop dokumen
 * dan tampilan kolom "sebelum go-live". Nilai awal identitas diambil dari config supaya dokumen tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('app_settings')->insertOrIgnore([
            ['key' => 'company_name', 'value' => (string) config('erp.company.name'), 'description' => 'Nama perusahaan di kop dokumen', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'company_address', 'value' => (string) config('erp.company.address'), 'description' => 'Alamat di kop dokumen', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'company_phone', 'value' => (string) config('erp.company.phone'), 'description' => 'Nomor telepon di kop dokumen', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'company_email', 'value' => (string) config('erp.company.email'), 'description' => 'Email di kop dokumen', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'show_pre_golive_received', 'value' => '1', 'description' => 'Tampilkan kolom "Sudah diterima sebelum go-live" di form dan sisa order PO (1 tampil, 0 sembunyi)', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->whereIn('key', ['company_name', 'company_address', 'company_phone', 'company_email', 'show_pre_golive_received'])->delete();
    }
};
