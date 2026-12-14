# 03 · Master Data

Spesifikasi master data phase 1 ERP Gudang Bahan Maspion Logam Jawa. Semua tabel di sini memakai awalan `md_`.

Dokumen terkait: **01_AUTH_USER_LOGIN.md** (user dan hak akses), **02_UI_DESIGN_RULES.md** (tampilan).

> **Revisi 3 Desember 2026: produk lintas divisi.** Produk tidak lagi dimiliki satu divisi. Satu barang jadi punya satu nama baku (contoh DANDANG EKONOMI 36), BOM dipisah per divisi, dan nama lama disimpan sebagai alias. Perubahan ada di bagian 1, 2, 4.8–4.10, 6, 7, 8, dan 9.
>
> **Untuk aplikasi yang seeder-nya sudah jalan**, buat migration baru (jangan ubah migration lama):
> 1. Buat tabel `md_product_divisions` dan `md_product_aliases`
> 2. Tambah `division_id` dan `name_status` ke tabel terkait, isi `md_product_components.division_id` dari `md_products.division_id` yang lama
> 3. Hapus kolom `md_products.division_id`
> 4. Kosongkan data produk, BOM, dan alias, lalu jalankan ulang seeder produk dari `seed/02b`, `02d`, `02e`
>
> Tabel transaksi tidak berubah, karena transaksi pemakaian mencatat bahan, bukan produk.

---

## 1. Daftar master data

| No | Tabel | Isi | Contoh |
|---|---|---|---|
| 1 | `md_warehouses` | Gudang fisik | AA, A3, A3-MKD, BLG |
| 2 | `md_divisions` | Divisi pemakai / pemesan | AA LOCAL, AA YAPAN, AIII, BLG |
| 3 | `md_suppliers` | Pemasok bahan | YOTO, SHENMA, Ningbo Jinyi, LANREN, INTIBUMI |
| 4 | `md_alloys` | Paduan aluminium | 1100, 3003, 5052 |
| 5 | `md_tempers` | Kekerasan bahan | H0, H12, H14 |
| 6 | `md_materials` | **Bahan baku**: circle, coil, sheet, rectangle | CC 0,50 × 460 · 1100 H0 |
| 7 | `md_material_stock_params` | Parameter stok per bahan per gudang | buffer, kelas fast/slow |
| 8 | `md_machines` | Mesin / pos pemakaian | Press, Pounch, Teko, Spinning |
| 9 | `md_product_categories` | Kelompok produk jadi | Panci, Tutup, Sarangan, Teko, Dandang |
| 10 | `md_products` | **Barang jadi**, satu nama baku untuk semua divisi | DANDANG EKONOMI 36, PANCI TD 16 |
| 11 | `md_product_divisions` | Divisi mana saja yang membuat produk itu | DANDANG EKONOMI 36 → AA LOCAL, AIII |
| 12 | `md_product_components` | **BOM per divisi**: bahan per komponen | DANDANG EKONOMI 36 · AIII · sarangan → 0,60 × 385 H12 |
| 13 | `md_product_aliases` | Nama lama dan kode barang jadi per divisi | EKO 36, Ekonomi 36, DEKO36, DEKOB36 |

Urutan pengisian: 1 → 2 → … → 10 → 11 → 12 → 13 (tabel belakang bergantung pada tabel depan).

---

## 2. Hubungan antar tabel

```
md_warehouses 1───* md_divisions
md_warehouses 1───* md_material_stock_params *───1 md_materials
md_alloys     1───* md_materials *───1 md_tempers
md_suppliers  ─────(dipakai di trx_purchase_orders)
md_product_categories 1───* md_products
md_products   1───* md_product_divisions *───1 md_divisions
md_products   1───* md_product_components *───1 md_materials
                    (md_product_components juga *───1 md_divisions)
md_products   1───* md_product_aliases
md_machines   ─────(dipakai di trx_issues / pemakaian)
```

Catatan penting dari data gudang yang ada:

- **Satu gudang bisa melayani beberapa divisi.** Gudang AA melayani AA LOCAL dan AA YAPAN.
- **Satu ukuran circle bisa dipakai banyak produk**, misalnya 0,35 × 195 untuk Loyang 14 dan Sar Santan 14.
- **Satu produk bisa butuh beberapa circle**: body, tutup, sarangan, pantat teko.
- **Satu produk bisa dibuat beberapa divisi dengan nama berbeda.** "PC EKO 36 / SAR EKO 36 / TUTUP EKO 36" (AA LOCAL) dan "Ekonomi 36 / Sar Eko 36 / Tp Eko 36" (AIII) adalah satu produk: **DANDANG EKONOMI 36**. Ukuran circle-nya sama, hanya temper sarangan dan tutup yang beda (AA H0, AIII H12). Karena itu nama produk disatukan, BOM dipisah per divisi.

---

## 3. Kolom standar semua tabel `md_`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint, PK | |
| `code` | varchar, unik | Kode yang dibaca manusia |
| `is_active` | boolean, default true | Nonaktif = tidak muncul di pilihan transaksi baru |
| `notes` | text, nullable | Catatan bebas |
| `created_by`, `updated_by` | FK → users | Diisi otomatis |
| `created_at`, `updated_at` | timestamptz | |
| `deleted_at` | timestamptz, nullable | Soft delete |

**Aturan hapus:** master yang sudah dipakai di transaksi **tidak bisa dihapus**, hanya bisa dinonaktifkan. Hapus (soft delete) hanya untuk data yang belum pernah dipakai, dan hanya oleh super user / administrator.

---

## 4. Rincian tabel

### 4.1 `md_warehouses` (gudang)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(20) | ✓ | `AA` |
| `name` | varchar(80) | ✓ | Gudang Bahan AA (Lokal + Yapan) |
| `location` | varchar(120) | | Maspion Unit I, Sawotratap |

Data awal: `AA`, `A3`, `A3-MKD` (A3 Mikado), `BLG`.

### 4.2 `md_divisions` (divisi)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(20) | ✓ | `AA-LOCAL` |
| `name` | varchar(80) | ✓ | AA Local |
| `warehouse_id` | FK | ✓ | AA |
| `po_label` | varchar(30) | | `AA LOCAL` (tulisan persis di kolom PO file supplier, untuk impor) |

Data awal:

| code | name | gudang | po_label |
|---|---|---|---|
| `AA-LOCAL` | AA Local | AA | AA LOCAL |
| `AA-YAPAN` | AA Yapan | AA | AA YAPAN |
| `AIII` | Aluminium III | A3 | AIII |
| `BLG` | BLG (Metal Ware) | BLG | BLG |

LIS 2 tidak dimasukkan ke sistem.

**Perlu konfirmasi:** kode kecil yang muncul di data order, yaitu `AA`, `AMI`, `SS`, `PLASTIC`. Apakah divisi tersendiri, atau digabung ke divisi di atas? AMI kemungkinan terkait gudang A3 Mikado.

### 4.3 `md_suppliers` (pemasok)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(20) | ✓ | `YOTO` |
| `name` | varchar(120) | ✓ | (nama resmi perusahaan) |
| `country` | char(2) | ✓ | `CN`, `ID` |
| `type` | enum | ✓ | `import`, `local` |
| `currency` | char(3) | ✓ | `USD`, `RMB`, `IDR` |
| `contract_prefix` | varchar(10) | | `SLPT`, `CM46`, `HXF`, `LJY` |
| `lead_time_days` | integer | ✓ | 60 (YOTO), 150 (SHENMA) |
| `payment_terms` | varchar(80) | | LC 180 hari setelah B/L |
| `parent_supplier_id` | FK, nullable | | Ningbo Jinyi → SHENMA (jika satu jalur) |
| `contact_name`, `contact_email`, `contact_phone` | | | |

Data awal: YOTO, SHENMA, NINGBO-JINYI, LANREN, INTIBUMI, CHIMA, HENAN-YONGYANG.

`lead_time_days` dipakai untuk menghitung titik order ulang. Nilainya disarankan diperbarui tiap kuartal dari data kedatangan aktual.

### 4.4 `md_alloys` dan `md_tempers`

**`md_alloys`**

| code | name | density (g/cm³) |
|---|---|---|
| `1100` | Aluminium 1100 | 2,71 |
| `3003` | Aluminium 3003 | 2,73 |
| `5052` | Aluminium 5052 | 2,68 |

**`md_tempers`**

| Kolom | Tipe | Contoh |
|---|---|---|
| `code` | varchar(10) | `H0`, `H11`, `H12`, `H14` |
| `name` | varchar(40) | Soft / annealed |
| `aliases` | jsonb | `["O", "SF", "HO"]` |

`aliases` menampung penulisan berbeda di file gudang lama (SF, 3S, ¼, ½ H, HO) supaya impor data otomatis dikenali. **Pemetaan alias perlu dikonfirmasi ke gudang**, karena penulisan antar gudang tidak seragam.

**`md_coatings`** (coating / warna lapisan bahan)

| Kolom | Tipe | Contoh |
|---|---|---|
| `code` | varchar(20), unik | `PLAIN`, `VIOLET`, `HIJAU`, `PINK`, `BIRU` |
| `name` | varchar(40) | Plain, Violet |
| `is_plain` | boolean | true hanya untuk Plain (tanpa coating) |

Coating bagian dari identitas bahan: circle berukuran sama dengan warna berbeda adalah bahan berbeda dengan stok terpisah. **Plain** adalah bawaan semua bahan, tidak pernah muncul di kode atau nama bahan, dan tidak bisa dihapus atau dinonaktifkan. Mengganti nama atau kode coating memperbarui kode dan nama bahan yang memakainya. Halamannya: Master data → Coating.

### 4.5 `md_materials` (bahan baku) — tabel inti

Satu baris = satu spesifikasi bahan yang unik.

| Kolom | Tipe | Wajib | Contoh | Keterangan |
|---|---|:-:|---|---|
| `code` | varchar(40), unik | ✓ | `CC-1100-H0-0.50x460` | Dibuat otomatis |
| `form` | enum | ✓ | `circle` | `circle`, `coil`, `sheet`, `rectangle`, `other` |
| `cast_type` | enum | ✓ | `CC` | `CC`, `DC` |
| `coating_id` | FK | ✓ | Plain | Bawaan Plain. Warna lain menambah akhiran di kode dan nama |
| `alloy_id` | FK | ✓ | 1100 | |
| `temper_id` | FK | ✓ | H0 | |
| `thickness_mm` | numeric(5,2) | ✓ | 0,50 | |
| `diameter_mm` | numeric(7,1) | circle | 460 | |
| `length_mm`, `width_mm` | numeric(7,1) | sheet/rect | 750, 500 | |
| `weight_per_piece_kg` | numeric(10,4) | | 0,2252 | **Dihitung otomatis**, bisa ditimpa manual |
| `weight_override` | boolean | | false | true jika berat diisi manual dari timbangan |
| `display_name` | varchar(80) | ✓ | CC 0,50 × 460 · 1100 H0 | Dibuat otomatis |

**Rumus berat per lembar** (kg):

```
circle    : π/4 × D² × t × ρ / 1.000.000
rectangle : P × L × t × ρ / 1.000.000
coil      : tidak dihitung (dicatat per kg)
D, P, L, t dalam mm; ρ = density alloy (g/cm³)
```

Contoh pemeriksaan: 0,70 × 195 alloy 1100 → 0,0566 kg. Daftar bahan gudang BLG mencatat 0,0564 kg, selisih kurang dari 1%. Rumus ini cocok dipakai.

**Aturan unik:** kombinasi `form + cast_type + coating + alloy + temper + thickness + diameter/length/width` tidak boleh dobel. Sistem menolak input yang sama dan menampilkan bahan yang sudah ada.

**Aturan kode otomatis:**

```
{cast_type}-{alloy}-{temper}-{thickness}x{diameter}            → CC-1100-H0-0.50x460
{cast_type}-{alloy}-{temper}-{thickness}x{length}x{width}      → DC-3003-H0-2.00x750x500
{cast_type}-{alloy}-{temper}-{thickness}x{width}-COIL          → CC-1100-H14-0.50x110-COIL
```

Bahan berwarna menambah coating di belakang jenis cor, bahan Plain tidak berubah: kode `1100-H0-0.70x315-CC-VIOLET`, nama `0,70 × 315 · 1100 H0 · CC · Violet`.

### 4.6 `md_material_stock_params` (parameter stok)

Satu baris per bahan per gudang. Hanya diisi untuk bahan yang memang disimpan di gudang tersebut.

| Kolom | Tipe | Contoh | Keterangan |
|---|---|---|---|
| `material_id` | FK | 0,50 × 460 | |
| `warehouse_id` | FK | AA | |
| `class` | enum | `fast` | `fast`, `normal`, `slow`, `dead` |
| `buffer_kg` | numeric(12,2) | 5.000 | Stok pengaman |
| `min_order_kg` | numeric(12,2) | 2.000 | Kelipatan order wajar |
| `preferred_supplier_id` | FK, nullable | YOTO | |

Yang **tidak** disimpan di master (dihitung otomatis di view):
- rata-rata pemakaian per bulan
- stok saat ini
- titik order ulang = pemakaian harian × lead time + buffer
- daya tahan stok (bulan)

### 4.7 `md_machines` (mesin / pos pemakaian)

| Kolom | Tipe | Contoh |
|---|---|---|
| `code` | varchar(20) | `AA-PRESS` |
| `name` | varchar(80) | Mesin Press |
| `division_id` | FK | AA LOCAL |

Data awal dari laporan pemakaian gudang: Press, Pounch, Teko (Yapan), Press, Pound, Tumbuk (lokal). Nama persisnya dikonfirmasi ke tiap gudang.

### 4.8 `md_product_categories` dan `md_products` (barang jadi)

**`md_product_categories`**: Panci, Tutup, Sarangan, Teko, Dandang, Loyang, Cetakan kue, Rantang, Ketel, Lainnya.

#### Aturan nama produk (wajib)

Satu barang jadi = **satu nama**, apa pun divisi yang membuatnya.

| Aturan | Contoh benar | Contoh salah |
|---|---|---|
| Susunan: **JENIS + VARIAN + UKURAN** | DANDANG EKONOMI 36 | EKONOMI 36, EKO 36 |
| Huruf besar semua | PANCI TD 16 | Panci TD 16 |
| Tanpa singkatan jenis | TEKO BUNYI 22, WAKUL 24 | TK BUNYI 22, WKL 24 |
| Ukuran tanpa satuan cm. Liter ditulis `L` | WAJAN 30, TEKO AIC 3 L | WAJAN 30 CM, TK AIC 3 LTR |
| Tanpa nama komponen | DANDANG EKONOMI 36 | PC EKO 36, SAR EKO 36 |
| Tanpa keterangan kemasan atau mutu | DANDANG EKONOMI 36 | DANDANG EKONOMI (B) 36 CM @6BJ |
| Varian yang **mengubah bahan** masuk nama | PANCI TD 16, PANCI TL 16 | |
| Varian yang **tidak mengubah bahan** (warna pegangan, kilap, isi per dus) tidak masuk nama, cukup jadi alias | TEKO COR 16 | TEKO COR 16 PEG HITAM |

Komponen (body, tutup, sarangan, pantat) **bukan produk**. Komponen dicatat di BOM.

**`md_products`**

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(30), unik | ✓ | `DANDANG-EKONOMI-36` (dibentuk dari nama) |
| `name` | varchar(120), unik | ✓ | DANDANG EKONOMI 36 |
| `category_id` | FK | ✓ | Dandang |
| `size_label` | varchar(20) | | 36 |
| `name_status` | varchar(12) | ✓ | `baku`, `usulan`, `perlu_cek` |

Tidak ada lagi kolom `division_id` di produk.

**`md_product_divisions`**

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `product_id` | FK | ✓ | DANDANG EKONOMI 36 |
| `division_id` | FK | ✓ | AIII |
| `is_active` | boolean | ✓ | Divisi masih memproduksi atau tidak |

Unik: (`product_id`, `division_id`). Diisi otomatis ketika BOM sebuah divisi dibuat.

### 4.9 `md_product_components` (BOM per divisi)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `product_id` | FK | ✓ | DANDANG EKONOMI 36 |
| `division_id` | FK | ✓ | AIII |
| `component` | enum | ✓ | `strainer` |
| `material_id` | FK | ✓ | CC 0,60 × 385 · 1100 H12 |
| `pieces_per_unit` | numeric(6,2) | ✓ | 1 |
| `net_weight_kg` | numeric(10,4) | | Berat bersih setelah proses |
| `scrap_pct` | numeric(5,2) | | 20,0 (afalan) |
| `machine_id` | FK, nullable | | Press |

Unik: (`product_id`, `division_id`, `component`, `material_id`).

Nilai `component`: `body`, `lid` (tutup / cover), `strainer` (sarangan), `base` (pantat), `handle` (pegangan / kupingan), `middle` (tengahan), `bottom` (bawahan), `tray` (lepek), `spout` (mulut teko), `other`.

Contoh BOM DANDANG EKONOMI 36:

| Divisi | Body | Sarangan | Tutup |
|---|---|---|---|
| AA LOCAL | 0,65 × 680 · 1100 H0 | 0,60 × 385 · 1100 **H0** | 0,60 × 440 · 1100 **H0** |
| AIII | 0,65 × 680 · 1100 H0 | 0,60 × 385 · 1100 **H12** | 0,60 × 440 · 1100 **H12** |

**Kebutuhan circle per unit produk** = `pieces_per_unit × weight_per_piece_kg` dari bahan, **memakai BOM divisi yang memproduksi**. Afalan dipakai untuk analisis, bukan untuk menghitung stok.

Halaman produk menampilkan BOM dalam bentuk tab per divisi, dengan tombol **Salin BOM dari divisi lain** supaya divisi baru tidak mengetik ulang.

### 4.10 `md_product_aliases` (nama lama dan kode barang jadi)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `product_id` | FK | ✓ | DANDANG EKONOMI 36 |
| `alias` | varchar(120) | ✓ | DANDANG EKONOMI (B) 36 CM @6BJ |
| `division_id` | FK, nullable | | AIII |
| `alias_type` | varchar(30) | ✓ | `nama_daftar_bahan`, `nama_hutang_produksi`, `nama_gudang`, `lainnya` |
| `sales_code` | varchar(30), nullable | | `DEKOB36` (kode barang jadi di divisi itu) |
| `source` | varchar(60) | | hutang_produksi_12Nov2026 |

Unik: (`alias`, `division_id`). Kolom `alias_norm` (huruf besar, tanpa titik dan spasi ganda) diisi otomatis dan diberi index untuk pencarian.

Dipakai untuk:
- **Impor Excel**: nama lama seperti "Sar Eko 36" langsung dikenali sebagai DANDANG EKONOMI 36, komponen sarangan
- **Pencarian** di halaman produk dan di Claude: mengetik "EKO 36" atau "DEKOB36" tetap ketemu
- **Penghubung ke data penjualan dan hutang produksi** lewat `sales_code`, yang memang berbeda per divisi (AA `DEKO36`, AIII `DEKOB36`)

---

## 5. Halaman master data

Semua halaman memakai pola yang sama (lihat **02_UI_DESIGN_RULES.md**):

| Fitur | User | Super user | Administrator |
|---|:-:|:-:|:-:|
| Lihat daftar, cari, filter | ✓ | ✓ | ✓ |
| Tambah dan edit | ✓ | ✓ | ✓ |
| Nonaktifkan / aktifkan | ✓ | ✓ | ✓ |
| Hapus (hanya yang belum dipakai) | | ✓ | ✓ |
| Impor dari Excel | | ✓ | ✓ |
| Ekspor ke Excel | ✓ | ✓ | ✓ |

Khusus **Bahan baku**:
- Form: pilih bentuk → isi tebal, diameter (atau P × L), alloy, temper. Kode, nama tampilan, dan berat per lembar muncul otomatis sebelum disimpan
- Filter cepat: bentuk, alloy, temper, coating, tebal, gudang, kelas fast/slow
- Halaman detail menampilkan: produk yang memakai bahan ini (dari BOM), stok per gudang, dan riwayat order

Khusus **Produk**: halaman detail menampilkan BOM dalam bentuk tabel yang bisa diedit langsung (tambah, ubah, hapus komponen).

---

## 6. Sumber data awal (impor)

| Master | Sumber | Catatan |
|---|---|---|
| Gudang, divisi | Isi manual | Sedikit data |
| Supplier | Isi manual | Lead time dari data kedatangan |
| Bahan baku | Kolom SIZE / ALLOY / TEMP di file order YOTO (GEL 45–60), file SHENMA, dan stok gudang (STOK G-BHN AA, BLG) | Duplikat digabung otomatis lewat aturan unik |
| Parameter stok | Daftar FAST MOVING (yapan.xls), SLOW / SLOW BR / SLOW LM (lokal.xls) | Buffer awal bisa dari laporan Revisi 3 |
| Produk dan BOM | AIII + MIKADO.xls (berat per pcs), Master Order AA LOCAL 2024, kolom KETERANGAN / NAMA BARANG di file gudang | Sudah dibakukan di seed `02b`/`02e`. Produk berstatus `perlu_cek` dirapikan manual |
| Alias produk | Nama asli di daftar bahan + nama dan kode barang jadi di laporan hutang produksi (AA, AIII, BLG per 12 Nov 2026) | Seed `02d` |

Proses impor:
1. Unggah file Excel di halaman master
2. Sistem menampilkan **pratinjau**: baris baru, baris yang sudah ada, dan baris bermasalah (alias temper tidak dikenal, ukuran tidak terbaca)
3. Super user memeriksa lalu menekan **Impor**. Baris dengan divisi LIS 2 dilewati
4. Hasil impor tercatat di log

---

## 7. View untuk dashboard dan MCP

View berikut dibuat sekarang supaya dashboard dan konektor Claude memakai rumus yang sama:

| View | Isi |
|---|---|
| `vw_materials` | Bahan lengkap dengan nama alloy, temper, berat per lembar |
| `vw_products_bom` | Produk + divisi + komponen + bahan + kebutuhan kg per unit |
| `vw_material_usage_map` | Untuk setiap bahan: daftar produk dan divisi yang memakainya |
| `vw_product_aliases` | Produk + semua alias dan kode barang jadi per divisi (untuk pencarian Claude) |

View stok dan order (`vw_stock_current`, `vw_open_orders`, `vw_reorder_alert`) menyusul di dokumen transaksi.

---

## 8. Kriteria selesai

- [ ] Semua tabel `md_` dibuat dengan migration dan kolom standar
- [ ] Kode dan berat per lembar bahan terisi otomatis dan akurat (uji: 0,70 × 195 · 1100 ≈ 0,0566 kg)
- [ ] Input bahan dengan spesifikasi yang sama ditolak
- [ ] Master yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan
- [ ] Impor Excel menampilkan pratinjau sebelum menyimpan
- [ ] Seeder data awal: gudang, divisi, supplier, alloy, temper
- [ ] Empat view di bagian 7 tersedia dan bisa dibaca user `erp_readonly`
- [ ] Nama produk unik. Membuat produk dengan nama yang sudah ada (atau yang sudah menjadi alias produk lain) ditolak, dengan saran "pakai produk yang ada lalu tambahkan BOM divisi"
- [ ] Satu produk bisa punya BOM berbeda per divisi (uji: DANDANG EKONOMI 36, sarangan AA H0 vs AIII H12)
- [ ] Cari "EKO 36", "Sar Eko 36", atau "DEKOB36" menemukan DANDANG EKONOMI 36

---

## 9. Hal yang perlu dikonfirmasi

1. Kode `AA`, `AMI`, `SS`, `PLASTIC`: divisi sendiri atau bagian dari divisi lain?
2. Pemetaan temper lama (SF, 3S, ¼, ½ H, 5S) ke kode standar (H0, H12, H14, …)
3. Apakah Ningbo Jinyi dicatat sebagai supplier sendiri atau di bawah SHENMA?
4. Daftar mesin / pos pemakaian per gudang
5. Penanggung jawab data BOM per divisi
6. Produk berstatus `perlu_cek` di `seed/02f_produk_perlu_cek.csv`: nama yang hanya ukuran ("12 CM"), nama gabungan beberapa produk, dan singkatan yang belum jelas (TPR, IBLE, CIHUY, dan lain-lain)
7. DANDANG BERKAH (AA LOCAL): benar dandang? Dugaan diambil dari adanya sarangan
8. TEKO 16–26 di AIII dan BLG: produk yang sama atau beda jenis teko?
