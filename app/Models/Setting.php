<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan yang bisa diubah administrator (docs 04 bagian 10), bukan angka di kode.
 * Satu baris per kunci di `app_settings`; nilai disimpan sebagai teks. Kunci yang bisa diubah
 * lewat halaman Pengaturan terdaftar di `CATALOG`.
 */
#[Table('app_settings', key: 'key', keyType: 'string', incrementing: false)]
class Setting extends Model
{
    /**
     * Pengaturan yang tampil di halaman Pengaturan, dikelompokkan. Tipe: `text`, `number`, `boolean`.
     *
     * @var array<string, array<string, array{label: string, type: string, hint: string, rules: list<string>, default: string}>>
     */
    public const CATALOG = [
        'Identitas di kop dokumen' => [
            'company_name' => ['label' => 'Nama perusahaan', 'type' => 'text', 'hint' => 'Tampil di kop PDF dan Excel semua dokumen.', 'rules' => ['required', 'string', 'max:80'], 'default' => ''],
            'company_address' => ['label' => 'Alamat', 'type' => 'text', 'hint' => 'Satu baris, tampil di bawah nama perusahaan.', 'rules' => ['required', 'string', 'max:200'], 'default' => ''],
            'company_phone' => ['label' => 'Nomor telepon', 'type' => 'text', 'hint' => 'Contoh: (031) 8531531.', 'rules' => ['required', 'string', 'max:40'], 'default' => ''],
            'company_email' => ['label' => 'Email', 'type' => 'text', 'hint' => 'Alamat email di kop dokumen.', 'rules' => ['required', 'email', 'max:80'], 'default' => ''],
        ],
        'Tampilan order' => [
            'show_pre_golive_received' => ['label' => 'Tampilkan kolom "Sudah diterima sebelum go-live"', 'type' => 'boolean', 'hint' => 'Matikan setelah sistem berjalan penuh. Isian di form disembunyikan, nilai lama tetap tersimpan dan tetap dihitung di sisa order.', 'rules' => ['boolean'], 'default' => '1'],
        ],
        'Perhitungan stok dan penerimaan' => [
            'receipt_variance_pct' => ['label' => 'Toleransi selisih timbang (%)', 'type' => 'number', 'hint' => 'Selisih timbang terhadap packing list yang masih wajar.', 'rules' => ['required', 'numeric', 'min:0', 'max:100'], 'default' => '1'],
            'default_lead_time_days' => ['label' => 'Lead time bawaan (hari)', 'type' => 'number', 'hint' => 'Dipakai bila supplier utama bahan belum diisi.', 'rules' => ['required', 'numeric', 'min:1', 'max:730'], 'default' => '90'],
            'watch_factor' => ['label' => 'Pengali status waspada', 'type' => 'number', 'hint' => 'Titik order ulang dikali angka ini untuk status waspada. Minimal 1.', 'rules' => ['required', 'numeric', 'min:1', 'max:10'], 'default' => '1.25'],
        ],
    ];

    protected $guarded = [];

    public static function value(string $key, string|int|float $default): string
    {
        return (string) (self::query()->whereKey($key)->value('value') ?? $default);
    }

    /** Teks, atau nilai bawaan bila kosong. Untuk isian seperti identitas perusahaan yang tidak boleh blank. */
    public static function text(string $key, string $default = ''): string
    {
        $value = trim(self::value($key, $default));

        return $value === '' ? $default : $value;
    }

    public static function number(string $key, float $default): float
    {
        return (float) self::value($key, $default);
    }

    public static function bool(string $key, bool $default = true): bool
    {
        return self::value($key, $default ? '1' : '0') === '1';
    }

    /** Menyimpan nilai satu kunci. Kunci baru dibuat bila belum ada. */
    public static function put(string $key, string $value, ?int $userId = null): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }
}
