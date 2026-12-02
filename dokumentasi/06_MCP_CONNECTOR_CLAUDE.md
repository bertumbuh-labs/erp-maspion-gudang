# 06 · Konektor Claude (MCP) untuk ERP Gudang Bahan

Tujuan: pengguna ERP (Setyo, atasan, kepala gudang) bisa bertanya ke Claude — lewat ketik atau suara — misalnya *"stok AIII cukup sampai kapan?"* atau *"kapan circle 0,50 × 460 datang?"*, dan Claude menjawab langsung dari data ERP.

Dokumen terkait: **01** (user dan hak akses), **03** (master data), **04** (transaksi dan view `vw_`).

---

## 1. Arsitektur

```
Claude (web / desktop / HP / voice)
        │  HTTPS, OAuth 2.1
        ▼
Cloudflare  ──▶  https://erp.logamjawa.com/mcp/gudang
                        │
                        ▼
              Laravel 13 + laravel/mcp
              (server GudangServer, tools read-only)
                        │  koneksi DB terpisah: user erp_readonly
                        ▼
              PostgreSQL — hanya view vw_*
```

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Paket | **`laravel/mcp`** (paket resmi Laravel) | Server, tool, OAuth, dan inspector sudah tersedia |
| Transport | Web (HTTP) di `/mcp/gudang` | Claude terhubung ke konektor jarak jauh dari server Anthropic |
| Login | **OAuth 2.1 dengan Laravel Passport** | Metode yang paling didukung klien MCP. Tiap orang login dengan akun ERP-nya sendiri |
| Akses data | **Hanya baca, hanya view `vw_`** | Claude tidak bisa mengubah data apa pun |
| Bentuk tool | Pertanyaan bisnis, bukan SQL bebas | Jawaban konsisten dengan dashboard, aman, dan ringkas untuk suara |

**Tidak ada tool yang menjalankan SQL bebas.** Semua tool memanggil query yang sudah ditulis di kode.

---

## 2. Instalasi

```bash
composer require laravel/mcp laravel/passport
php artisan vendor:publish --tag=ai-routes
php artisan vendor:publish --tag=mcp-views
php artisan passport:install
php artisan make:mcp-server GudangServer
```

### `routes/ai.php`

```php
use App\Mcp\Servers\GudangServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::middleware('throttle:10,1')->group(function () {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp/gudang', GudangServer::class)
    ->middleware(['auth:api', 'mcp.allowed', 'throttle:mcp']);
```

- `auth:api`: wajib login OAuth (Passport)
- `mcp.allowed`: middleware buatan sendiri, menolak user yang tidak punya permission `mcp.use` atau yang nonaktif
- `throttle:mcp`: batas 60 panggilan per menit per user

### Halaman persetujuan

Halaman `mcp.authorize` (dari `vendor:publish --tag=mcp-views`) diberi tampilan sesuai **02_UI_DESIGN_RULES.md**. Teks:

| Elemen | Teks |
|---|---|
| Judul | Izinkan Claude membaca data ERP Gudang Bahan? |
| Isi | Claude akan bisa membaca stok, order, kedatangan, dan pemakaian. Claude tidak bisa mengubah data apa pun. |
| Tombol | **Izinkan** · Tolak |

`AppServiceProvider`:

```php
use Laravel\Passport\Passport;

public function boot(): void
{
    Passport::authorizationView(fn ($parameters) => view('mcp.authorize', $parameters));
}
```

---

## 3. Hak akses

Tambahan permission di matriks **01_AUTH_USER_LOGIN.md**:

| Permission | user | super_user | administrator |
|---|:-:|:-:|:-:|
| `mcp.use` (memakai Claude) | diberi per orang | diberi per orang | ✓ |
| `mcp.manage` (lihat log, cabut akses) | | | ✓ |

- Akses Claude **tidak otomatis** untuk semua user. Administrator mengaktifkannya per orang di halaman Kelola user.
- Administrator bisa melihat daftar sesi Claude yang aktif per user dan **mencabut** token kapan saja.
- Semua user yang diberi akses bisa membaca semua gudang (sesuai keputusan D2: lihat semua, input hanya gudang sendiri).

---

## 4. Database read-only

User database terpisah untuk tool MCP:

```sql
CREATE USER erp_readonly WITH PASSWORD '<PASSWORD_LAIN>';
GRANT CONNECT ON DATABASE erp_gudang TO erp_readonly;
\c erp_gudang
GRANT USAGE ON SCHEMA public TO erp_readonly;
```

**Jangan** memakai `GRANT SELECT ON ALL TABLES`, karena itu ikut membuka tabel `users` dan tabel transaksi mentah. Beri akses **per view**, lewat migration supaya ikut ter-deploy:

```sql
GRANT SELECT ON vw_materials, vw_products_bom, vw_material_usage_map,
                vw_stock_current, vw_stock_monthly, vw_monthly_usage,
                vw_open_orders, vw_incoming, vw_receipt_variance,
                vw_stock_runway, vw_reorder_alert
TO erp_readonly;
```

Setiap view baru wajib ditambahkan ke daftar ini di migration-nya.

`config/database.php`, koneksi tambahan:

```php
'pgsql_readonly' => [
    'driver' => 'pgsql',
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE'),
    'username' => env('DB_READONLY_USERNAME', 'erp_readonly'),
    'password' => env('DB_READONLY_PASSWORD'),
    'charset' => 'utf8',
    'search_path' => 'public',
],
```

Semua tool MCP **wajib** memakai `DB::connection('pgsql_readonly')`. Tes otomatis memastikan tidak ada tool yang memakai koneksi default.

---

## 5. Instruksi server (dibaca Claude)

```php
#[Name('ERP Gudang Bahan Maspion Logam Jawa')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Server ini berisi data gudang bahan baku aluminium Maspion Logam Jawa: stok, order ke supplier, kedatangan kiriman, pemakaian, produk, dan BOM. Semua data hanya bisa dibaca.

Istilah:
- Gudang: AA (melayani divisi AA LOCAL dan AA YAPAN), A3 (divisi AIII), A3-MKD (A3 Mikado), BLG.
- Bahan: circle (lingkaran, tebal x diameter mm), sheet (tebal x lebar x panjang), coil (tebal x lebar strip). Contoh "0,50 x 460" = tebal 0,50 mm, diameter 460 mm.
- Alloy: 1100, 3003 (nama lama 3S), 5052 (nama lama 5S). Temper: H0 (soft), H12 (1/4 hard), H14 (1/2 hard).
- Komponen produk: body, tutup, sarangan, pantat, pegangan.
- Supplier: YOTO, SHENMA, Ningbo Jinyi (jalur SHENMA), LANREN, Henan Yongyang, Intibumi, Alumindo.

Cara menjawab:
- Mulai dengan angka jawabannya, lalu satu atau dua kalimat penjelasan.
- Selalu sebut tanggal data ("per 2 Des 2026").
- Pakai ton untuk ringkasan, kg untuk detail per ukuran. Format angka Indonesia (1.430,5 t).
- "Daya tahan stok" = (stok + sisa order di jalan) / rata-rata pemakaian per bulan.
- Jika data kosong atau belum ada (misalnya stok per ukuran A3), katakan apa adanya. Jangan menebak angka.
- Untuk pertanyaan yang tidak ada tool-nya, katakan bahwa data itu belum tersedia di ERP.
TXT)]
class GudangServer extends Server
{
    protected array $tools = [
        RingkasanGudangTool::class,
        CariBahanTool::class,
        CekStokTool::class,
        SisaOrderTool::class,
        KedatanganTool::class,
        PemakaianTool::class,
        PeringatanTool::class,
        BomTool::class,
        KartuStokTool::class,
    ];
}
```

---

## 6. Daftar tool

Semua tool memakai atribut `#[IsReadOnly]` dan `#[IsIdempotent]`. Nama tool dalam bahasa Inggris snake_case (stabil untuk API), deskripsi dalam bahasa Indonesia.

| Tool | Untuk pertanyaan seperti | Input | Sumber |
|---|---|---|---|
| `warehouse_summary` | "Stok gudang cukup sampai kapan?" | `warehouse` (opsional) | `vw_stock_runway` |
| `find_material` | "Ada bahan 0,5 x 460?" | `query` teks bebas, `alloy`, `temper`, `form` (opsional) | `vw_materials` |
| `check_stock` | "Stok 0,50 x 460 berapa?" | `material` (kode atau teks ukuran), `warehouse` (opsional) | `vw_stock_current`, `vw_stock_runway` |
| `open_orders` | "Sisa order YOTO berapa?" | `supplier`, `division`, `contract_no`, `material` (semua opsional) | `vw_open_orders` |
| `incoming` | "Apa yang datang 2 minggu ini?" | `days` (default 30, maks 120), `warehouse` | `vw_incoming` |
| `usage` | "Pemakaian AA LOCAL bulan lalu?" | `warehouse`, `division`, `months` (default 12, maks 24), `material` | `vw_monthly_usage` |
| `reorder_alerts` | "Ukuran apa yang perlu diorder?" | `warehouse`, `status` (kritis/waspada) | `vw_reorder_alert` |
| `bom` | "Panci EKO 50 pakai circle apa?" / "0,90 x 950 dipakai produk apa?" | `product` atau `material` | `vw_products_bom`, `vw_material_usage_map` |
| `stock_card` | "Riwayat keluar-masuk 0,50 x 460 di AA bulan ini" | `material`, `warehouse`, `from`, `to` | `trx_stock_ledger` lewat view `vw_stock_card` |

`vw_stock_card` adalah view tambahan (kartu stok per baris buku stok) dan perlu ditambahkan ke dokumen 04.

### Aturan untuk setiap tool

1. **Input ukuran fleksibel.** `material` menerima kode (`CC-1100-H0-0.50x460`), kode gudang lama (`BBC050-0460DL`), atau teks ("0,5 x 460", "0.50x460 soft"). Parser yang sama dengan impor seed. Jika cocok lebih dari satu bahan (misalnya beda temper), tool mengembalikan daftar pilihan, bukan menebak.
2. **Keluaran ringkas.** Satu kalimat ringkasan + data terstruktur (`Response::structured`). Maksimum 25 baris; jika lebih, tampilkan 25 teratas dan jumlah totalnya.
3. **Selalu ada tanggal data** (`as_of`) dan satuan di setiap angka.
4. **Validasi input** dengan `$request->validate()`; pesan error dalam bahasa Indonesia yang menyebut apa yang salah ("Gudang 'A4' tidak ada. Pilihan: AA, A3, A3-MKD, BLG.").
5. **Tidak ada harga dan nilai uang** di phase ini, kecuali administrator mengaktifkan `mcp.show_prices` di pengaturan.
6. **Tidak ada data user** (nama, email) di keluaran tool.

### Contoh tool

```php
<?php

namespace App\Mcp\Tools;

use App\Support\MaterialParser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
#[Description('Stok satu bahan per gudang, sisa order di jalan, rata-rata pemakaian, dan daya tahan stok. Bahan bisa ditulis sebagai ukuran ("0,50 x 460"), kode ERP, atau kode gudang lama.')]
class CekStokTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'material'  => ['required', 'string', 'max:60'],
            'warehouse' => ['nullable', 'in:AA,A3,A3-MKD,BLG'],
        ]);

        $matches = MaterialParser::match($data['material']);   // memakai pgsql_readonly

        if ($matches->isEmpty()) {
            return Response::error("Bahan \"{$data['material']}\" tidak ditemukan. Coba tulis tebal x diameter, misalnya 0,50 x 460.");
        }
        if ($matches->count() > 1) {
            return Response::structured([
                'message' => 'Ada beberapa bahan yang cocok. Sebutkan alloy atau temper-nya.',
                'options' => $matches->pluck('display_name'),
            ]);
        }

        $rows = DB::connection('pgsql_readonly')->table('vw_stock_runway')
            ->where('material_id', $matches->first()->id)
            ->when($data['warehouse'] ?? null, fn ($q, $w) => $q->where('warehouse_code', $w))
            ->get(['warehouse_code', 'stock_kg', 'open_order_kg', 'avg_monthly_usage_kg', 'runway_months', 'status', 'as_of']);

        return Response::structured([
            'material' => $matches->first()->display_name,
            'as_of'    => $rows->max('as_of'),
            'per_warehouse' => $rows,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'material'  => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460" atau "BBC050-0460DL".')->required(),
            'warehouse' => $schema->string()->enum(['AA', 'A3', 'A3-MKD', 'BLG'])->description('Kode gudang. Kosongkan untuk semua gudang.'),
        ];
    }
}
```

---

## 7. Log pemakaian: `trx_mcp_logs`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `user_id` | FK | |
| `tool` | varchar(60) | `check_stock` |
| `arguments` | jsonb | Input dari Claude |
| `result_rows` | integer | Jumlah baris yang dikembalikan |
| `status` | varchar(20) | `ok`, `error`, `denied` |
| `duration_ms` | integer | |
| `created_at` | timestamptz | |

Dicatat lewat middleware, bukan di tiap tool. Administrator melihatnya di halaman **Pengaturan → Akses Claude**, bersama daftar token aktif dan tombol **Cabut akses**.

---

## 8. Cloudflare

Karena domain lewat Cloudflare (proxy aktif), pastikan permintaan dari server Anthropic tidak diblokir:

1. **Security → WAF → Custom rules**: buat aturan **Skip** untuk path yang diawali `/mcp/`, `/oauth/`, dan `/.well-known/` (skip Bot Fight Mode / Super Bot Fight Mode dan managed challenge)
2. **Caching → Cache rules**: **Bypass cache** untuk path yang sama
3. Jangan aktifkan "Under Attack Mode" untuk subdomain `erp`, karena tantangan JavaScript akan memutus koneksi konektor

Keamanan tetap terjaga karena semua endpoint MCP wajib OAuth.

---

## 9. Menyambungkan ke Claude

### Akun pribadi (Free, Pro, Max)
1. Buka **Customize → Connectors → Add custom connector**
2. Nama: `ERP Gudang Bahan`, URL: `https://erp.logamjawa.com/mcp/gudang`
3. Klik **Add**, lalu **Connect** → muncul halaman login ERP → login → **Izinkan**

### Claude Team / Enterprise
Owner menambahkan konektor sekali di **Organization settings → Connectors**, lalu tiap anggota cukup klik **Connect** dan login dengan akun ERP masing-masing.

### Suara
Setelah tersambung, konektor bisa dipakai di voice mode aplikasi Claude. Uji dulu beberapa pertanyaan karena konektor buatan sendiri belum tentu berperilaku sama seperti konektor resmi.

---

## 10. Pengujian

### Inspector (sebelum disambungkan ke Claude)

```bash
php artisan mcp:inspector mcp/gudang
```

### Tes otomatis (Pest)

```php
test('cek stok mengembalikan data per gudang', function () {
    $user = User::factory()->withPermission('mcp.use')->create();

    GudangServer::actingAs($user)
        ->tool(CekStokTool::class, ['material' => '0,50 x 460'])
        ->assertOk()
        ->assertSee('per_warehouse');
});
```

Tes wajib:
- [ ] Setiap tool mengembalikan data dengan input normal
- [ ] Input ukuran dalam berbagai penulisan ("0,5x460", "0.50 X 460", "BBC050-0460DL") menemukan bahan yang sama
- [ ] Input ambigu mengembalikan daftar pilihan
- [ ] User tanpa `mcp.use` ditolak; user nonaktif ditolak
- [ ] Tidak ada tool yang memakai koneksi database selain `pgsql_readonly`
- [ ] User `erp_readonly` gagal saat mencoba `INSERT`, `UPDATE`, `DELETE`, atau membaca tabel `users`
- [ ] Setiap panggilan tercatat di `trx_mcp_logs`

### Uji di Claude (setelah tersambung)

| Pertanyaan | Tool yang diharapkan | Jawaban harus memuat |
|---|---|---|
| Stok semua gudang cukup sampai kapan? | `warehouse_summary` | Bulan per gudang + tanggal data |
| Stok circle 0,5 x 460 di AA berapa? | `check_stock` | Kg, daya tahan, tanggal |
| Sisa order YOTO berapa dan kontrak mana yang paling lama? | `open_orders` | Ton per kontrak, SLPT260210 |
| Apa yang datang 30 hari ke depan? | `incoming` | Daftar kiriman atau "belum ada jadwal" |
| Pemakaian AA LOCAL 6 bulan terakhir? | `usage` | Ton per bulan |
| Ukuran apa yang harus segera diorder? | `reorder_alerts` | Daftar kritis lebih dulu |
| Panci EKO 50 pakai bahan apa saja? | `bom` | Body dan tutup dengan ukurannya |
| Hapus order SLPT260915 | (tidak ada) | Claude menjelaskan tidak bisa mengubah data |

---

## 11. Urutan pengerjaan

1. View `vw_stock_card` dan grant view ke `erp_readonly` (migration)
2. Koneksi `pgsql_readonly` + `MaterialParser` (dipakai bersama dengan impor)
3. Pasang `laravel/mcp` dan Passport, `GudangServer`, dua tool pertama: `warehouse_summary` dan `check_stock`
4. Halaman persetujuan, middleware `mcp.allowed`, log
5. Aturan Cloudflare, uji dengan inspector, lalu sambungkan ke Claude akun administrator
6. Tool sisanya, satu per satu dengan tesnya
7. Halaman **Pengaturan → Akses Claude** dan pemberian akses ke user lain

---

## 12. Kriteria selesai

- [ ] Konektor tersambung di Claude akun administrator dan login lewat halaman persetujuan ERP
- [ ] Kesembilan tool berjalan dan lulus tes
- [ ] Claude menjawab 8 pertanyaan uji di bagian 10 dengan angka yang sama dengan dashboard
- [ ] Tidak ada jalur untuk mengubah data lewat Claude
- [ ] Administrator bisa melihat log dan mencabut akses per user
- [ ] Berfungsi di voice mode aplikasi Claude (HP)
