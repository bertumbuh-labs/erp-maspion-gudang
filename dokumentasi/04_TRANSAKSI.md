# 04 · Transaksi

Spesifikasi transaksi phase 1 ERP Gudang Bahan Maspion Logam Jawa. Semua tabel di sini memakai awalan `trx_`.

Dokumen terkait: **01_AUTH_USER_LOGIN.md**, **02_UI_DESIGN_RULES.md**, **03_MASTER_DATA.md**, **05_JAWABAN_PERTANYAAN_SPEK.md** (dasar keputusan).

---

## 1. Alur barang

```
 PO / kontrak ke supplier          trx_purchase_orders (+ _lines)
          │
          ▼
 Kiriman / kontainer                trx_shipments (+ _lines)
          │  (satu kontainer bisa berisi barang dari beberapa kontrak dan beberapa gudang)
          ▼
 Penerimaan di gudang               trx_receipts (+ _lines)       ──┐
          │                         (satu kiriman bisa menghasilkan  │
          ▼                          beberapa penerimaan, per gudang)│  semua yang
 Pemakaian ke produksi              trx_issues (+ _lines)         ──┤  mengubah stok
          │                                                         │  masuk ke
          ▼                                                         │
 Pindah antar gudang                trx_transfers (+ _lines)      ──┤
          │                                                         │
          ▼                                                         │
 Opname / koreksi                   trx_adjustments (+ _lines)    ──┤
                                                                    ▼
                                    trx_stock_ledger (buku stok, satu-satunya sumber stok)
```

PO dan kiriman **tidak** mengubah stok. Stok hanya berubah lewat penerimaan, pemakaian, transfer, dan opname/koreksi.

---

## 2. Aturan umum semua transaksi

### Status dokumen

```
draft ──finalkan──▶ posted ──batal──▶ void
```

Istilah di layar: **Draft**, **Final** (kode `posted`), dan **Batal** (kode `void`). Tombolnya bernama **Finalkan**. Nama di kode, database, dan izin (`posted`, `posted_at`, `trx.post`) tidak berubah.

| Status | Arti | Mengubah stok? |
|---|---|---|
| `draft` | Sedang diisi, bisa diubah bebas. Bisa dihapus | Tidak |
| `posted` (**Final**) | Sudah final | Ya, ditulis ke `trx_stock_ledger` (khusus dokumen stok) |
| `void` | Dibatalkan (super user / administrator) | Ya, ditulis jurnal pembalik |

PO dan kiriman memakai status yang sama, tetapi tidak menulis buku stok.

- **Edit dokumen `posted`**: boleh oleh user biasa selama periode terbuka **dan** hasil edit tidak membuat stok minus (lihat bagian 6). Jika membuat minus, hanya super user. Sistem otomatis menulis jurnal pembalik untuk nilai lama, lalu jurnal baru untuk nilai baru. Buku stok tidak pernah diubah atau dihapus, hanya ditambah.
- **Periode terkunci** (bagian 9): dokumen stok bertanggal di periode yang sudah dikunci tidak bisa dibuat, diedit, dibatalkan, atau dipindahkan ke tanggal di periode terkunci. **PO dan kiriman tidak dikunci.**
- **Pengecekan stok minus** dilakukan pada **setiap tanggal** sejak tanggal dokumen sampai hari ini, bukan hanya saldo hari ini. Berlaku untuk finalisasi, edit, dan batal (membatalkan penerimaan lama bisa membuat pemakaian sesudahnya minus).
- **Kunci saat finalisasi:** finalisasi mengambil kunci per gudang + bahan (advisory lock) supaya dua pemakaian bersamaan tidak sama-sama lolos.
- Semua perubahan tercatat di tabel audit `trx_audit_logs` (siapa, kapan, tabel, id, nilai sebelum dan sesudah).

**Cakupan log audit (`trx_audit_logs`):** semua tambah, ubah, dan hapus oleh user tercatat, bukan hanya dokumen transaksi.
- Dokumen transaksi dan barisnya (trait `Audited` pada model dokumen).
- Master data: gudang, divisi, mesin, bahan, supplier, produk, kategori, alloy, temper (lewat `IsMasterData`), serta BOM (`md_product_components`), alias produk, parameter stok bahan, dan penambahan divisi ke produk. Hitung ulang berat massal dari alloy dicatat per bahan.
- Akun user (`users`): tambah, ubah data, ubah level (`role` sebelum dan sesudah), aktif atau nonaktif, reset dan ganti password, serta pemberian dan pencabutan akses Claude. Nilai password (hash) tidak pernah ditulis; log hanya menandai `password = [disembunyikan]`. Preferensi satuan berat dan penanda login terakhir tidak dicatat.
- Unduhan dokumen (`action = 'export'`) dan reset master (`action = 'reset'`).
- Log tidak bisa diubah, dihapus, maupun di-`TRUNCATE`: trigger `trx_audit_logs_immutable` menolak UPDATE dan DELETE, trigger `trx_audit_logs_no_truncate` menolak TRUNCATE. Satu-satunya pengecualian adalah `php artisan master:reset --semua`, yang membuka pengosongan lewat pengaturan sesi `app.allow_audit_truncate` di dalam satu transaksi, lalu menulis baris `reset` sebagai catatan pertama.
- Dibaca administrator (`audit.view`) di **Pengaturan → Log audit** (`/admin/audit`, nama route `admin.audit`): filter user, aksi, tabel, ID data, dan rentang tanggal; isi sebelum dan sesudah bisa dibuka per baris. Halaman hanya membaca.

### Kolom standar header

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint, PK | |
| `doc_no` | varchar(30), unik | Nomor dokumen. Draft memakai nomor sementara `DRAFT-xxxx`, nomor final dibuat **saat finalisasi** |
| `doc_date` | date | Tanggal kejadian (bukan tanggal input) |
| `status` | enum | `draft`, `posted`, `void` |
| `posted_at`, `posted_by` | | Diisi saat finalisasi |
| `voided_at`, `voided_by`, `void_reason` | | Wajib diisi saat batal |
| `notes` | text | |
| `created_by`, `updated_by`, `created_at`, `updated_at` | | |

### Satuan

- Berat disimpan dalam **kg**, tipe `numeric(14,3)`. Input timbang cukup kg bulat (itu yang dicatat gudang). Tampilan ringkasan dalam ton.
- Jumlah lembar (`pieces`) opsional, `integer`, bersifat informasi. Berat selalu diisi (hasil timbang atau packing list). Untuk bahan circle/rectangle, jika petugas mengisi lembar tanpa berat, form mengusulkan berat dari `weight_per_piece_kg`, tetapi tetap harus dikonfirmasi.
- Harga per **ton** sesuai kebiasaan kontrak, tipe `numeric(14,4)`, dengan kolom `currency` (kode ISO: `USD`, `CNY`, `IDR`).

### Penomoran dokumen

```
{JENIS}-{GUDANG}-{YYMM}-{urut 4 digit}
```

| Jenis | Kode | Contoh |
|---|---|---|
| PO internal | `PO` | `PO-2612-0007` (tanpa gudang) |
| Kiriman | `SHP` | `SHP-2612-0012` (tanpa gudang) |
| Penerimaan | `GR` | `GR-AA-2612-0031` |
| Pemakaian | `IS` | `IS-A3-2612-0154` |
| Transfer | `TRF` | `TRF-AA-2612-0003` (gudang asal) |
| Opname / koreksi | `ADJ` | `ADJ-BLG-2612-0002` |
| Konversi bahan | `CNV` | `CNV-AA-2612-0001` |

`YYMM` diambil dari `doc_date`. Nomor urut di-reset tiap bulan per jenis per gudang, dan dibuat dari tabel penghitung dengan kunci baris supaya tidak ada nomor kembar. Karena nomor dibuat saat finalisasi, tidak ada celah nomor. Nomor kontrak dari supplier (SLPT…, CM46…) disimpan di kolom tersendiri, bukan sebagai `doc_no`.

### Hak akses

| Aturan | Isi |
|---|---|
| Finalisasi | Semua user boleh finalkan penerimaan, pemakaian, transfer, konversi bahan, PO, kiriman. **Penyesuaian (opname/koreksi/scrap/reclass) hanya super user** |
| Akses per gudang | User dengan `warehouse_id` terisi hanya bisa **membuat, edit, dan finalkan** dokumen di gudangnya, tetapi bisa **melihat** semua gudang. User tanpa `warehouse_id`, super user, dan administrator: semua gudang. Transfer dibuat oleh user gudang **asal**. **Pengecualian Order (PO)**: PO tidak terikat satu gudang, jadi user gudang hanya mengubah **baris** divisi gudangnya (menambah, mengubah, menghapus). Baris divisi gudang lain terkunci. Header PO, pembuatan PO baru, dan finalisasi hanya untuk user tanpa gudang, super user, dan administrator |
| PO dan kiriman | Tidak terikat gudang. Semua user boleh membuat dan mengedit. User gudang boleh membuat PO baru, tetapi hanya dengan baris divisi gudangnya dan hanya sebagai draft. Header terkunci setelah dibuat, posting hanya oleh Super User atau Administrator. Nomor kontrak yang sudah ada (per supplier) ditolak dengan tautan ke PO yang ada |
| Batal | Super user dan administrator |

---

## 3. `trx_purchase_orders` dan `trx_purchase_order_lines` (PO / kontrak)

### Header

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `supplier_id` | FK | ✓ | YOTO |
| `contract_no` | varchar(40) | ✓ | `SLPT260915` |
| `order_seq` | varchar(10) | | `#056` (nomor urut order internal) |
| `order_date` | date | ✓ | 19 Agu 2026 |
| `etd_date` | date | | 25 Okt 2026 |
| `currency` | char(3) | ✓ | USD / CNY / IDR |
| `payment_terms` | varchar(80) | | LC 180 hari setelah B/L |
| `lc_no` | varchar(40) | | |

Unik: `supplier_id + contract_no`. Status pemenuhan (`open`, `partial`, `received`, `closed_short`) **tidak disimpan**, dihitung di view dari baris.

### Baris

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `po_id` | FK | ✓ | |
| `line_no` | integer | ✓ | 22 |
| `division_id` | FK | ✓ | AA LOCAL |
| `material_id` | FK | ✓ | CC 0,50 × 460 · 1100 H0 |
| `ordered_kg` | numeric(14,3) | ✓ | 30.000 |
| `unit_price_per_ton` | numeric(14,4) | | 30.020 |
| `received_before_golive_kg` | numeric(14,3) | | Penerimaan sebelum go-live (lihat bagian 12) |
| `closed_short_kg` | numeric(14,3) | | Sisa yang dinyatakan tidak akan dikirim |
| `closed_short_reason` | varchar(160) | | Wajib jika `closed_short_kg` diisi |
| `closed_short_at`, `closed_short_by` | | | Diisi otomatis |

Unik: `po_id + line_no`. Baris dipecah per divisi: bahan yang sama untuk dua divisi dalam satu kontrak ditulis di baris terpisah (contoh 0,50 × 250 untuk AA LOCAL dan AA YAPAN).

**Hitungan otomatis (di view, tidak disimpan):**

```
received_kg = jumlah received_kg penerimaan final yang menunjuk baris ini
              (good dan reject, karena barangnya sudah datang)
open_kg     = ordered_kg − received_before_golive_kg − received_kg − closed_short_kg
```

Jika supplier setuju mengganti barang reject, dibuat baris PO baru atau `ordered_kg` ditambah, sehingga sisa order naik lagi secara eksplisit.

**Tutup sisa (close short):** super user bisa menandai sisa order yang sudah pasti tidak dikirim, misalnya sisa lama 6–10 bulan, **wajib mengisi alasan**. Administrator mendapat notifikasi di aplikasi (lihat bagian 10, `trx_notifications`). Setelah ditutup, sisa itu tidak lagi dihitung sebagai "barang di jalan".

**Ekspor ke supplier:** PO berstatus final bisa diunduh sebagai PDF atau Excel (`trx.orders.pdf`, `trx.orders.excel`, layanan `PurchaseOrderExport`). Kop perusahaan dan logo diatur di `config/erp.php` bagian `company`. PDF memakai warna merk (merah) hanya pada nama perusahaan dan garis atas, selebihnya abu-abu netral. Excel sengaja sederhana: teks biasa tanpa logo atau warna latar, dengan rumus jumlah dan total. Bahasa dokumen Indonesia bila `md_suppliers.country` = `ID`, selain itu Inggris. Jumlah ditulis dalam MT (`ordered_kg` / 1000), nilai baris = MT × `unit_price_per_ton`. Baris tanpa harga tampil `-` dan tidak masuk total nilai. Draft dan PO batal ditolak (403). Unduhan dicatat di `trx_audit_logs` dengan `action = 'export'`.

**Ekspor kiriman (packing list):** kiriman berstatus final bisa diunduh sebagai PDF atau Excel (`trx.shipments.pdf`, `trx.shipments.excel`, layanan `ShipmentExport`), dengan kop, bahasa, dan gaya yang sama seperti ekspor order. Isinya rincian kiriman (referensi, kontainer, B/L, aju bea cukai, ETD, ETA, tanggal tiba), lalu baris per kontrak, bahan, gudang tujuan, lembar, dan berat packing list dalam MT beserta totalnya. Draft dan kiriman batal ditolak (403). Unduhan dicatat di `trx_audit_logs` dengan `action = 'export'`.

**Ekspor penerimaan (bukti penerimaan barang):** penerimaan berstatus final bisa diunduh sebagai PDF atau Excel (`trx.receipts.pdf`, `trx.receipts.excel`, layanan `ReceiptExport`). Dokumen untuk arsip gudang, jadi selalu berbahasa Indonesia dan beratnya dalam kg. Isinya gudang penerima, supplier, sumber, surat jalan, dan kiriman (bila ada), lalu baris bahan dengan packing list, berat timbang, selisih (%), dan kualitas. Selisih yang melebihi toleransi pengaturan ditandai `*`. Total diberi rincian baik dan reject bila ada barang reject, dan ada dua kolom tanda tangan (petugas gudang dan mengetahui). Draft dan penerimaan batal ditolak (403). Unduhan dicatat di `trx_audit_logs` dengan `action = 'export'`.

**Ekspor dokumen stok internal:** pemakaian, transfer, retur produksi, konversi, dan opname/koreksi/afalan/pindah status/saldo awal yang sudah final bisa diunduh sebagai PDF atau Excel (`trx.issues`, `trx.transfers`, `trx.returns`, `trx.conversions`, `trx.adjustments`, masing-masing dengan akhiran `.pdf` dan `.excel`). Semuanya memakai satu pembuat dokumen (`StockDocumentExport`, isi disusun `StockDocumentData`), selalu berbahasa Indonesia, beratnya dalam kg, dan bergaya sama dengan ekspor order. Isi tiap dokumen:

| Halaman | Judul dokumen | Isi utama | Tanda tangan |
|---|---|---|---|
| Pemakaian | Bukti Pemakaian Bahan | Gudang, divisi, shift; baris bahan, mesin, produk, lembar, berat dipakai | Petugas Gudang, Penerima (Produksi), Mengetahui |
| Transfer | Bukti Transfer Antar Gudang | Gudang asal dan tujuan; baris bahan, status stok, berat | Pengirim, Penerima, Mengetahui |
| Retur produksi | Bukti Retur Produksi | Gudang, divisi; bahan dikeluarkan, kembali sebagai, kualitas, dampak stok, berat | Pengembali, Petugas Gudang, Mengetahui |
| Konversi | Bukti Konversi Bahan | Gudang, bahan asal; bahan hasil, berat, porsi; ringkasan asal, hasil, afalan, rendemen | Petugas Gudang, Mengetahui |
| Opname dan penyesuaian | Berita Acara Opname, Koreksi, Afalan, Pindah Status, atau Saldo Awal (menurut jenis) | Kolom menyesuaikan jenis: stok sistem, hitung fisik, selisih; atau penyesuaian dan alasan; atau status asal dan tujuan | Opname: Petugas Hitung, Kepala Gudang, Mengetahui; jenis lain: Petugas Gudang, Mengetahui |

Alasan stok minus (bila ada) ikut dicetak di rincian dokumen. Draft dan dokumen batal ditolak (403). Unduhan dicatat di `trx_audit_logs` dengan `action = 'export'`.

---

## 4. `trx_shipments` dan `trx_shipment_lines` (kiriman / kontainer)

Dari file order YOTO terlihat satu kontainer (misalnya `SLPT260915-3`) bisa berisi barang untuk beberapa kontrak **dan beberapa gudang** (AA LOCAL dan BLG). Karena itu **baris kiriman menunjuk ke baris PO dan membawa gudang tujuannya sendiri**, bukan header kiriman.

### Header

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `supplier_id` | FK | ✓ | YOTO |
| `shipment_ref` | varchar(40) | ✓ | `SLPT260915-3` |
| `container_no` | varchar(20) | | `DFSU1148871` |
| `bl_no` | varchar(40) | | |
| `customs_aju_no` | varchar(40) | | `999549` |
| `etd_date`, `eta_date` | date | | |
| `arrival_date` | date | | Tanggal tiba di pelabuhan / gudang |

Status kiriman (`planned`, `in_transit`, `arrived`, `received`) dihitung dari tanggal dan penerimaan: `planned` (belum ETD), `in_transit` (sudah ETD), `arrived` (`arrival_date` terisi), `received` (semua baris sudah diterima penuh).

### Baris

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `shipment_id` | FK | ✓ | |
| `po_line_id` | FK | ✓ | Baris PO yang dipenuhi |
| `material_id` | FK | ✓ | Otomatis dari baris PO |
| `warehouse_id` | FK | ✓ | Gudang tujuan baris ini (default dari divisi baris PO) |
| `packing_list_kg` | numeric(14,3) | ✓ | Berat menurut packing list |
| `pieces` | integer | | |

Kiriman dipakai untuk widget **Kedatangan 30 hari** dan memperkirakan kapan sisa order tiba.

---

## 5. `trx_receipts` dan `trx_receipt_lines` (penerimaan)

Penerimaan dibuat **per gudang**. Satu kiriman yang berisi barang untuk dua gudang menghasilkan dua penerimaan.

### Header

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `warehouse_id` | FK | ✓ | AA |
| `source` | enum | ✓ | `import_shipment`, `local_supplier`, `other`. Retur dari produksi memakai dokumen sendiri (RET-*) |
| `shipment_id` | FK, nullable | | Wajib jika `import_shipment` |
| `supplier_id` | FK, nullable | | Wajib jika dari supplier |
| `delivery_note_no` | varchar(40) | | Surat jalan / DO |

### Baris

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `receipt_id` | FK | ✓ | |
| `material_id` | FK | ✓ | |
| `po_line_id` | FK, nullable | | Untuk mengurangi sisa order |
| `shipment_line_id` | FK, nullable | | Untuk membandingkan dengan packing list. Gudang baris kiriman harus sama dengan gudang penerimaan |
| `received_kg` | numeric(14,3) | ✓ | Hasil timbang |
| `pieces` | integer | | |
| `quality` | enum | ✓ | `good`, `reject` |
| `quality_note` | varchar(160) | | Square, wave, goresan, dll. |

- Penerimaan dari kiriman impor: form terisi otomatis dari baris kiriman untuk gudang itu, petugas tinggal mengisi berat timbang.
- Selisih timbang vs packing list lebih dari **toleransi** (awal 1%, pengaturan `receipt_variance_pct`) ditandai di layar dan di laporan.
- Barang `reject` tetap masuk buku stok dengan status stok `reject`, sehingga tidak dihitung sebagai stok siap pakai. Barang `reject` tetap mengurangi sisa order.
- Bahan yang sama dari asal berbeda (impor / Alumindo) digabung dalam satu bahan. Asal terlihat dari supplier di header.

---

## 6. `trx_issues` dan `trx_issue_lines` (pemakaian)

Laporan pemakaian gudang sekarang: satu baris per tanggal, kolom per mesin, per divisi. Maka satu dokumen = satu tanggal + gudang + divisi, dan mesin ada di **baris**.

### Header

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `warehouse_id` | FK | ✓ | AA |
| `division_id` | FK | ✓ | AA YAPAN |
| `shift` | smallint, nullable | | 1, 2, 3 |

### Baris

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `issue_id` | FK | ✓ | |
| `material_id` | FK | ✓ | |
| `machine_id` | FK, nullable | | Mesin / pos pemakaian (Press, Pounch, Teko) |
| `issued_kg` | numeric(14,3) | ✓ | |
| `pieces` | integer | | |
| `product_id` | FK, nullable | | Produk tujuan, **opsional** di phase 1 (laporan sekarang tidak mencatatnya) |
| `component` | string(10), nullable | | Komponen BOM yang dipakai (`strainer`, `lid`, `body`, dan seterusnya). Hanya bisa diisi bila `product_id` terisi |

**Aturan komponen dan BOM:**
- Pilihan komponen diambil dari BOM produk itu di divisi pada header dokumen. Mengganti produk mengosongkan komponen yang tidak ada di BOM produk baru.
- Memilih komponen mengisi bahan otomatis bila komponen itu hanya punya satu bahan di BOM. Bila ada beberapa bahan, user memilih sendiri.
- Bahan di luar BOM **tetap boleh disimpan**, karena bahan pengganti kadang dipakai di lapangan. Baris itu hanya diberi peringatan kuning di kolom Keterangan.
- Komponen tanpa produk, atau komponen yang tidak ada di BOM, ditolak saat menyimpan.

**Aturan stok minus:**
- Pemakaian yang membuat stok sebuah bahan di gudang menjadi minus **ditolak** untuk user biasa (dicek per tanggal, lihat bagian 2).
- Super user bisa tetap memfinalkan dengan alasan wajib (misalnya penerimaan belum diinput). Kasus ini muncul di widget **Perlu tindakan** sampai stoknya kembali tidak minus.
- Pemakaian hanya mengambil stok `good`. Stok `reject` keluar lewat penyesuaian `scrap` atau kembali menjadi `good` lewat `reclass` (super user).

---

## 7. `trx_transfers` dan `trx_transfer_lines` (pindah antar gudang)

Untuk pindah bahan antar gudang, misalnya A3 ↔ A3-MKD. Dibuat sebagai transaksi sendiri supaya **tidak dihitung sebagai pemakaian** dan tidak menggelembungkan rata-rata pemakaian.

### Header

| Kolom | Tipe | Wajib | Contoh |
|---|---|:-:|---|
| `from_warehouse_id` | FK | ✓ | A3 |
| `to_warehouse_id` | FK | ✓ | A3-MKD |

`from_warehouse_id` dan `to_warehouse_id` harus berbeda. Aturan akses: dibuat dan difinalkan oleh user gudang asal.

### Baris

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `transfer_id` | FK | ✓ | |
| `material_id` | FK | ✓ | |
| `qty_kg` | numeric(14,3) | ✓ | |
| `stock_status` | enum | ✓ | `good`, `reject` |

Finalisasi menulis dua gerakan ke buku stok: `transfer_out` (−) di gudang asal dan `transfer_in` (+) di gudang tujuan, dengan tanggal yang sama. Aturan stok minus berlaku di gudang asal. Periode terkunci di salah satu gudang menolak dokumen.

---

## 7A. `trx_conversions` dan `trx_conversion_lines` (konversi bahan)

Untuk mengubah satu bahan menjadi ukuran lain di gudang yang sama, misalnya circle 0,4 × 295 diplong (pinggir dipotong) menjadi 0,4 × 285. Dibuat sebagai transaksi sendiri supaya **tidak dihitung sebagai pemakaian**. Satu bahan asal boleh menjadi beberapa bahan hasil.

### Header

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `warehouse_id` | FK | ✓ | Gudang asal dan hasil (sama) |
| `source_material_id` | FK | ✓ | Bahan yang final |
| `stock_status` | enum | ✓ | `good`, `reject`. Berlaku untuk bahan asal dan hasil |
| `source_kg` | numeric(14,3) | ✓ | Berat bahan asal, harus lebih dari 0 |
| `scrap_kg` | numeric(14,3) | otomatis | `source_kg` dikurangi jumlah `result_kg`. Dihitung ulang saat simpan dan saat finalisasi |

### Baris

| Kolom | Tipe | Wajib | Keterangan |
|---|---|:-:|---|
| `conversion_id` | FK | ✓ | |
| `material_id` | FK | ✓ | Bahan hasil. Tidak boleh sama dengan bahan asal dan tidak boleh kembar dalam satu dokumen |
| `result_kg` | numeric(14,3) | ✓ | Lebih dari 0. Jumlah semua baris tidak boleh melebihi `source_kg` |

Finalisasi menulis `conversion_out` (−`source_kg`, `ref_table = trx_conversions`) untuk bahan asal dan satu `conversion_in` (+`result_kg`, `ref_table = trx_conversion_lines`) per baris hasil. Afalan tidak ditulis ke buku stok karena bukan stok. Aturan stok minus berlaku untuk bahan asal.

---

## 8. `trx_adjustments` dan `trx_adjustment_lines` (opname dan koreksi)

### Header

| Kolom | Tipe | Wajib | Nilai |
|---|---|:-:|---|
| `warehouse_id` | FK | ✓ | |
| `type` | enum | ✓ | `opening` (saldo awal), `stock_count` (opname), `correction`, `scrap` (afalan/rusak), `reclass` (pindah status good ↔ reject) |

### Baris

| Kolom | Tipe | Keterangan |
|---|---|---|
| `material_id` | FK | |
| `stock_status` | enum | `good`, `reject`. Opname dan koreksi dilakukan per ukuran **dan** per status |
| `to_stock_status` | enum, nullable | Hanya untuk `reclass`: status tujuan |
| `system_kg` | numeric(14,3) | Stok menurut sistem pada `doc_date`. **Dihitung ulang otomatis saat finalisasi**, bukan saat dokumen dibuat |
| `counted_kg` | numeric(14,3) | Hasil hitung fisik (untuk `opening` dan `stock_count`) |
| `adjust_kg` | numeric(14,3) | Selisih bertanda. Otomatis = `counted − system` untuk opname, diisi langsung untuk koreksi. Untuk `reclass`, jumlah yang dipindah (positif) |
| `reason` | varchar(160) | Wajib untuk `correction` dan `scrap` |

`reclass` menulis dua gerakan: − di status asal, + di status tujuan. `opening` hanya boleh satu per gudang dan hanya boleh difinalkan sebelum ada gerakan stok lain di gudang itu.

Hanya **super user** dan **administrator** yang bisa memfinalkan penyesuaian. User biasa boleh menyiapkan draft opname.

---

## 9. `trx_stock_ledger` (buku stok)

Satu baris = satu gerakan stok. **Hanya ditulis oleh sistem** saat finalisasi, edit dokumen final, atau batal. Tidak pernah diubah atau dihapus.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint, PK | |
| `txn_date` | date | Tanggal kejadian (dari dokumen). Jurnal pembalik memakai `txn_date` dokumen asli |
| `posted_at` | timestamptz | Waktu sistem mencatat |
| `warehouse_id` | FK | |
| `material_id` | FK | |
| `stock_status` | enum | `good`, `reject` |
| `qty_kg` | numeric(14,3) | **Bertanda**: + masuk, − keluar |
| `movement_type` | varchar(20) + check | `receipt`, `issue`, `transfer_out`, `transfer_in`, `adjustment`, `conversion_out`, `conversion_in`. Jenis asli dipertahankan juga pada jurnal pembalik |
| `is_reversal` | boolean | true pada jurnal pembalik |
| `division_id` | FK, nullable | Untuk pemakaian per divisi |
| `ref_table` | varchar(40) | `trx_receipt_lines`, `trx_issue_lines`, … |
| `ref_line_id` | bigint | |
| `ref_doc_no` | varchar(30) | Untuk ditampilkan |
| `reverses_ledger_id` | FK, nullable | Diisi pada jurnal pembalik |
| `created_by` | FK | |

Indeks: `(warehouse_id, material_id, txn_date)`, `(material_id, txn_date)`, `(ref_table, ref_line_id)`.

```
Stok saat ini = SUM(qty_kg) per warehouse + material + stock_status
```

Karena jenis gerakan asli dipertahankan, pemakaian bersih = `SUM(qty_kg)` untuk `movement_type = 'issue'` (jurnal pembalik sudah mengurangi sendiri). Gerakan `transfer_*` dan `conversion_*` tidak masuk hitungan pemakaian.

**Perlindungan di database:** aplikasi berjalan dengan role database yang hanya punya `INSERT` dan `SELECT` di tabel ini (role migration terpisah), ditambah trigger yang menolak `UPDATE` dan `DELETE`.

Jika suatu saat datanya sangat besar, boleh ditambah tabel ringkasan `trx_stock_balances` yang diperbarui otomatis. Tetapi buku stok tetap sumber kebenaran.

---

## 10. Tabel pendukung

| Tabel | Isi |
|---|---|
| `trx_period_closings` | Kunci periode (bagian 11) |
| `trx_document_counters` | Penghitung nomor dokumen per jenis, gudang, bulan (bagian 2) |
| `trx_audit_logs` | Log audit: `user_id`, `action`, `table_name`, `record_id`, `old_values` jsonb, `new_values` jsonb, `ip`, `created_at`. Tidak diubah atau dihapus |
| `trx_notifications` | Notifikasi di aplikasi (misalnya close short untuk administrator): `user_id` / `role`, `type`, `message`, `read_at`, `created_at` |
| `trx_edit_locks` | Kunci edit (bagian 13): `lockable_type` (nama tabel), `lockable_id`, `user_id`, `token` halaman, `acquired_at`, `heartbeat_at`. Unik per record. Boleh dikosongkan kapan saja |
| `trx_import_logs` | Log impor Excel (lihat dokumen 03) |
| `trx_usage_history` | Ringkasan pemakaian bulanan sebelum go-live: `warehouse_id`, `material_id`, `period` (`2026-05`), `used_kg`. Hanya untuk rata-rata pemakaian, tidak masuk buku stok |
| `app_settings` | Pengaturan yang bisa diubah administrator, bukan angka di kode: `receipt_variance_pct` (1), `default_lead_time_days` (90), `watch_factor` (1,25) |

---

## 11. Kunci periode: `trx_period_closings`

Hanya berlaku untuk **dokumen yang mengubah stok** (penerimaan, pemakaian, transfer, konversi bahan, opname/koreksi). PO dan kiriman tidak dikunci.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `warehouse_id` | FK | |
| `period` | char(7) | `2026-11` |
| `closed_at`, `closed_by` | | Super user / administrator |
| `reopened_at`, `reopened_by`, `reopen_reason` | | Hanya administrator |

Alur akhir bulan yang disarankan:
1. Semua penerimaan dan pemakaian bulan itu sudah final
2. Opname fisik → dokumen `stock_count` difinalkan
3. Super user mengunci periode
4. Laporan bulanan dianggap final

---

## 12. View untuk dashboard dan MCP

| View | Isi | Rumus utama |
|---|---|---|
| `vw_stock_current` | Stok per gudang, bahan, status | `SUM(qty_kg)` dari buku stok |
| `vw_stock_monthly` | Saldo awal, masuk, keluar, saldo akhir per bulan | |
| `vw_monthly_usage` | Pemakaian per bulan per gudang, divisi, bahan | `SUM(qty_kg)` untuk `movement_type = 'issue'`, dibalik tandanya |
| `vw_open_orders` | Sisa order per baris PO, plus status pemenuhan | `ordered − received_before_golive − received − closed_short` |
| `vw_incoming` | Kiriman dengan ETA 30 hari ke depan, per gudang tujuan | Dari baris kiriman, status `planned` / `in_transit` |
| `vw_receipt_variance` | Selisih timbang vs packing list | Ditandai jika melebihi `receipt_variance_pct` |
| `vw_stock_runway` | Daya tahan stok per bahan per gudang | lihat di bawah |
| `vw_reorder_alert` | Bahan yang minus, di bawah buffer, atau lewat titik order ulang | |
| `vw_material_conversions` | Konversi bahan yang final, satu baris per dokumen: berat asal, jumlah hasil, afalan, persen afalan | `scrap_kg = source_kg − SUM(result_kg)` |
| `vw_material_conversion_results` | Bahan hasil tiap konversi yang final, satu baris per bahan hasil | Jangan menjumlahkan berat asal dari view ini |

**Rumus daya tahan stok dan titik order ulang** (per bahan per gudang):

```
pemakaian_rata2_bulan = total pemakaian 12 bulan penuh terakhir / 12
                        (buku stok + trx_usage_history untuk bulan sebelum go-live)
pemakaian_harian      = pemakaian_rata2_bulan / 30
sisa_order            = open_kg dari baris PO yang bahan dan gudangnya sesuai
daya_tahan_bulan      = (stok_good + sisa_order) / pemakaian_rata2_bulan
titik_order_ulang     = pemakaian_harian × lead_time_days supplier utama + buffer_kg
                        (lead time default bila supplier utama kosong)
status:
  kritis  = stok minus, atau stok_good < buffer, atau (stok + sisa order) < titik_order_ulang
  waspada = (stok + sisa order) < titik_order_ulang × watch_factor (1,25)
  aman    = selain itu
```

Satu aturan ini dipakai di semua tampilan, termasuk dashboard.

**Dashboard per gudang:** dihitung dari rumus yang sama, dengan menjumlahkan semua bahan di gudang itu: total (stok + sisa order) dibagi total pemakaian rata-rata bulanan, dibandingkan dengan total titik order ulang gudang. Halaman detail menampilkan per bahan.

Untuk bahan yang belum punya 12 bulan riwayat, pakai rata-rata dari bulan yang tersedia (minimal 3 bulan). Kurang dari itu: tampilkan "riwayat belum cukup". Bahan tanpa pemakaian 12 bulan atau berkelas `dead` tidak dihitung dan tidak muncul di peringatan, hanya di daftar stok dengan label "Tidak ada pemakaian 12 bulan".

User `erp_readonly` (untuk Claude/MCP) **hanya** diberi akses ke view `vw_` di atas dan di dokumen master data.

---

## 13. Halaman transaksi

| Halaman | Isi utama | User | Super user | Admin |
|---|---|:-:|:-:|:-:|
| Order (PO) | Daftar kontrak, sisa order, detail per baris | user gudang: buat draft PO dengan baris gudangnya, lalu ubah baris divisi gudangnya saja. User tanpa gudang: buat, edit, finalkan | + batal, tutup sisa | semua |
| Kiriman | Daftar kontainer, ETA, isi per kontrak dan gudang | buat, edit, finalkan | + batal | semua |
| Penerimaan | Input timbang, cek vs packing list | buat, edit, finalkan (gudangnya) | + batal | semua |
| Pemakaian | Input harian per divisi dan mesin | buat, edit, finalkan (gudangnya) | + batal, finalisasi minus | semua |
| Transfer | Pindah antar gudang | buat, finalkan (gudang asal) | + batal | semua |
| Konversi bahan | Plong / potong pinggir, afalan otomatis | buat, edit, finalkan (gudangnya) | + batal | semua |
| Opname & koreksi | Hitung fisik, selisih | draft | finalkan, batal | semua |
| Kartu stok | Riwayat gerakan satu bahan di satu gudang | lihat | lihat | lihat |
| Kunci periode | Daftar periode per gudang | | kunci | kunci, buka |

**Kartu stok** (per bahan per gudang) wajib ada sejak phase 1: tanggal, nomor dokumen, masuk, keluar, saldo berjalan. Ini cara paling cepat menelusuri selisih stok.

### Kunci edit (satu record, satu pengedit)

Dokumen transaksi dan dialog edit master (termasuk komponen BOM dan parameter stok) hanya bisa diedit satu orang pada satu waktu, supaya editan tidak saling menimpa.

- Siapa yang pertama membuka dokumen (atau dialog edit) memegang kunci. User lain melihat banner **"Sedang dibuka oleh [nama] sejak [jam]"**, form hanya-baca, dan tidak ada tombol timpa. Di daftar dokumen, nomor yang sedang dibuka diberi penanda yang sama. Di master, dialog edit tidak terbuka dan muncul toast berisi nama pemegang.
- Server memeriksa kunci pada setiap simpan, hapus, batal, nonaktifkan. Tampilan hanya-baca hanyalah kemudahan, bukan pengaman.
- Halaman yang terbuka mengirim denyut tiap 30 detik. Kunci lepas saat halaman ditutup, saat draft dihapus atau dialog ditutup, dan otomatis 2 menit setelah denyut berhenti (tab mati, koneksi putus). Tab yang masih terbuka tanpa aktivitas tetap memegang kunci.
- User yang menunggu otomatis mendapat kunci begitu pemegangnya selesai, dan isi dokumen dimuat ulang. User yang sama yang membuka dokumen di tab lain mengambil kunci dari tab lamanya, dan tab lama menjadi hanya-baca.
- Administrator dan Super User bisa **Ambil alih** dari banner dokumen, atau melepas paksa dari menu **Kunci edit**. Perubahan pemegang yang belum disimpan hilang, dan tindakannya tercatat di log audit (`lock_takeover`).
- Draft buatan Claude tidak diubah lewat MCP selama dibuka manusia di ERP.

---

## 14. Go-live: data awal

| Data | Cara | Catatan |
|---|---|---|
| Stok awal | Dokumen `opening` per gudang, dari opname fisik per ukuran dan status pada tanggal go-live | Satu-satunya saldo awal stok |
| Order yang masih berjalan | Impor dari file GEL/SLPT (YOTO) dan file SHENMA/Ningbo Jinyi | Lihat catatan di bawah |
| Kiriman yang belum tiba | Diisi dari jadwal ETD/ETA yang diketahui | |
| Kontainer sudah tiba tapi belum dibongkar | Dicatat sebagai kiriman dengan `arrival_date` terisi. Penerimaannya dibuat **setelah** go-live seperti biasa, dan **tidak** dihitung di opname stok awal | |
| Riwayat pemakaian | Impor ringkasan bulanan dari file gudang (lokal.xls, yapan.xls) ke `trx_usage_history` | Hanya untuk rata-rata pemakaian, tidak masuk buku stok |

**Catatan impor order berjalan:** penerimaan sebelum go-live **tidak** dibuat sebagai dokumen penerimaan (barangnya sudah terhitung di stok awal). Baris PO diberi `received_before_golive_kg`, sehingga:

```
open_kg = ordered_kg − received_before_golive_kg − received_kg − closed_short_kg
```

Sisa order lama dari file order: AIII ±105 t (SLPT260210), AA LOCAL ±71 t, BLG ±31 t, AA YAPAN ±11 t (jumlah ±218 t; angka awal ±227 t perlu dicek, selisih ±9 t). Dikonfirmasi ke YOTO per kontrak sebelum go-live: masih dikirim, atau langsung ditutup (close short).

---

## 15. Kriteria selesai

- [ ] Dokumen draft tidak mengubah stok, finalisasi mengubah stok, batal membalik stok
- [ ] Edit dokumen final menghasilkan jurnal pembalik + jurnal baru, bukan mengubah buku stok
- [ ] Buku stok tidak bisa diubah atau dihapus lewat aplikasi (uji juga di level database dengan permission)
- [ ] Satu kiriman bisa berisi baris dari beberapa kontrak dan beberapa gudang, dan menghasilkan beberapa penerimaan
- [ ] Sisa order berkurang otomatis saat penerimaan final (termasuk reject), dan bisa ditutup oleh super user dengan alasan
- [ ] Pemakaian yang membuat stok minus (di tanggal mana pun sejak dokumen) ditolak untuk user biasa
- [ ] Dua finalisasi bersamaan pada bahan dan gudang yang sama tidak sama-sama lolos
- [ ] Transfer antar gudang menulis dua gerakan dan tidak masuk hitungan pemakaian
- [ ] Periode terkunci menolak transaksi stok baru, edit, dan batal; PO dan kiriman tidak terpengaruh
- [ ] Nomor dokumen dibuat saat finalisasi, tidak ada nomor kembar dan tidak ada celah
- [ ] Kartu stok menampilkan saldo berjalan yang sama dengan `vw_stock_current`
- [ ] Semua view di bagian 12 tersedia dan bisa dibaca `erp_readonly`
- [ ] Dashboard memakai aturan status yang sama dengan `vw_reorder_alert`
- [ ] Tes otomatis (Pest) untuk alur finalisasi, edit, batal, transfer, dan stok minus

---

## 16. Yang masih perlu dipastikan

1. Toleransi selisih timbang vs packing list: 1% sudah sesuai? (pengaturan, bisa diubah)
2. Apakah ada reject yang tetap dipakai produksi untuk produk kelas rendah
3. Status sisa order lama per kontrak ke YOTO
4. Selisih ±9 t pada total sisa order lama (±218 t dari rincian vs ±227 t)
5. Penanggung jawab data BOM per divisi
