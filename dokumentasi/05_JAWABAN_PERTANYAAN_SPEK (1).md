# 05 · Jawaban Pertanyaan Spesifikasi

Jawaban atas daftar pertanyaan A1–D10. Setiap butir diberi status:

- **Terjawab**: sudah bisa dipastikan dari keputusan pemilik atau dari data asli (file gudang dan file order YOTO yang ada di Drive)
- **Usulan**: rekomendasi, tinggal disetujui
- **Tanya gudang**: tidak bisa dipastikan dari file, perlu ditanyakan langsung

---

## Ringkasan: yang mengubah struktur tabel

| # | Perubahan | Dokumen |
|---|---|---|
| A1 | LIS2 dihapus dari seeder (tidak ikut sistem) | 01, 03 |
| B2 | `warehouse_id` dipindah dari header kiriman ke baris kiriman | 04 |
| C1 | `sheet` dan `rectangle` dibedakan jelas | 03 |
| C2 | Coil memakai `width_mm`, pola kode coil disesuaikan | 03 |
| C3 | Density 1100 dipakai 2,70 (sesuai angka gudang), berat disimpan, tidak dihitung ulang otomatis | 03 |
| B1/A3 | Tambah supplier lokal **ALUMINDO**, pemetaan temper dari data | 03 |
| B4 | Mata uang RMB disimpan sebagai `CNY` | 03, 04 |

---

## A. Gudang dan operasional

| # | Status | Jawaban |
|---|---|---|
| **A1** LIS 2 ikut sistem? | **Terjawab** | **Tidak.** Keputusan pemilik. Hapus LIS2 dari seeder gudang dan divisi. Baris LIS 2 di file order supplier dilewati saat impor |
| **A2** AA, AMI, SS, PLASTIC | **Tanya gudang** | Dari file order: `AMI` muncul sebagai order coil kecil (contoh 0,50 × 110 × C, H14, nomor PO "AMI#L-051/…"), kemungkinan pesanan unit lain lewat AA. `SS` dan `PLASTIC` hanya sesekali dengan volume sangat kecil. **Usulan sementara:** buat divisi `OTHER` ("Divisi lain") dengan `po_label` alias AA, AMI, SS, PLASTIC, supaya impor tidak gagal. Dipecah nanti kalau ternyata penting |
| **A3** Pemetaan temper lama | **Sebagian terjawab** | Penulisan yang ditemukan di file BLG dan Yapan: `H-0`, `H-O`, `HO`, `H0`, `SF`, `H-12`, `¼`, `H-14`, `H14`, `H-18`, plus akhiran `/IMP` dan `/AL`. **Usulan:** `H0` ← H-0, H-O, HO, O, SF · `H12` ← H-12, ¼ · `H14` ← H-14, ½ H · `H18` ← H-18. **Tanya gudang** untuk `3S` dan `5S`. **Penting:** akhiran `/IMP` dan `/AL` **bukan temper**, melainkan **asal bahan** (impor / Alumindo). Saat impor, akhiran ini dipisah ke kolom asal/supplier |
| **A4** Daftar mesin | **Sebagian terjawab** | Dari laporan pemakaian: Yapan → **Press, Pounch, Teko**. Lokal → **Press, Pound, Tumbuk**. **Tanya gudang** untuk A3 dan BLG, dan apakah "Pounch" dan "Pound" sama |
| **A5** Pemakaian per hari per divisi atau per mesin | **Terjawab** | Laporan pemakaian sekarang: **satu baris per tanggal, kolom per mesin**, per divisi. **Usulan:** header pemakaian = tanggal + gudang + divisi + mesin. Shift opsional |
| **A6** Pemakaian tahu produk tujuan? | **Usulan** | Laporan pemakaian harian sekarang **tidak** mencatat produk, hanya berat per mesin. Jadi `product_id` **opsional** di phase 1 |
| **A7** Reject boleh dipakai produksi? | **Sebagian terjawab** | File Yapan punya sheet terpisah "CACAT BHN" (bahan jelek, dengan harga/kg) dan "JUAL AF" (bahan yang dijual). Artinya reject disimpan terpisah dan sebagian dijual. **Usulan:** reject tidak bisa dipakai lewat pemakaian biasa. Keluar hanya lewat penyesuaian `scrap` atau dijadikan good lagi lewat `reclass` (super user). **Tanya gudang** apakah ada reject yang tetap dipakai untuk produk kelas rendah |
| **A8** Pindah barang antar gudang | **Tanya gudang** | Tidak ditemukan dokumen pindah bahan di file gudang. **Usulan:** jangan buat `trx_transfers` dulu. Jika ternyata ada, bisa dicatat sementara sebagai pemakaian di gudang asal + penerimaan `other` di gudang tujuan, lalu dibuatkan modul transfer di phase berikutnya |
| **A9** Opname per ukuran dan status | **Usulan** | Ya, per ukuran **dan** per status (good/reject). Tambah kolom `stock_status` di `trx_adjustment_lines` |
| **A10** Pembulatan berat | **Terjawab** | File gudang mencatat berat dalam **kg bulat**. File order supplier dalam ton dengan 3 desimal (= kg bulat). `numeric(14,3)` tetap dipakai supaya aman, tetapi input timbang cukup kg bulat |

---

## B. Order dan kiriman supplier

| # | Status | Jawaban |
|---|---|---|
| **B1** Ningbo Jinyi vs SHENMA | **Usulan** | Kontrak keduanya berawalan `CM46`, mata uang dan harga setara. **Usulan:** Ningbo Jinyi dicatat sebagai supplier tersendiri (karena nama di kontrak dan invoice berbeda) dengan `parent_supplier_id` = SHENMA. Laporan bisa dilihat per nama atau digabung. **Tambahan:** file stok gudang menunjukkan supplier lokal **ALUMINDO** (kolom "ALUMINDO" dan akhiran `/AL`). Tambahkan ke data awal supplier |
| **B2** Satu kontainer untuk gudang berbeda? | **Terjawab: ya** | File order SLPT260915: kiriman `SLPT260915-3` berisi barang untuk AA LOCAL **dan** BLG. Nama folder kiriman juga memuat beberapa divisi ("GEL 53 BLG A3 AA"). **Perubahan:** `warehouse_id` dipindah ke **baris** kiriman (`trx_shipment_lines.warehouse_id`). Penerimaan tetap dibuat per gudang, sehingga satu kiriman bisa menghasilkan beberapa dokumen penerimaan |
| **B3** Bahan sama untuk dua divisi dalam satu kontrak? | **Terjawab: ya** | Contoh SLPT260915: 0,50 × 250 untuk AA LOCAL dan AA YAPAN di baris terpisah. Baris PO memang dipecah per divisi. Struktur sekarang sudah benar |
| **B4** RMB atau CNY | **Usulan** | Simpan kode ISO **`CNY`**, tampilkan "RMB" di layar karena itu istilah sehari-hari |
| **B5** Lead time masih akurat? | **Sebagian terjawab** | YOTO SLPT260915: order 19 Agu, ETD 25 Okt (±67 hari ke berangkat), dan baru ±30% diterima per 2 Des. Order besar YOTO baru lengkap setelah ±3–4 bulan. **Usulan:** `lead_time_days` YOTO = **90** (bukan 60), SHENMA/Ningbo = **150**. Diperbarui setelah data kedatangan di sistem cukup |
| **B6** Reject mengurangi sisa order? | **Usulan** | **Ya**, barang reject tetap mengurangi sisa order (barangnya sudah datang). Jika supplier setuju mengganti, buat baris PO baru atau tambah qty, sehingga sisa order naik lagi secara eksplisit |
| **B7** Toleransi selisih timbang 1% | **Tanya gudang** | Data kiriman yang ada hanya mencatat berat diterima, belum ada pembanding packing list per kontainer. Pakai 1% dulu sebagai pengaturan yang bisa diubah administrator (`settings`), bukan angka di kode |
| **B8** Siapa boleh tutup sisa order | **Usulan** | **Super user** (sesuai matriks), wajib isi alasan. Administrator mendapat notifikasi |
| **B9** Sisa order lama ±227 t | **Tanya supplier** | Dari file order: AIII ±105 t (SLPT260210), AA LOCAL ±71 t, BLG ±31 t, AA YAPAN ±11 t. Dikonfirmasi per kontrak ke YOTO sebelum go-live |
| **B10** Kiriman tiba tapi belum diterima saat go-live | **Usulan** | Saat go-live, kontainer yang sudah tiba tetapi belum dibongkar dicatat sebagai kiriman status `arrived`. Penerimaannya dibuat **setelah** go-live seperti biasa, dan **tidak** dihitung di opname stok awal |

---

## C. Bahan baku dan BOM

| # | Status | Jawaban |
|---|---|---|
| **C1** Sheet vs rectangle | **Usulan** | `sheet` = lembaran/coil lebar yang tercatat per kg (kode BBS di stok gudang), tanpa ukuran potong tetap. `rectangle` = potongan persegi panjang ukuran tetap yang dipesan per ukuran (contoh 2,00 × 500 × 750, 1,00 × 314 × 432). Rumus berat per lembar hanya untuk `rectangle`. `sheet` dicatat per kg |
| **C2** Lebar coil | **Terjawab** | Data order menulis coil sebagai `0,50 × 110 × C`: 110 = **lebar strip** (mm). Pakai `width_mm` untuk coil. Kode: `CC-1100-H14-0.50xW110-COIL` |
| **C3** Density bisa berubah? | **Terjawab** | Berat per pcs di file AIII konsisten ±0,4% lebih rendah dari rumus dengan 2,71, artinya gudang memakai **2,70**. **Usulan:** density 1100 = 2,70. Berat per lembar **disimpan** saat bahan dibuat. Jika density diubah, berat tidak berubah otomatis. Administrator bisa menjalankan "hitung ulang berat" secara sengaja |
| **C4** Selisih hitung vs daftar gudang | **Terjawab** | Dicek 68 ukuran di daftar BLG: median selisih −0,4%, 66 dari 68 di bawah 1,5%. Satu ukuran selisih −8% (0,70 × 226), kemungkinan salah tulis di file gudang. Dengan density 2,70, selisih umumnya mendekati 0% |
| **C5** BOM: berat bersih atau % afalan? | **Terjawab** | Kolom BRT/PCS di file AIII = **berat circle utuh per pcs** (sama dengan rumus), bukan berat bersih produk. **Usulan:** BOM menyimpan `pieces_per_unit` + `material_id` (berat circle diambil dari master). `scrap_pct` opsional untuk analisis. Hapus `net_weight_kg` dari phase 1 |
| **C6** Satu produk lebih dari satu divisi? | **Diputuskan (revisi 3 Des 2026)** | **Satu produk, satu nama, untuk semua divisi.** Contoh: "PC EKO 36" (AA LOCAL) dan "Ekonomi 36" (AIII) sama-sama **DANDANG EKONOMI 36**. Ukuran circle-nya sama, hanya temper sarangan dan tutup yang beda (AA H0, AIII H12). Karena itu: produk tanpa divisi, divisi pembuat di `md_product_divisions`, BOM per divisi (`md_product_components.division_id`), dan nama lama serta kode barang jadi per divisi (DEKO36, DEKOB36) di `md_product_aliases`. Aturan nama dan skemanya ada di **03_MASTER_DATA.md** bagian 4.8–4.10. *Usulan sebelumnya (produk terpisah per divisi) dibatalkan.* |
| **C7** Penanggung jawab BOM | **Tanya** | Perlu ditunjuk satu orang per divisi |
| **C8** Buffer dari Revisi 3 | **Usulan** | Laporan Revisi 3 memberi buffer **per gudang** (ton), bukan per ukuran. Saat go-live, buffer per ukuran diisi untuk ukuran **fast moving** saja = 0,5 × rata-rata pemakaian bulanan ukuran itu (setelah riwayat pemakaian diimpor). Ukuran lain dibiarkan 0 dulu |

---

## D. Keputusan desain (rekomendasi)

| # | Keputusan | Rekomendasi |
|---|---|---|
| **D1** Cakupan kunci periode | **Semua dokumen** yang punya tanggal di periode itu, termasuk PO dan kiriman. Lebih mudah dipahami pengguna |
| **D2** Akses per gudang | User dengan `warehouse_id` terisi hanya bisa **membuat dan finalkan** di gudangnya, tetapi bisa **melihat** semua gudang. User tanpa `warehouse_id`, super user, dan administrator: semua gudang |
| **D3** Siapa boleh finalkan | Semua user boleh finalkan penerimaan, pemakaian, PO, kiriman. **Penyesuaian (opname/koreksi/scrap) hanya super user** |
| **D4** Edit dokumen final oleh user | Boleh, selama periode terbuka **dan** hasil edit tidak membuat stok minus. Jika membuat minus, hanya super user |
| **D5** Nomor dokumen | Dibuat **saat finalisasi**. Draft memakai nomor sementara (`DRAFT-xxxx`). Tidak ada celah nomor |
| **D6** Ambang waspada | **Satu aturan untuk semua tampilan:** waspada jika (stok + sisa order) < titik order ulang × 1,25. Dashboard mengikuti dokumen 04 |
| **D7** Daya tahan per bahan atau per gudang | **Keduanya, dari rumus yang sama.** Dihitung per bahan per gudang di `vw_stock_runway`, lalu dijumlahkan per gudang untuk dashboard (total stok + sisa order dibagi total pemakaian). Dashboard utama per gudang, halaman detail per bahan |
| **D8** Log audit | Pakai **spatie/laravel-activitylog** (perlu persetujuanmu karena menambah dependensi). Stabil, umum dipakai, menghemat waktu. Tabelnya `activity_log` tanpa awalan, seperti tabel paket lain |
| **D9** Bahan kelas dead | **Disembunyikan** dari dashboard dan peringatan. Tetap tampil di daftar stok dengan label "Tidak ada pemakaian 12 bulan" dan di laporan slow moving |
| **D10** Supplier utama kosong | Pakai **lead time default** dari pengaturan (90 hari) dan tampilkan tanda "lead time default" di layar. Tidak dipaksa wajib, supaya input bahan baru tidak terhambat |

---

## Yang masih perlu ditanyakan ke gudang (diringkas)

1. AMI, SS, PLASTIC itu pesanan siapa (A2)
2. Arti `3S` dan `5S` pada temper (A3)
3. Mesin pemakaian di A3 dan BLG; "Pounch" = "Pound"? (A4)
4. Apakah bahan reject pernah dipakai produksi (A7)
5. Apakah ada pindah bahan antar gudang, terutama A3 ↔ A3 Mikado (A8)
6. Selisih wajar packing list vs timbangan (B7)
7. Status sisa order lama per kontrak ke YOTO (B9)
8. Penanggung jawab BOM per divisi (C7)
