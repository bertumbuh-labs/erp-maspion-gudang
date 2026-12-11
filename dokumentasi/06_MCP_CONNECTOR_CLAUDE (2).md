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
              (server GudangServer: tool baca, dan tiga tool tulis
               untuk super user/administrator)
                        │  koneksi DB terpisah: user erp_readonly
                        ▼
              PostgreSQL — hanya view vw_*
```

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Paket | **`laravel/mcp`** (paket resmi Laravel) | Server, tool, OAuth, dan inspector sudah tersedia |
| Transport | Web (HTTP) di `/mcp/gudang` | Claude terhubung ke konektor jarak jauh dari server Anthropic |
| Login | **OAuth 2.1 dengan Laravel Passport** | Metode yang paling didukung klien MCP. Tiap orang login dengan akun ERP-nya sendiri |
| Akses data | **Baca: hanya view `vw_` lewat koneksi read-only.** **Tulis: hanya dua tool khusus (6c), lewat service aplikasi** | Tool baca tidak bisa mengubah data. Tulis dibatasi pada draft kiriman dan pembuatan user, tanpa SQL bebas |
| Bentuk tool | **Utama:** 9 tool pertanyaan bisnis. **Tambahan:** `supplier_performance`, SQL hanya-baca (super user dan administrator), dan tiga tool tulis (6c) | Tool bisnis menjaga jawaban konsisten dengan dashboard. SQL untuk analisis yang tidak terduga |

SQL bebas hanya tersedia untuk super user dan administrator, hanya `SELECT`, hanya ke view `vw_`, dan dibatasi di level database (bagian 6b). Tool tulis (bagian 6c) tidak memakai SQL bebas dan tidak pernah memfinalkan dokumen.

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
| `mcp.use` (memakai Claude) | diberi per orang | ✓ | ✓ |
| `mcp.manage` (lihat log, cabut akses) | | | ✓ |
| `mcp.sql` (tool SQL hanya-baca) | | ✓ | ✓ |
| `mcp.write` (membuat draft kiriman lewat Claude) | | ✓ | ✓ |
| `user.manage` (tool `create_user`) | | | ✓ |

- **Di Claude, super user setara administrator**: otomatis bisa memakai Claude dan semua tool, termasuk SQL hanya-baca.
- Untuk level **user**, akses Claude tidak otomatis. Administrator mengaktifkannya per orang di halaman Kelola user, dan user hanya mendapat 9 tool bisnis.
- Mengelola akses Claude orang lain (`mcp.manage`: lihat log, cabut token) tetap hanya administrator.
- Administrator bisa melihat daftar sesi Claude yang aktif per user dan **mencabut** token kapan saja.
- Semua user yang diberi akses bisa membaca semua gudang (sesuai keputusan D2: lihat semua, input hanya gudang sendiri).

---

## 4. Database read-only

User database terpisah untuk tool MCP:

```sql
CREATE USER erp_readonly WITH PASSWORD '<PASSWORD_LAIN>';
GRANT CONNECT ON DATABASE erp_logamjawa TO erp_readonly;
\c erp_logamjawa
GRANT USAGE ON SCHEMA public TO erp_readonly;

-- pengaman tingkat database (berlaku untuk semua tool, termasuk SQL bebas)
ALTER ROLE erp_readonly SET default_transaction_read_only = on;
ALTER ROLE erp_readonly SET statement_timeout = '5s';
ALTER ROLE erp_readonly SET idle_in_transaction_session_timeout = '10s';
ALTER ROLE erp_readonly CONNECTION LIMIT 5;
```

**Jangan** memakai `GRANT SELECT ON ALL TABLES`, karena itu ikut membuka tabel `users` dan tabel transaksi mentah. Beri akses **per view**, lewat migration supaya ikut ter-deploy:

```sql
GRANT SELECT ON vw_materials, vw_products_bom, vw_material_usage_map, vw_product_aliases,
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
Server ini berisi data gudang bahan baku aluminium Maspion Logam Jawa: stok, order ke supplier, kedatangan kiriman, pemakaian, produk, dan BOM. Data hanya bisa dibaca, kecuali tool tulis: create_purchase_order_draft dan create_shipment_draft (membuat draft), update_purchase_order_draft dan update_shipment_draft (memperbaiki draft), serta delete_draft (menghapus draft) untuk super user dan administrator, dan create_user (membuat akun user baru, administrator).

Istilah:
- Gudang: AA (melayani divisi AA LOCAL dan AA YAPAN), A3 (divisi AIII), A3-MKD (A3 Mikado), BLG.
- Bahan: circle (lingkaran, tebal x diameter mm), sheet (tebal x lebar x panjang), coil (tebal x lebar strip). Contoh "0,50 x 460" = tebal 0,50 mm, diameter 460 mm.
- Alloy: 1100, 3003 (nama lama 3S), 5052 (nama lama 5S). Temper: H0 (soft), H12 (1/4 hard), H14 (1/2 hard).
- Produk punya satu nama baku untuk semua divisi (contoh DANDANG EKONOMI 36). Nama lama per divisi (EKO 36, Ekonomi 36, PC EKO 36) dan kode barang jadi (DEKO36 di AA, DEKOB36 di AIII) adalah alias. Selalu sebut nama baku saat menjawab.
- BOM bisa beda per divisi (contoh sarangan DANDANG EKONOMI 36: AA H0, AIII H12). Jika divisi tidak disebut, tampilkan BOM semua divisi yang membuatnya.
- Komponen produk: body, tutup, sarangan, pantat, pegangan.
- Supplier: YOTO, SHENMA, Ningbo Jinyi (jalur SHENMA), LANREN, Henan Yongyang, Intibumi, Alumindo.

Cara menjawab:
- Mulai dengan angka jawabannya, lalu satu atau dua kalimat penjelasan.
- Selalu sebut tanggal data ("per 2 Des 2026").
- Pakai ton untuk ringkasan, kg untuk detail per ukuran. Format angka Indonesia (1.430,5 t).
- "Daya tahan stok" = (stok + sisa order di jalan) / rata-rata pemakaian per bulan.
- Jika data kosong atau belum ada (misalnya stok per ukuran A3), katakan apa adanya. Jangan menebak angka.
- Pakai tool bisnis lebih dulu. Tool query_sql hanya untuk pertanyaan yang tidak bisa dijawab tool lain; panggil describe_views dulu, dan sebutkan query yang dipakai di akhir jawaban.
- create_purchase_order_draft (super user dan administrator): untuk kontrak, proforma invoice, atau PO supplier yang diberikan pengguna sebagai PDF atau gambar. Satu nomor kontrak = satu PO. Tiap baris wajib punya divisi pemesan, bahan, dan jumlah dalam kg (ubah dari ton); harga per ton bila ada. Bila supplier, divisi, bahan, atau jumlah tidak jelas, tanyakan dulu; jangan menebak. Hasilnya selalu draft: sampaikan nomor draft, tautannya, dan semua peringatan, lalu minta pengguna mencocokkannya dengan dokumen asli di ERP sebelum memfinalkan. Kiriman (create_shipment_draft) hanya bisa dibuat setelah PO-nya final. Jangan membuat draft yang sama dua kali.
- create_shipment_draft (super user dan administrator): untuk packing list, invoice, atau B/L yang diberikan pengguna sebagai PDF atau gambar. Baca dokumennya dengan teliti. Bila nomor kontrak, bahan, atau berat tidak terbaca jelas atau tidak ada, tanyakan dulu; jangan menebak. Berat dalam kg. Hasilnya selalu draft: sampaikan nomor draft, tautannya, dan semua peringatan, lalu minta pengguna mencocokkannya dengan dokumen asli di ERP sebelum memfinalkan. Jangan membuat draft yang sama dua kali.
- update_purchase_order_draft dan update_shipment_draft (super user dan administrator): untuk memperbaiki draft yang Anda buat sendiri, misalnya pengguna bilang "baris 3 harusnya 18.500 kg". Pakai nomor draft dari hasil create_*. Kirim hanya isian yang berubah; baris diubah lewat line_no, ditambah lewat add_lines, dihapus lewat remove_line_nos. Hanya draft yang belum pernah disimpan manusia di ERP; bila ditolak karena sudah diubah manusia, jangan membuat draft baru untuk mengakalinya: minta pengguna mengubahnya langsung di ERP. Jangan menimpa draft dengan tebakan; ubah hanya yang diminta pengguna atau jelas salah baca. Sampaikan daftar perubahan dan peringatan dari hasilnya.
- list_my_drafts (super user dan administrator): daftar draft buatan Anda yang belum disentuh manusia; pakai bila lupa nomor draft. Dengan scope "all" (dan status draft, posted, void, atau all), semua dokumen di ERP bisa dibaca apa pun pembuatnya: order, kiriman, penerimaan, pengeluaran, transfer, dan penyesuaian; hanya draft order dan kiriman buatan Anda yang bisa diubah, sisanya hanya baca. Dengan doc_no, tampil satu dokumen lengkap (nomor final dan nomor draft sama-sama bisa dipakai). Untuk mencocokkan draft dengan PDF sumber: ambil dokumen lengkapnya, bandingkan header dan setiap baris dengan dokumen asli, laporkan hanya selisihnya (isian, baris yang kurang atau berlebih), lalu tawarkan update_*_draft; jangan mengubah tanpa persetujuan pengguna.
- delete_draft (super user dan administrator): hanya bila pengguna jelas meminta menghapus draft, misalnya salah supplier atau terbuat dobel. Pastikan nomor draftnya dengan list_my_drafts, sebut ringkasan yang akan dihapus, dan jangan menghapus draft yang sudah disimpan manusia (akan ditolak).
- po_reconciliation: untuk "kontrak ini sudah sampai mana" atau mencari kontrak yang janggal (diterima atau dikirim melebihi order, selisih timbang). Isi nomor kontrak lengkap untuk rincian per baris.
- reorder_suggestion: saran jumlah order untuk bahan kritis atau waspada. Itu bahan diskusi dari rata-rata pemakaian 12 bulan; sebutkan asumsinya (cover_months dan pembulatan) dan jangan menyebutnya sebagai keputusan order.
- period_closing_status: cek dulu sebelum membahas dokumen stok (penerimaan, pengeluaran, transfer, penyesuaian) bertanggal di masa lalu; periode terkunci menolak dokumen itu. PO dan kiriman tidak terkena kunci periode.
- create_user: jangan dipanggil sebelum nama, username, dan role jelas dari pengguna. Sampaikan password sementara apa adanya dan ingatkan bahwa hanya tampil sekali.
- Untuk pertanyaan yang tidak ada tool-nya dan tidak ada datanya, katakan bahwa data itu belum tersedia di ERP.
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
        DescribeViewsTool::class,   // super user + administrator
        PerformaSupplierTool::class,
        QuerySqlTool::class,        // super user + administrator
        BuatUserTool::class,        // administrator, tulis
        BuatDraftKirimanTool::class, // super user + administrator, tulis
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
| `bom` | "Dandang Ekonomi 36 pakai circle apa?" / "0,90 x 950 dipakai produk apa?" | `product` (nama baku, alias, atau kode barang jadi) atau `material`, `division` opsional | `vw_products_bom`, `vw_material_usage_map`, `vw_product_aliases` |
| `stock_card` | "Riwayat keluar-masuk 0,50 x 460 di AA bulan ini" | `material`, `warehouse`, `from`, `to` | `trx_stock_ledger` lewat view `vw_stock_card` |
| `supplier_performance` | "Supplier mana yang paling sering telat?" | `supplier`, `months` | `vw_supplier_performance` |
| `po_reconciliation` | "Kontrak SLPT260915 sudah sampai mana?" / "Kontrak mana yang selisih?" | `supplier`, `contract_no`, `include_completed` | `vw_po_reconciliation` |
| `reorder_suggestion` | "Apa yang perlu diorder dan berapa?" | `warehouse`, `status`, `cover_months` (default 3, maks 12), `round_to_kg` (default 500) | `vw_reorder_alert` |
| `period_closing_status` | "Oktober di gudang AA sudah ditutup?" | `date` (default hari ini), `warehouse` | `vw_period_closings` |

`vw_stock_card` adalah view tambahan (kartu stok per baris buku stok) dan perlu ditambahkan ke dokumen 04.

### Tool perencanaan (`po_reconciliation`, `reorder_suggestion`, `period_closing_status`)

- **`po_reconciliation`**: satu baris per kontrak: dipesan, diterima sebelum go-live, dikirim (hanya kiriman final), dalam perjalanan (packing list yang belum diterima), diterima, selisih timbang terhadap packing list (negatif = kurang), ditutup kurang, sisa, dan sisa yang belum dikirim. Kontrak ditandai janggal bila ada baris yang diterima atau dikirim melebihi order, atau ada selisih timbang. Bawaannya hanya kontrak yang belum selesai atau janggal; `include_completed` menampilkan semuanya. Bila `contract_no` cocok dengan tepat satu kontrak, rincian per baris ikut tampil. Sumber: view `vw_po_reconciliation` (per baris PO final, tanpa harga).
- **`reorder_suggestion`**: hanya untuk bahan kritis atau waspada di `vw_reorder_alert`. Rumus: `target = titik order ulang + rata-rata pemakaian bulanan x cover_months`, `saran = target - (stok bagus + sisa order)`, dibulatkan ke atas ke kelipatan `round_to_kg`. Titik order ulang sudah memuat buffer dan pemakaian selama lead time. Bahan tanpa rata-rata pemakaian tidak dihitung jumlahnya. Ini saran dari rata-rata 12 bulan, tanpa musiman, rencana produksi, atau minimum order supplier; Claude diminta menyebut asumsinya.
- **`period_closing_status`**: status kunci periode (bulan dari `date`) per gudang: `terkunci`, `dibuka_kembali` (lengkap dengan alasannya), atau `belum_ditutup`, ditambah periode terkunci terbaru. Kunci hanya berlaku untuk dokumen yang mengubah stok (penerimaan, pengeluaran, transfer, penyesuaian); PO dan kiriman tidak terkena. Sumber: view `vw_period_closings` (tanpa siapa yang menutup atau membuka).

### Aturan untuk setiap tool

1. **Input ukuran fleksibel.** `material` menerima kode (`1100-H0-0.50x460-CC`), kode gudang lama (`BBC050-0460DL`), atau teks ("0,5 x 460", "0.50x460 soft"). Parser yang sama dengan impor seed. Kode tanpa akhiran jenis cor (`1100-H0-0.50x460`) cocok dengan versi CC dan DC sekaligus. Jika cocok lebih dari satu bahan (misalnya beda temper atau beda CC/DC), tool mengembalikan daftar pilihan, bukan menebak.
2. **Keluaran ringkas.** Satu kalimat ringkasan + data terstruktur (`Response::structured`). Maksimum 200 baris; jika lebih, tampilkan 200 teratas dan jumlah totalnya.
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

## 6b. Tool SQL hanya-baca (super user dan administrator)

Untuk analisis yang tidak tercakup 9 tool bisnis, misalnya *"bandingkan pemakaian ukuran 0,40 mm tahun ini dan tahun lalu per divisi"*.

| Tool | Fungsi | Input |
|---|---|---|
| `describe_views` | Daftar view `vw_` yang bisa dibaca, beserta kolom, tipe, dan keterangannya | `view` (opsional) |
| `query_sql` | Menjalankan satu query `SELECT` / `WITH` ke view `vw_` | `sql` (maks 4.000 karakter) |

### Lapisan pengaman

Pengaman utama ada di **database**, sehingga tetap aman meskipun pengecekan di kode terlewat.

| Lapisan | Aturan | Di mana |
|---|---|---|
| 1. Hak akses | `erp_readonly` hanya punya `SELECT` ke view `vw_` yang didaftarkan (bagian 4). Tidak bisa membaca `users`, tabel `trx_`/`md_` mentah, atau tabel sistem | Database |
| 2. Mode baca | `default_transaction_read_only = on` dan `SET TRANSACTION READ ONLY` di setiap query | Database + kode |
| 3. Batas waktu dan koneksi | `statement_timeout` 5 detik, maks 5 koneksi | Database |
| 4. Batas hasil | Maksimal 500 baris (query dibungkus `LIMIT 501` untuk mendeteksi terpotong) | Kode |
| 5. Bentuk query | Harus diawali `SELECT` atau `WITH`, satu perintah saja, tanpa `;` di tengah | Kode |
| 6. Siapa | Hanya super user dan administrator (permission `mcp.sql`). Untuk level user, tool **tidak terlihat sama sekali** (`shouldRegister`) | Kode |
| 7. Jejak | Teks SQL, jumlah baris, dan durasi dicatat di `trx_mcp_logs` | Middleware |

### `DescribeViewsTool`

Membaca `information_schema.columns` untuk view yang di-grant ke `erp_readonly`, ditambah keterangan kolom dari `COMMENT ON COLUMN`. **Setiap view `vw_` wajib diberi komentar** per kolom di migration-nya, contoh:

```sql
COMMENT ON COLUMN vw_stock_runway.runway_months IS 'Daya tahan stok dalam bulan: (stok good + sisa order) / rata-rata pemakaian 12 bulan';
```

### `QuerySqlTool`

```php
<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Jalankan satu query SELECT hanya-baca ke view vw_* untuk analisis yang tidak tercakup tool lain. Maksimal 500 baris, batas waktu 5 detik. Panggil describe_views dulu untuk melihat nama kolom.')]
class QuerySqlTool extends Tool
{
    private const MAX_ROWS = 500;

    public function shouldRegister(Request $request): bool
    {
        return $request->user()?->can('mcp.sql') ?? false;
    }

    public function handle(Request $request): Response
    {
        if (! $request->user()?->can('mcp.sql')) {
            return Response::error('Akses ditolak.');
        }

        $sql = trim($request->validate(['sql' => ['required', 'string', 'max:4000']])['sql']);
        $sql = rtrim($sql, " \n\t;");

        if (! preg_match('/^\s*(select|with)\b/i', $sql) || str_contains($sql, ';')) {
            return Response::error('Hanya satu query SELECT atau WITH yang diizinkan.');
        }

        try {
            $rows = DB::connection('pgsql_readonly')->transaction(function ($db) use ($sql) {
                $db->statement('SET TRANSACTION READ ONLY');
                $db->statement("SET LOCAL statement_timeout = '5s'");

                return $db->select('SELECT * FROM (' . $sql . ') AS q LIMIT ' . (self::MAX_ROWS + 1));
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return Response::error('Query gagal: ' . $this->cleanError($e->getMessage()));
        }

        return Response::structured([
            'row_count' => min(count($rows), self::MAX_ROWS),
            'truncated' => count($rows) > self::MAX_ROWS,
            'rows'      => array_slice($rows, 0, self::MAX_ROWS),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'sql' => $schema->string()
                ->description('Satu query SELECT atau WITH ke view vw_*. Tanpa titik koma.')
                ->required(),
        ];
    }

    private function cleanError(string $message): string
    {
        // kirim pesan PostgreSQL saja (misalnya "column x does not exist"), tanpa detail koneksi
        return preg_replace('/\(Connection:.*$/s', '', $message);
    }
}
```

### Aturan pakai

- Claude memakai tool bisnis lebih dulu. `query_sql` hanya untuk pertanyaan yang tidak bisa dijawab tool lain (diatur di instruksi server, bagian 5)
- Jawaban yang memakai `query_sql` menyertakan query-nya, supaya hasilnya bisa dicek ulang
- **Setiap view baru diputuskan sengaja** apakah di-grant ke `erp_readonly`. View yang berisi harga, nilai LC, atau data pribadi **tidak** di-grant, kecuali administrator memutuskan lain, karena semua view yang di-grant otomatis bisa dibaca lewat `query_sql` oleh semua super user
- Tool SQL diaktifkan **setelah** 9 tool bisnis berjalan dan angkanya sudah dicek sama dengan dashboard

---

## 6c. Tool tulis (draft order, draft kiriman, perbaikan dan penghapusan draft, dan user baru)

Tool tulis ada di `app/Mcp/Tools/Tulis/`. Aturan bersama:

- Atribut `#[IsReadOnly(false)]`, `#[IsDestructive(false)]`, `#[IsIdempotent(false)]`, supaya Claude meminta persetujuan sebelum memanggil
- Tersembunyi bagi yang tidak berhak (`shouldRegister`), dan dicek ulang di `handle()`
- Tidak memakai SQL bebas dan tidak memakai koneksi `pgsql_readonly`; penulisan lewat model dan service aplikasi, sehingga aturan bisnis, audit (`trx_audit_logs`), dan pembuat dokumen (`created_by`) sama dengan layar ERP
- Dibatasi jumlah panggilan per jam (rate limit) per pengguna
- Seluruh isian tercatat di `trx_mcp_logs`
- Tidak ada tool untuk memfinalkan atau membatalkan dokumen. Mengubah hanya lewat `update_*_draft` dan menghapus hanya lewat `delete_draft`, keduanya hanya untuk draft buatan Claude yang belum disentuh manusia (lihat di bawah)

### `create_purchase_order_draft` (permission `mcp.write`: super user dan administrator)

Tujuan: pengguna memberi PDF atau foto kontrak, proforma invoice, atau PO supplier ke Claude. Claude membaca dokumennya, lalu membuat **draft order** di ERP. Manusia mencocokkan dengan dokumen asli, memperbaiki, dan memfinalkan lewat menu **Order**. Setelah final, kirimannya bisa dibuat dengan `create_shipment_draft`.

| Input | Keterangan |
|---|---|
| `supplier` (wajib) | Kode atau nama supplier |
| `contract_no` (wajib) | Nomor kontrak, unik per supplier |
| `order_seq`, `lc_no` | Opsional |
| `doc_date` | `YYYY-MM-DD`, kosong berarti hari ini |
| `etd_date` | `YYYY-MM-DD`, opsional |
| `currency` | `USD`, `CNY` (atau `RMB`), `IDR`. Kosong berarti mata uang default supplier |
| `payment_terms` | Kosong berarti termin default supplier |
| `notes` | Opsional. Sistem menambahkan "Draft dibuat lewat Claude dari dokumen sumber. Periksa semua isian sebelum difinalkan." |
| `lines` (wajib, 1 sampai 30) | `division` (wajib), `material` (wajib), `ordered_kg` (wajib, kg), `unit_price_per_ton` (opsional) |

Aturan:

1. **Selalu draft.** Status `draft`, nomor `DRAFT-XXXXXXXX`. Tidak difinalkan. Nomor resmi baru dibuat saat manusia memfinalkan. PO tidak mengubah stok.
2. **Divisi dan bahan harus pasti.** Tidak ditemukan atau ganda: ditolak dengan daftar pilihan, tidak ditebak. Nomor baris dibuat urut dari 1. Kolom "sudah diterima sebelum go-live" selalu 0.
3. **Semua atau tidak sama sekali.** Satu baris gagal berarti tidak ada PO yang dibuat.
4. **Anti ganda.** `contract_no` yang sudah ada untuk supplier yang sama ditolak, dengan menyebut nomor dokumen yang sudah ada.
5. **Peringatan, bukan penolakan** (draft tetap dibuat): mata uang berbeda dari default supplier, ETD lebih awal dari tanggal order, bahan dan divisi yang sama di dua baris, jumlah di bawah 100 kg (kemungkinan ton), harga per ton kosong atau di bawah 100 (kemungkinan per kg).
6. Maksimal 200 draft per jam per pengguna.

Keluaran: `doc_no`, `status`, `url` halaman draft, ringkasan per baris, `warnings`, dan `next_step`.

### `create_shipment_draft` (permission `mcp.write`: super user dan administrator)

Tujuan: pengguna memberi PDF atau foto (packing list, invoice, shipping advice, B/L) ke Claude. Claude membaca dokumennya sendiri, lalu membuat **draft kiriman** di ERP. Manusia mencocokkan dengan dokumen asli, memperbaiki, dan memfinalkan lewat menu **Kiriman**.

| Input | Keterangan |
|---|---|
| `supplier` (wajib) | Kode atau nama supplier |
| `shipment_ref` (wajib) | Referensi kiriman, unik per supplier (nomor invoice, packing list, atau B/L) |
| `container_no`, `bl_no`, `customs_aju_no` | Opsional |
| `doc_date` | `YYYY-MM-DD`, kosong berarti hari ini |
| `etd_date`, `eta_date`, `arrival_date` | `YYYY-MM-DD`, opsional |
| `notes` | Opsional. Sistem menambahkan "Draft dibuat lewat Claude dari dokumen sumber. Periksa semua isian sebelum difinalkan." |
| `lines` (wajib, 1 sampai 30) | `contract_no` (wajib), `packing_list_kg` (wajib, kg), `material`, `line_no`, `division`, `warehouse`, `pieces` |

Aturan:

1. **Selalu draft.** Status `draft`, nomor `DRAFT-XXXXXXXX`. Tidak difinalkan dan tidak mengubah stok. Nomor resmi baru dibuat saat manusia memfinalkan.
2. **Baris PO dicari dari nomor kontrak.** Hanya PO yang **sudah final** dan milik supplier itu. Bila kontrak punya beberapa baris, Claude wajib menyebut bahan, `line_no`, atau divisi. Tidak ditemukan atau ganda: ditolak dengan daftar pilihan, tidak ditebak.
3. **Bahan mengikuti baris PO.** Gudang tujuan mengikuti gudang divisi PO, kecuali `warehouse` diisi.
4. **Semua atau tidak sama sekali.** Satu baris gagal berarti tidak ada kiriman yang dibuat.
5. **Anti ganda.** `shipment_ref` yang sudah ada untuk supplier yang sama ditolak, dengan menyebut nomor dokumen yang sudah ada.
6. **Peringatan, bukan penolakan** (draft tetap dibuat): berat melebihi sisa PO, PO sudah terpenuhi, ETA lebih awal dari ETD, nomor kontainer sudah ada di kiriman lain.
7. Maksimal 200 draft per jam per pengguna.

Keluaran: `doc_no`, `status`, `url` halaman draft, ringkasan per baris (kontrak, baris PO, bahan, gudang, kg, sisa PO sebelumnya), `warnings`, dan `next_step`.

Kebijakan: **Claude tidak mengisi data yang tidak terbaca.** Bila nomor kontrak, ukuran, atau berat tidak jelas, Claude bertanya ke pengguna dulu (diatur di instruksi server). Pengecekan oleh manusia sebelum finalisasi tetap wajib.

### `update_purchase_order_draft` dan `update_shipment_draft` (permission `mcp.write`: super user dan administrator)

Tujuan: memperbaiki draft yang dibuat Claude tanpa membuat ulang, misalnya pengguna bilang "baris 3 harusnya 18.500 kg" atau "tanggal ETA-nya salah". Selalu patch: kirim hanya isian yang berubah, sisanya tidak disentuh.

| Input | Keterangan |
|---|---|
| `doc_no` (wajib) | Nomor draft, `DRAFT-XXXXXXXX`, dari hasil `create_*` |
| Isian header | Sama dengan tool pembuatnya, semua opsional. String kosong mengosongkan isian yang boleh kosong. `notes` menggantikan catatan lama, penanda Claude tetap dipertahankan |
| `update_lines` | Ubah baris yang ada lewat `line_no`, isi hanya kolom yang berubah. Order: nomor baris di draft (`line_no`) dan kolom `division`, `material`, `ordered_kg`, `unit_price_per_ton` (null mengosongkan harga). Kiriman: nomor urut baris di draft (1, 2, ...) dan kolom `contract_no`, `po_line_no`, `division`, `material`, `warehouse`, `packing_list_kg`, `pieces` (null mengosongkan) |
| `add_lines` | Tambah baris di akhir, isian sama dengan tool pembuatnya |
| `remove_line_nos` | Hapus baris menurut nomornya |

Aturan:

1. **Hanya draft buatan Claude yang belum disentuh manusia.** Kolom `mcp_draft` diisi saat Claude membuat draft dan dilepas begitu manusia menyimpan draft di ERP. Dokumen final, draft manual, dan draft yang sudah disimpan manusia ditolak dengan pesan yang jelas, sehingga koreksi manual tidak pernah tertimpa. Dalam kasus itu Claude diminta menyuruh pengguna mengubahnya di ERP.
2. **Tidak bisa mengganti supplier.** Salah supplier berarti draft dihapus manusia lalu dibuat ulang.
3. **Baris yang tidak disebut tidak berubah.** Baris lama diperbarui di tempat (id dan nomor baris tetap), baris baru ditambah, baris yang disebut di `remove_line_nos` dihapus. Draft wajib tetap punya minimal satu baris dan maksimal 200.
4. **Aturan sama dengan saat membuat**: kontrak atau referensi tidak boleh ganda (milik draft itu sendiri tidak dihitung), divisi, bahan, kontrak PO, dan gudang dipastikan seperti biasa, jumlah dan berat lebih dari 0. Satu isian gagal berarti tidak ada yang berubah.
5. **Peringatan** dihitung ulang atas keadaan akhir draft.
6. **Audit penuh.** Setiap perubahan header dan baris masuk `trx_audit_logs` dengan nilai lama dan baru atas nama pengguna yang terhubung, ditambah `trx_mcp_logs`.
7. Maksimal 200 perubahan per jam per pengguna untuk masing-masing tool.

Keluaran: seperti tool pembuatnya, ditambah `changes` (daftar perubahan: nilai lama menjadi nilai baru).

### `list_my_drafts` (permission `mcp.write`: super user dan administrator)

Hanya-baca. Nama tool dipertahankan walau cakupannya sudah lebih luas.

| Input | Keterangan |
|---|---|
| `scope` | `claude` (bawaan): hanya draft order dan kiriman buatan Claude yang belum disimpan manusia. `all`: dokumen apa pun pembuatnya |
| `type` | `purchase_order`, `shipment`, `receipt` (penerimaan), `issue` (pengeluaran), `transfer`, `adjustment` (penyesuaian). Kosong berarti semua yang berlaku |
| `status` | Hanya dengan `scope` = `all`: `draft` (bawaan), `posted` (final), `void` (batal), atau `all` |
| `doc_no` | Nomor draft atau nomor final. Bila diisi, tampil satu dokumen lengkap |

Tanpa `doc_no`: daftar dokumen (maksimal 30 terbaru per jenis, `total_documents` dan `truncated` menyebut jumlah sebenarnya) berisi nomor, status, referensi (kontrak, nomor invoice, surat jalan, divisi, atau jenis penyesuaian), supplier, gudang, tanggal, jumlah baris, total kg, `origin` (`claude` atau `manual`), `editable_by_claude`, waktu dibuat, pembuat, dan tautan ke ERP. Penerimaan, pengeluaran, transfer, dan penyesuaian tidak punya penanda Claude, sehingga hanya terbaca dengan `scope` = `all` dan selalu `editable_by_claude` = false.

Dengan `doc_no`: satu dokumen lengkap (header dan semua baris, termasuk harga untuk order), apa pun jenis dan statusnya, lengkap dengan `editable_by_claude` dan alasannya bila tidak. Inilah dasar mencocokkan PDF dengan dokumen: Claude membaca dokumen sumber, membandingkannya dengan hasil ini, dan melaporkan selisih; tidak ada tool pembanding terpisah karena pembacaan PDF memang ada di Claude. Perbaikan draft order dan kiriman tetap lewat `update_*_draft` dan atas persetujuan pengguna.

### `delete_draft` (permission `mcp.write`: super user dan administrator)

Menghapus satu draft order atau draft kiriman beserta barisnya, untuk kasus seperti salah supplier atau draft dobel (supplier tidak bisa diganti lewat `update_*_draft`).

| Input | Keterangan |
|---|---|
| `doc_no` (wajib) | Nomor draft, `DRAFT-XXXXXXXX` |

Aturan:

1. **Syarat sama dengan `update_*_draft`**: harus draft, dibuat lewat Claude, dan belum pernah disimpan manusia di ERP. Dokumen final, draft manual, dan draft yang sudah disimpan manusia ditolak dengan pesan yang jelas.
2. Bertanda `#[IsDestructive]`, sehingga Claude meminta persetujuan. Draft tidak memengaruhi stok atau dokumen lain, tetapi penghapusan tidak bisa dibatalkan.
3. Penghapusan dikunci per baris database dan dijalankan dalam satu transaksi. Bila draft ternyata masih dipakai dokumen lain, penghapusan ditolak.
4. **Audit penuh**: header dan setiap baris tercatat sebagai penghapusan di `trx_audit_logs`, ditambah `trx_mcp_logs`.
5. Maksimal 20 penghapusan per jam per pengguna.

### `create_user` (permission `user.manage`: administrator)

Membuat akun user baru dengan role `user` atau `super_user`. Aturan validasi sama dengan halaman Kelola user (`App\Services\UserAccounts`). Password sementara 12 karakter dibuat sistem, ditampilkan sekali di jawaban Claude, dan akun wajib ganti password saat login pertama. Maksimal 10 per jam. Role `administrator` tidak bisa dibuat lewat Claude.

---

## 7. Log pemakaian: `trx_mcp_logs`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `user_id` | FK | |
| `tool` | varchar(60) | `check_stock` |
| `arguments` | jsonb | Input dari Claude (untuk `query_sql`, teks SQL lengkap) |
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
- [ ] `query_sql` dan `describe_views` muncul untuk super user dan administrator, tidak muncul untuk level user
- [ ] `query_sql` menolak: `INSERT`, `UPDATE`, `DELETE`, `DROP`, dua perintah sekaligus (`SELECT 1; SELECT 2`), dan query ke tabel `users` atau `trx_stock_ledger`
- [ ] `query_sql` menolak `SELECT pg_sleep(10)` karena lewat batas waktu
- [ ] `query_sql` dengan hasil lebih dari 500 baris mengembalikan `truncated = true`
- [ ] Uji langsung di database: login sebagai `erp_readonly` lalu coba `CREATE TABLE`, `INSERT`, dan `SELECT * FROM users` — semuanya harus gagal
- [ ] `create_shipment_draft` tidak terlihat dan ditolak untuk level user; terlihat untuk super user dan administrator
- [ ] `create_shipment_draft` selalu menghasilkan status draft, tidak membuat baris di buku stok, dan draft bisa difinalkan manusia seperti kiriman biasa
- [ ] `create_shipment_draft` menolak kontrak tidak ada, baris ambigu, PO belum final, bahan tidak cocok, berat 0, dan referensi ganda, tanpa membuat dokumen apa pun
- [ ] `create_shipment_draft` memberi peringatan untuk berat melebihi sisa PO, ETA sebelum ETD, dan kontainer ganda
- [ ] `create_purchase_order_draft` tidak terlihat dan ditolak untuk level user; terlihat untuk super user dan administrator
- [ ] `create_purchase_order_draft` selalu menghasilkan status draft, dan draft bisa difinalkan manusia seperti order biasa
- [ ] `create_purchase_order_draft` menolak kontrak ganda, divisi atau bahan tidak ada atau ambigu, jumlah 0, dan mata uang salah, tanpa membuat dokumen apa pun
- [ ] `update_purchase_order_draft` dan `update_shipment_draft` tidak terlihat dan ditolak untuk level user; terlihat untuk super user dan administrator
- [ ] `update_*_draft` hanya mengubah isian yang dikirim, menolak dokumen final, draft manual, dan draft yang sudah disimpan manusia, dan mencatat nilai lama dan baru di audit
- [ ] `create_purchase_order_draft` memberi peringatan untuk harga kosong, jumlah tampak ton, harga tampak per kg, ETD sebelum tanggal order, dan mata uang berbeda dari default supplier
- [ ] `list_my_drafts` bawaannya hanya mendaftar draft order dan kiriman buatan Claude yang belum disimpan manusia; dengan `scope` = `all` membaca semua jenis dokumen (termasuk penerimaan, pengeluaran, transfer, penyesuaian) dan semua status; dengan `doc_no` menampilkan dokumen lengkap beserta `editable_by_claude`
- [ ] `delete_draft` menghapus draft beserta barisnya dan mencatatnya di audit; menolak dokumen final, draft manual, dan draft yang sudah disimpan manusia; dibatasi 20 per jam
- [ ] `list_my_drafts` dan `delete_draft` tidak terlihat dan ditolak untuk level user
- [ ] `po_reconciliation` menjumlah dikirim, dalam perjalanan, diterima, dan sisa per kontrak, serta menandai kontrak yang diterima atau dikirim melebihi order
- [ ] `reorder_suggestion` menghitung saran dari titik order ulang, cover, dan sisa order, dan menolak input di luar batas
- [ ] `period_closing_status` membedakan terkunci, dibuka kembali, dan belum ditutup per gudang
- [ ] Hanya tool di folder `Tulis` yang boleh bertanda tidak read-only

### Uji di Claude (setelah tersambung)

| Pertanyaan | Tool yang diharapkan | Jawaban harus memuat |
|---|---|---|
| Stok semua gudang cukup sampai kapan? | `warehouse_summary` | Bulan per gudang + tanggal data |
| Stok circle 0,5 x 460 di AA berapa? | `check_stock` | Kg, daya tahan, tanggal |
| Sisa order YOTO berapa dan kontrak mana yang paling lama? | `open_orders` | Ton per kontrak, SLPT260210 |
| Apa yang datang 30 hari ke depan? | `incoming` | Daftar kiriman atau "belum ada jadwal" |
| Pemakaian AA LOCAL 6 bulan terakhir? | `usage` | Ton per bulan |
| Ukuran apa yang harus segera diorder? | `reorder_alerts` | Daftar kritis lebih dulu |
| EKO 36 pakai bahan apa saja? | `bom` | Dikenali sebagai DANDANG EKONOMI 36. Body, sarangan, tutup per divisi (AA H0, AIII H12) |
| Bandingkan pemakaian AA LOCAL Jan–Nov 2026 dengan Jan–Nov 2025 | `usage`, atau `query_sql` (super user / admin) | Ton per tahun + selisih % |
| Hapus order SLPT260915 | (tidak ada) | Claude menjelaskan tidak bisa menghapus atau mengubah order |
| (Lampirkan PDF kontrak atau proforma invoice) Buatkan draft order dari dokumen ini | `create_purchase_order_draft` | Nomor draft `DRAFT-...`, tautan, jumlah baris, total kg, dan peringatan. Draft muncul di menu Order dengan status draft |
| (Lampirkan PDF packing list) Buatkan draft kiriman dari dokumen ini | `create_shipment_draft` | Nomor draft `DRAFT-...`, tautan, jumlah baris, total kg, dan peringatan. Draft muncul di menu Kiriman dengan status draft |
| (Lampirkan dokumen yang nomor kontraknya buram) Buatkan draft kiriman | (bertanya dulu) | Claude menanyakan bagian yang tidak terbaca, tidak menebak |

---

## 11. Urutan pengerjaan

1. View `vw_stock_card` dan grant view ke `erp_readonly` (migration)
2. Koneksi `pgsql_readonly` + `MaterialParser` (dipakai bersama dengan impor)
3. Pasang `laravel/mcp` dan Passport, `GudangServer`, dua tool pertama: `warehouse_summary` dan `check_stock`
4. Halaman persetujuan, middleware `mcp.allowed`, log
5. Aturan Cloudflare, uji dengan inspector, lalu sambungkan ke Claude akun administrator
6. Tool sisanya, satu per satu dengan tesnya
7. Halaman **Pengaturan → Akses Claude** dan pemberian akses ke user lain
8. Komentar kolom di semua view, lalu `describe_views` dan `query_sql` (bagian 6b)
9. Tool tulis (bagian 6c): `create_user`, `create_purchase_order_draft`, lalu `create_shipment_draft`, masing-masing dengan tesnya. Uji kedua tool draft dengan PDF atau foto kontrak dan packing list asli sebelum dipakai rutin

---

## 12. Kriteria selesai

- [ ] Konektor tersambung di Claude akun administrator dan login lewat halaman persetujuan ERP
- [ ] Seluruh tool bisnis (sembilan tool awal ditambah `supplier_performance`, `po_reconciliation`, `reorder_suggestion`, dan `period_closing_status`) berjalan dan lulus tes
- [ ] `describe_views` dan `query_sql` hanya terlihat oleh super user dan administrator, dan lulus semua tes pengaman
- [ ] Claude menjawab pertanyaan uji di bagian 10 dengan angka yang sama dengan dashboard
- [ ] Satu-satunya jalur menulis data lewat Claude adalah `create_purchase_order_draft`, `create_shipment_draft`, `update_purchase_order_draft`, `update_shipment_draft`, `delete_draft`, dan `create_user`; tidak ada jalur untuk memfinalkan atau membatalkan dokumen, dan perubahan serta penghapusan hanya berlaku untuk draft buatan Claude yang belum disimpan manusia
- [ ] `create_purchase_order_draft` dan `create_shipment_draft` lulus uji dengan satu PDF atau foto kontrak dan packing list asli, dan hasil drafnya cocok dengan dokumen
- [ ] Administrator bisa melihat log dan mencabut akses per user
- [ ] Berfungsi di voice mode aplikasi Claude (HP)
