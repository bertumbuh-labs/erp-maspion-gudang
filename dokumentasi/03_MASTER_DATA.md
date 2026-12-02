# 03 · Master Data

Spesifikasi master data phase 1 ERP Gudang Bahan Maspion Logam Jawa. Semua tabel di sini memakai awalan `md_`.

Dokumen terkait: **01_AUTH_USER_LOGIN.md** (user dan hak akses), **02_UI_DESIGN_RULES.md** (tampilan), **04_TRANSAKSI.md**, **05_JAWABAN_PERTANYAAN_SPEK.md** (dasar keputusan di dokumen ini).

---

## 1. Daftar master data

| No | Tabel | Isi | Contoh |
|---|---|---|---|
| 1 | `md_warehouses` | Gudang fisik | AA, A3, A3-MKD, BLG |
| 2 | `md_divisions` | Divisi pemakai / pemesan | AA LOCAL, AA YAPAN, AIII, BLG, OTHER |
| 3 | `md_suppliers` | Pemasok bahan | YOTO, SHENMA, Ningbo Jinyi, LANREN, INTIBUMI, ALUMINDO |
| 4 | `md_alloys` | Paduan aluminium | 1100, 3003, 5052 |
| 5 | `md_tempers` | Kekerasan bahan | H0, H12, H14, H18 |
| 6 | `md_materials` | **Bahan baku**: circle, coil, sheet, rectangle | CC 0,50 × 460 · 1100 H0 |
| 7 | `md_material_stock_params` | Parameter stok per bahan per gudang | buffer, kelas pemakaian |
| 8 | `md_machines` | Mesin / pos pemakaian | Press, Pounch, Teko, Tumbuk |
| 9 | `md_product_categories` | Kelompok produk jadi | Panci, Tutup, Sarangan, Teko, Dandang |
| 10 | `md_products` | **Barang jadi** | PC EKO 50, Dandang Ekonomi B 24 |
| 11 | `md_product_components` | **BOM**: bahan per produk | PC EKO 50 → body 0,90 × 950 |

Urutan pengisian: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10 → 11 (tabel belakang bergantung pada tabel depan).

Gudang **LIS 2 tidak ikut sistem** (keputusan pemilik). Baris LIS 2 di file order supplier dilewati saat impor.

---

## 2. Hubungan antar tabel

```
md_warehouses 1───* md_divisions
md_warehouses 1───* md_material_stock_params *───1 md_materials
md_alloys     1───* md_materials *───1 md_tempers
md_suppliers  ─────(dipakai di trx_purchase_orders)
md_product_categories 1───* md_products 1───* md_product_components *───1 md_materials
md_divisions  1───* md_products
md_machines   ─────(dipakai di baris trx_issue_lines)
```

Catatan penting dari data gudang yang ada:

- **Satu gudang bisa melayani beberapa divisi.** Gudang AA melayani AA LOCAL dan AA YAPAN.
- **Satu ukuran circle bisa dipakai banyak produk**, misalnya 0,35 × 195 untuk Loyang 14 dan Sar Santan 14.
- **Satu produk bisa butuh beberapa circle**: body, tutup, sarangan, pantat teko.
- **Satu produk hanya punya satu divisi pemilik.** Jika divisi lain membuat produk yang sama, dibuat produk terpisah dengan kode berbeda (BOM boleh berbeda).

---

## 3. Kolom standar tabel `md_`

Berlaku untuk tabel master utama (nomor 1–6, 8–10).

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint, PK | |
| `code` | varchar, unik | Kode yang dibaca manusia. Unik hanya di antara baris yang belum dihapus (`deleted_at` kosong) |
| `is_active` | boolean, default true | Nonaktif = tidak muncul di pilihan transaksi baru |
| `notes` | text, nullable | Catatan bebas |
| `created_by`, `updated_by` | FK → users | Diisi otomatis |
| `created_at`, `updated_at` | timestamptz | |
| `deleted_at` | timestamptz, nullable | Soft delete |

**Tabel penghubung** (`md_material_stock_params`, `md_product_components`) tidak punya `code`. Keunikannya pada kombinasi kolom: `material + warehouse` untuk parameter stok, dan `product + component + material` untuk BOM. Kolom `created_by`, `updated_by`, `created_at`, `updated_at`, `notes` tetap ada.

`md_tempers` dan `md_alloys` memakai `code` unik yang sama seperti tabel utama.

**Aturan hapus:** master yang sudah dipakai di transaksi **tidak bisa dihapus**, hanya bisa dinonaktifkan (foreign key `restrict`). Hapus (soft delete) hanya untuk data yang belum pernah dipakai, dan hanya oleh super user / administrator.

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
| `po_aliases` | jsonb | | `["AA LOCAL"]`. Semua tulisan yang muncul di kolom PO file supplier untuk divisi ini (dipakai impor) |

Data awal:

| code | name | gudang | po_aliases |
|---|---|---|---|
| `AA-LOCAL` | AA Local | AA | AA LOCAL |
| `AA-YAPAN` | AA Yapan | AA | AA YAPAN |
| `AIII` | Aluminium III | A3 | AIII |
| `BLG` | BLG (Metal Ware) | BLG | BLG |
| `A3-MIKADO` | A3 Mikado | A3-MKD | A3-MIKADO, MIKADO |
| `OTHER` | Divisi lain | AA | AA, AMI, SS, PLASTIC |

`OTHER` adalah penampung sementara supaya impor tidak gagal untuk kode `AA`, `AMI`, `SS`, `PLASTIC` (volume kecil dan sesekali). Dipecah menjadi divisi sendiri kalau ternyata penting. Gudang `OTHER` sementara AA, bisa diubah.

### 4.3 `md_suppliers` (pemasok)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(20) | ✓ | `YOTO` |
| `name` | varchar(120) | ✓ | (nama resmi perusahaan) |
| `country` | char(2) | ✓ | `CN`, `ID` |
| `type` | enum | ✓ | `import`, `local` |
| `currency` | char(3) | ✓ | `USD`, `CNY`, `IDR` (kode ISO; di layar `CNY` ditulis "RMB") |
| `contract_prefix` | varchar(10) | | `SLPT`, `CM46`, `HXF`, `LJY` |
| `lead_time_days` | integer | | Kosong = pakai lead time default dari pengaturan (90 hari), ditandai di layar |
| `payment_terms` | varchar(80) | | LC 180 hari setelah B/L |
| `parent_supplier_id` | FK, nullable | | Ningbo Jinyi → SHENMA |
| `contact_name`, `contact_email`, `contact_phone` | | | |

Data awal: YOTO (lead time 90), SHENMA (150), NINGBO-JINYI (150, induk SHENMA), LANREN, INTIBUMI, CHIMA, HENAN-YONGYANG, **ALUMINDO** (lokal, IDR).

Ningbo Jinyi dicatat sebagai supplier sendiri karena nama di kontrak dan invoice berbeda. Kontraknya berawalan `CM46` seperti SHENMA. Laporan bisa dilihat per nama atau digabung ke induk.

`lead_time_days` dipakai untuk menghitung titik order ulang. Nilai awal ditentukan dari data order (YOTO: order ke berangkat ±67 hari, ditambah pelayaran dan bongkar). Disarankan diperbarui tiap kuartal dari data kedatangan aktual.

### 4.4 `md_alloys` dan `md_tempers`

**`md_alloys`**

| code | name | density (g/cm³) |
|---|---|---|
| `1100` | Aluminium 1100 | **2,70** (sesuai angka gudang) |
| `3003` | Aluminium 3003 | 2,70 |
| `5052` | Aluminium 5052 | 2,70 |
| `6061` | Aluminium 6061 | 2,70 *(satu plat T6 di stok gudang)* |

Density **2,70 untuk semua alloy** karena berat timbangan gudang memakai angka itu (dari 245 bahan yang punya berat timbang, selisih dengan rumus ≤ 1%). `3S` adalah alloy 3003 dan `5S` / `5251` adalah alloy 5052 (penamaan lama), bukan temper.

Density bisa diubah administrator. **Berat bahan yang sudah dibuat tidak berubah otomatis.** Administrator bisa menjalankan "hitung ulang berat" secara sengaja per alloy.

**`md_tempers`**

| Kolom | Tipe | Contoh |
|---|---|---|
| `code` | varchar(10) | `H0`, `H11`, `H12`, `H14`, `H18`, `H22`, `T6` |
| `name` | varchar(40) | Soft / annealed |
| `aliases` | jsonb | `["H-0", "H-O", "HO", "O", "SF"]` |

Pemetaan alias dari file gudang:

| code | alias |
|---|---|
| `H0` | H-0, H-O, HO, O, SF |
| `H12` | H-12, ¼ |
| `H14` | H-14, H14, ½ H |
| `H18` | H-18 |

`H11`, `H22`, dan `T6` tercatat apa adanya di order. Tulisan temper yang belum dikenal (`WARNA`, `1/5 H`, `FAB`) dibuat sebagai temper **nonaktif** dengan catatan, dan bahan yang memakainya ikut nonaktif sampai dicek gudang. Baris impor dengan alias tak dikenal masuk daftar "bermasalah" di pratinjau.

Akhiran **`/IMP` dan `/AL` bukan temper**, melainkan asal bahan (impor / Alumindo). Saat impor, akhiran itu dipisah dari temper dan tidak membuat bahan baru: stok dengan spesifikasi sama digabung menjadi satu bahan. Asal bahan terlihat dari supplier di penerimaan.

### 4.5 `md_materials` (bahan baku) — tabel inti

Satu baris = satu spesifikasi bahan yang unik.

| Kolom | Tipe | Wajib | Contoh | Keterangan |
|---|---|:-:|---|---|
| `code` | varchar(40), unik | ✓ | `1100-H0-0.50x460` | Dibuat otomatis |
| `form` | enum | ✓ | `circle` | `circle`, `coil`, `sheet`, `rectangle`, `oval`, `other` |
| `cast_type` | enum | | `CC` | `CC`, `DC`. **Opsional**: stok gudang tidak mencatatnya. Atribut saja, tidak membedakan bahan |
| `alloy_id` | FK | ✓ | 1100 | |
| `temper_id` | FK | ✓ | H0 | |
| `thickness_mm` | numeric(5,2) | ✓ | 0,50 | |
| `diameter_mm` | numeric(7,1) | circle | 460 | |
| `width_mm` | numeric(7,1) | coil, rectangle | 110 (coil), 500 (rectangle) | Lebar strip untuk coil |
| `length_mm` | numeric(7,1) | rectangle | 750 | |
| `weight_per_piece_kg` | numeric(10,4) | | 0,2252 | Dihitung saat bahan dibuat, lalu **disimpan**. Bisa diisi manual |
| `weight_override` | boolean | | false | true jika berat diisi manual dari timbangan |
| `legacy_codes` | text | | `BBC050-0460DL` | Kode lama gudang (boleh lebih dari satu, dipisah koma), supaya petugas tetap bisa mencari dengan kode yang biasa dipakai |
| `display_name` | varchar(80) | ✓ | 0,50 × 460 · 1100 H0 | Dibuat otomatis |

**Arti bentuk:**

| form | Arti | Dicatat per | Rumus berat per lembar |
|---|---|---|---|
| `circle` | Lembaran bundar ukuran tetap | kg (jumlah lembar opsional) | ya |
| `rectangle` | Potongan persegi panjang ukuran tetap yang dipesan per ukuran (2,00 × 500 × 750). Di file gudang disebut `SHEET` bila punya lebar × panjang | kg (jumlah lembar opsional) | ya |
| `oval` | Lembaran oval (lebar × panjang) | kg (jumlah lembar opsional) | ya, luas elips |
| `coil` | Gulungan strip. 110 pada `0,50 × 110 × C` = lebar strip | kg | tidak |
| `sheet` | Lembaran / lembar lebar tanpa ukuran potong tetap (kode BBS di stok gudang) | kg | tidak |
| `other` | Lainnya | kg | tidak |

**Rumus berat per lembar** (kg):

```
circle    : π/4 × D² × t × ρ / 1.000.000
rectangle : P × L × t × ρ / 1.000.000
oval      : π/4 × P × L × t × ρ / 1.000.000
coil, sheet, other : tidak dihitung
D, P, L, t dalam mm; ρ = density alloy (g/cm³)
```

Contoh pemeriksaan dengan ρ = 2,70: 0,70 × 195 alloy 1100 → 0,0564 kg, sama dengan daftar gudang BLG (0,0564 kg). Dari 68 ukuran di daftar BLG, median selisih −0,4% dengan ρ = 2,71 dan 66 dari 68 di bawah 1,5%. Ukuran 0,70 × 226 selisih −8%, kemungkinan salah tulis di file gudang.

**Aturan unik:** kombinasi `form + alloy + temper + thickness + diameter + width + length` tidak boleh dobel. Karena kolom ukuran bisa kosong, unique index memakai `NULLS NOT DISTINCT` (PostgreSQL 15+). Sistem menolak input yang sama dan menampilkan bahan yang sudah ada.

**Aturan kode otomatis** (angka ditulis tanpa trailing nol berlebih, titik sebagai pemisah desimal, ketebalan dua desimal, ukuran tanpa desimal bila bulat):

```
circle     : {alloy}-{temper}-{thickness}x{diameter}              → 1100-H0-0.50x460
rectangle  : {alloy}-{temper}-{thickness}x{width}x{length}        → 3003-H0-2.00x500x750
oval       : {alloy}-{temper}-{thickness}x{width}x{length}-OVAL   → 3003-H0-1.40x425x425-OVAL
coil       : {alloy}-{temper}-{thickness}xW{width}-COIL           → 1100-H14-0.50xW110-COIL
sheet      : {alloy}-{temper}-{thickness}-SHEET                   → 1100-H0-0.50-SHEET
other      : {alloy}-{temper}-{thickness}-OTHER
```

### 4.6 `md_material_stock_params` (parameter stok)

Satu baris per bahan per gudang. Hanya diisi untuk bahan yang memang disimpan di gudang tersebut.

| Kolom | Tipe | Contoh | Keterangan |
|---|---|---|---|
| `material_id` | FK | 0,50 × 460 | |
| `warehouse_id` | FK | AA | |
| `movement_class` | enum | `fast` | `fast`, `normal`, `slow`, `dead` |
| `buffer_kg` | numeric(12,2) | 5.000 | Stok pengaman |
| `order_multiple_kg` | numeric(12,2) | 2.000 | Kelipatan order wajar |
| `preferred_supplier_id` | FK, nullable | YOTO | Kosong = pakai lead time default |

Buffer awal saat go-live: hanya ukuran **fast moving** yang diisi, = 0,5 × rata-rata pemakaian bulanan ukuran itu (setelah riwayat pemakaian diimpor). Ukuran lain 0 dulu. Laporan Revisi 3 memberi buffer per gudang, bukan per ukuran.

Yang **tidak** disimpan di master (dihitung otomatis di view):
- rata-rata pemakaian per bulan
- stok saat ini
- titik order ulang = pemakaian harian × lead time + buffer
- daya tahan stok (bulan)

Bahan dengan `movement_class = dead` atau tanpa pemakaian 12 bulan disembunyikan dari dashboard dan peringatan, tetap tampil di daftar stok dengan label "Tidak ada pemakaian 12 bulan".

### 4.7 `md_machines` (mesin / pos pemakaian)

| Kolom | Tipe | Contoh |
|---|---|---|
| `code` | varchar(20) | `AA-PRESS` |
| `name` | varchar(80) | Mesin Press |
| `division_id` | FK | AA LOCAL |

Data awal dari laporan pemakaian: AA Yapan → Press, Pounch, Teko. AA Local → Press, Pound, Tumbuk. Mesin A3 dan BLG menunggu konfirmasi gudang, begitu juga apakah "Pounch" dan "Pound" sama.

### 4.8 `md_product_categories` dan `md_products` (barang jadi)

**`md_product_categories`**: Panci, Tutup, Sarangan, Teko, Dandang, Loyang, Cetakan kue, Rantang, Ketel, Lainnya.

**`md_products`**

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `code` | varchar(30), unik | ✓ | `PC-EKO-50` |
| `name` | varchar(120) | ✓ | Panci Ekonomi 50 |
| `category_id` | FK | ✓ | Panci |
| `division_id` | FK | ✓ | AA LOCAL |
| `size_label` | varchar(20) | | 50 cm |
| `sku_sales` | varchar(30), nullable | | Kode di sistem penjualan (untuk phase berikutnya) |

### 4.9 `md_product_components` (BOM)

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `product_id` | FK | ✓ | PC-EKO-50 |
| `component` | enum | ✓ | `body` |
| `material_id` | FK | ✓ | CC 0,90 × 950 |
| `pieces_per_unit` | numeric(6,2) | ✓ | 1 |
| `scrap_pct` | numeric(5,2) | | 20,0 (afalan, opsional, untuk analisis) |

Nilai `component`: `body`, `lid` (tutup), `strainer` (sarangan), `base` (pantat), `handle`, `other`.

Berat circle utuh per pcs diambil dari master bahan. Kolom BRT/PCS di file AIII memang berat circle utuh, bukan berat bersih produk, sehingga `net_weight_kg` tidak dipakai di phase 1.

**Kebutuhan circle per unit produk** = `pieces_per_unit × weight_per_piece_kg` dari bahan. Afalan dipakai untuk analisis, bukan untuk menghitung stok.

Produk phase 1 tidak wajib punya BOM lengkap. Pemakaian harian sekarang tidak mencatat produk tujuan.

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
| Hitung ulang berat bahan per alloy | | | ✓ |

Khusus **Bahan baku**:
- Form: pilih bentuk → isi tebal, diameter (atau lebar × panjang), alloy, temper. Kode, nama tampilan, dan berat per lembar muncul otomatis sebelum disimpan
- Filter cepat: bentuk, alloy, temper, tebal, gudang, kelas pemakaian
- Halaman detail menampilkan: produk yang memakai bahan ini (dari BOM), stok per gudang, dan riwayat order

Khusus **Produk**: halaman detail menampilkan BOM dalam bentuk tabel yang bisa diedit langsung (tambah, ubah, hapus komponen).

---

## 6. Sumber data awal (impor)

| Master | Sumber | Catatan |
|---|---|---|
| Gudang, divisi | Isi manual | Sedikit data |
| Supplier | Isi manual | Lead time dari tabel 4.3, diperbarui dari data kedatangan |
| Bahan baku | Kolom SIZE / ALLOY / TEMP di file order YOTO (GEL 45–60), file SHENMA, dan stok gudang (STOK G-BHN AA, BLG) | Duplikat digabung otomatis lewat aturan unik. Akhiran `/IMP` dan `/AL` dibuang dari temper |
| Parameter stok | Daftar FAST MOVING (yapan.xls), SLOW / SLOW BR / SLOW LM (lokal.xls) | Buffer awal lihat 4.6 |
| Produk dan BOM | AIII + MIKADO.xls (berat circle per pcs), Master Order AA LOCAL 2024, kolom KETERANGAN / NAMA BARANG di file gudang | Paling banyak perlu dirapikan manual |

**Data awal real (2 Desember 2026)** dimuat oleh `RealMasterDataSeeder` dari CSV di `database/seeders/data` (hasil olahan file Drive PO AluCircle dan For Master ALU CIRCLE). Jalankan `php artisan master:reset --force` lalu `php artisan db:seed --class=RealMasterDataSeeder --force` untuk memuat ulang. Keputusan impor:

- 845 baris bahan di sumber menjadi **822 bahan**: 23 baris "tanpa temper" dianggap H0 dan digabung ke bahan H0 berukuran sama (kode lama dan kelas stok ikut digabung, kelas paling aktif menang).
- Bahan tanpa temper yang tidak bertabrakan diimpor sebagai H0 dengan catatan.
- **9 bahan nonaktif** sampai dicek gudang: temper tidak dikenal (5), oval (1), berat timbangan menyimpang jauh dari rumus (3).
- Berat timbangan gudang dipakai apa adanya (`weight_override`) bila ada; selain itu rumus dengan density 2,70.
- Produk (899) dan BOM (1.306 baris) masuk **apa adanya**: nama produk dan kategori masih tebakan dari kolom keterangan gudang, komponen dari awalan nama, `lembar_per_unit` diisi 1, 74 nama memuat garis miring (varian) dan ditandai di catatan. Produk diberi kode urut per divisi (`AAL-0001`, `AAY-`, `A3-`, `MKD-`, `BLG-`).
- Supplier, mesin, dan kategori dari data; hal yang belum pasti (nama resmi, mata uang) ditulis di catatan supplier.
- Parameter stok (457 baris) adalah **usulan** dari order YOTO dan SHENMA 12 bulan, bukan pemakaian riil.

Proses impor:
1. Unggah file Excel di halaman master
2. Sistem menampilkan **pratinjau**: baris baru, baris yang sudah ada, dan baris bermasalah (alias temper tidak dikenal, ukuran tidak terbaca)
3. Super user memeriksa lalu menekan **Impor**. Baris dengan divisi LIS 2 dilewati
4. Hasil impor tercatat di log impor (tabel `trx_import_logs`: siapa, kapan, file, jumlah baru / ada / bermasalah)

---

## 7. View untuk dashboard dan MCP

View berikut dibuat sekarang supaya dashboard dan konektor Claude memakai rumus yang sama:

| View | Isi |
|---|---|
| `vw_materials` | Bahan lengkap dengan nama alloy, temper, berat per lembar |
| `vw_products_bom` | Produk + komponen + bahan + kebutuhan kg per unit |
| `vw_material_usage_map` | Untuk setiap bahan: daftar produk dan divisi yang memakainya |

View stok dan order (`vw_stock_current`, `vw_open_orders`, `vw_reorder_alert`) ada di dokumen transaksi.

---

## 8. Kriteria selesai

- [ ] Semua tabel `md_` dibuat dengan migration dan kolom standar
- [ ] Kode dan berat per lembar bahan terisi otomatis dan akurat (uji: 0,70 × 195 · 1100 ≈ 0,0564 kg)
- [ ] Input bahan dengan spesifikasi yang sama ditolak, termasuk untuk coil dan rectangle (kolom ukuran kosong)
- [ ] Master yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan
- [ ] Impor Excel menampilkan pratinjau sebelum menyimpan
- [ ] Seeder data awal: gudang, divisi, supplier, alloy, temper
- [ ] Tiga view di bagian 7 tersedia dan bisa dibaca user `erp_readonly`

---

## 9. Yang masih perlu ditanyakan ke gudang

1. AMI, SS, PLASTIC itu pesanan siapa (apakah perlu divisi sendiri)
2. Konfirmasi `5S` = alloy 5052 (`3S` = 3003 sudah jelas dari data)
3. Mesin pemakaian di A3 dan BLG; apakah "Pounch" sama dengan "Pound"
4. Arti akhiran kode stok gudang AA (`D`/`F`/`G`/`S`/`U`/`L` dan `L`/`A`/`Z`/`B`) dan cara hitung berat oval
5. Penanggung jawab data BOM per divisi
6. Apakah gudang A3-MKD punya divisi sendiri (AMI?)
