# 03 · Alur Transaksi (Langkah demi Langkah)

## 1. Gambaran alur barang

```
Order (PO) ke supplier ─▶ Kiriman / kontainer ─▶ Penerimaan di gudang ─▶ Pemakaian ke produksi
                                                         │
                                  Transfer antar gudang ─┤
                                  Konversi bahan (plong) ┤
                                  Opname & koreksi ──────┘   (semuanya masuk ke Buku stok)
```

- **PO** dan **Kiriman** hanya rencana: **tidak mengubah stok**.
- **Stok hanya berubah** lewat **Penerimaan, Pemakaian, Transfer, Konversi bahan, dan Opname & koreksi**.
- Satu kiriman bisa berisi barang untuk beberapa kontrak dan beberapa gudang, sehingga satu kiriman bisa menghasilkan **beberapa dokumen Penerimaan** (satu per gudang).

## 2. Langkah umum semua dokumen

1. Buka menu jenis dokumen, klik **Tambah / Baru**.
2. Isi **header** (tanggal, gudang, dan lain-lain).
3. Isi **baris** (bahan dan berat). **Tambah baris** untuk bahan berikutnya.
4. Pilih salah satu:
   - **Simpan draft**: disimpan dulu, belum final, boleh diubah dan dihapus.
   - **Finalkan**: menjadi final. Muncul konfirmasi "Dokumen mendapat nomor final … dan stok langsung berubah …". Setelah **Finalkan**, nomor resmi muncul dan (untuk dokumen stok) stok langsung berubah.
5. Bila finalisasi ditolak (mis. stok kurang), draft **tetap tersimpan** dan alasannya ditampilkan: "Draft tersimpan, tetapi belum final: …". Perbaiki lalu finalisasi lagi dari draft itu.
6. **Hapus draft** tersedia hanya untuk draft. Dokumen **final tidak bisa dihapus**, hanya **dibatalkan** oleh Super User/Administrator (lihat `05_PERIODE_BATAL_EDIT.md`).

**Tanggal dokumen = tanggal kejadian**, bukan tanggal input. Tanggal ini menentukan bulan nomor dokumen, periode kunci, dan kartu stok.

Informasi di bawah tiap baris membantu: mis. di Pemakaian muncul "Stok good saat ini: …", di Penerimaan "Packing list: … kg · Selisih …%".

## 3. Order (PO)

Menu **Order (PO)**. Satu PO = satu kontrak ke satu supplier, berisi banyak baris per divisi dan bahan.

**Header:** Supplier, **No. kontrak** (mis. SLPT260915; harus unik per supplier), Urutan order, Tanggal order, **ETD**, **Mata uang** (USD, CNY (RMB), IDR), Termin pembayaran, No. L/C, Catatan.

**Baris:** No. baris (unik dalam PO), **Divisi** (pemesan), **Bahan**, **Dipesan (kg)**, **Harga per ton** (opsional), **Sudah diterima sebelum go-live (kg)** (isi bila sebagian pesanan sudah datang sebelum sistem dipakai; default 0).

- Bahan yang sama untuk dua divisi dalam satu kontrak ditulis di **baris terpisah**.
- **Sisa order** per baris = Dipesan − Sudah diterima sebelum go-live − Diterima (penerimaan final) − Ditutup. Tampil di bagian **Sisa order per baris** pada dokumen PO yang sudah final, dengan status: Belum diterima, Sebagian, Selesai, Ditutup.
- Barang **reject** yang diterima **tetap mengurangi** sisa order (barangnya sudah datang). Bila supplier mengganti, tambah baris PO baru atau naikkan jumlah dipesan.

### Tutup sisa order (Super User / Administrator)

Dipakai bila sisa pesanan pasti tidak akan dikirim supplier. Di PO yang sudah final, klik **Tutup sisa** pada barisnya, isi **Jumlah yang ditutup (kg)** (tidak boleh melebihi sisa) dan **Alasan** (wajib). Isi **0** untuk membuka kembali. Administrator mendapat **notifikasi** tentang penutupan itu. Tombol berubah menjadi **Ubah penutupan** untuk baris yang sudah ditutup.

### Unduh PDF atau Excel untuk supplier

Di PO yang sudah **Final**, tombol **PDF** dan **Excel** muncul di kanan atas dokumen. Berkasnya memakai kop PT Maspion (logo, alamat, telepon, email) dan berisi supplier, nomor PO dan kontrak, tanggal, ETD, mata uang, termin pembayaran, baris pesanan (jumlah dalam MT, harga per MT, nilai), total, catatan, dan kotak tanda tangan. Bahasa dokumen mengikuti supplier: Indonesia untuk supplier lokal, Inggris untuk supplier luar negeri. Excel memakai rumus untuk nilai dan total, jadi tetap bisa dikoreksi sebelum dikirim. PO yang masih draft atau sudah batal tidak bisa diunduh. Setiap unduhan tercatat di log audit.

### Batal PO

Super User/Administrator. Ditolak bila PO sudah dipakai di Kiriman: "PO tidak bisa dibatalkan karena sudah dipakai di kiriman. Batalkan kirimannya lebih dulu."

## 4. Kiriman (kontainer)

Menu **Kiriman**. Mencatat pengiriman fisik dari supplier dan isinya menurut packing list.

**Header:** Supplier, **Referensi kiriman** (mis. SLPT260915-3; unik per supplier), No. kontainer, No. B/L, No. aju bea cukai, Tanggal dokumen, **ETD**, **ETA**, **Tanggal tiba**, Catatan.

**Baris:** **Baris PO** (dari PO supplier itu yang sudah final), **Bahan** (harus sama dengan bahan di baris PO), **Gudang tujuan** (per baris, jadi satu kontainer bisa ke banyak gudang), **Packing list (kg)**, Lembar (opsional).

- Semua baris harus menunjuk ke PO **yang sudah final** dan milik supplier yang dipilih.
- Status perjalanan (dihitung otomatis, tampil di dokumen yang sudah final): **Direncanakan** (belum berangkat), **Dalam perjalanan** (ETD sudah lewat), **Tiba** (Tanggal tiba terisi), **Diterima** (semua baris sudah diterima penuh).
- Isi **Tanggal tiba** saat kontainer sudah sampai tetapi belum dibongkar.
- Bagian **Penerimaan kiriman** menampilkan packing list vs diterima per baris dan daftar dokumen penerimaan yang terkait.
- Batal kiriman ditolak bila sudah dipakai di penerimaan: batalkan penerimaannya lebih dulu.
- Kiriman tidak mengubah stok. Stok baru bertambah saat **Penerimaan** difinalkan.

## 5. Penerimaan (GR)

Menu **Penerimaan**. Mencatat bahan yang **benar-benar tiba dan ditimbang** di gudang. Ini yang menambah stok.

**Header:**

| Isian | Keterangan |
|---|---|
| Tanggal terima | Tanggal bahan diterima |
| Gudang | Gudang penerima (default gudang user) |
| **Sumber** | **Kiriman impor**, **Supplier lokal**, **Lainnya**. Retur dari produksi lewat menu Retur produksi (RET-*) |
| Supplier | Wajib untuk sumber Kiriman impor dan Supplier lokal |
| **Kiriman** | Wajib untuk sumber Kiriman impor; hanya kiriman final yang punya isi untuk gudang ini |
| No. surat jalan | Opsional |
| Catatan | Opsional |

**Baris:** Bahan, **Baris kiriman** (bila dari kiriman), **Baris PO**, **Berat timbang (kg)** (wajib, > 0), Lembar (opsional), **Kualitas** (Baik / Reject), Catatan kualitas (mis. square, wave, goresan).

**Cara mencatat penerimaan kiriman impor:**
1. Penerimaan → Baru. Tanggal terima dan Gudang.
2. Sumber = **Kiriman impor**, pilih **Supplier**, lalu **Kiriman**.
3. Baris otomatis terisi dari packing list kiriman untuk gudang itu. **Berat timbang dibiarkan kosong**: isi dengan hasil timbang.
4. Cek informasi per baris: "Packing list: … kg" dan "Selisih …%". Bila selisih melebihi toleransi (default **1%**), muncul tanda "melebihi toleransi". Ini peringatan, bukan penghalang.
5. Tandai Kualitas **Reject** untuk bahan yang jelek, dan isi Catatan kualitas.
6. **Finalkan**.

**Penerimaan dari supplier lokal / lainnya:** pilih Sumber yang sesuai; Baris PO opsional (isi bila ingin mengurangi sisa order PO).

**Aturan penting:**
- Berat timbang harus > 0.
- Bahan pada baris harus sama dengan bahan di baris PO atau baris kiriman yang dipilih.
- Gudang baris kiriman harus sama dengan gudang penerimaan ("Gudang baris kiriman harus sama dengan gudang penerimaan.").
- **Isi lembar tanpa berat** (untuk circle/sheet lembar persegi/oval): sistem mengusulkan berat = lembar × berat per lembar bahan. Itu hanya **usulan**; ganti dengan hasil timbang bila berbeda. Usulan tidak ditimpa bila berat sudah diisi.
- Barang **Reject** tetap masuk buku stok sebagai stok **reject** (tidak dihitung stok siap pakai) dan tetap mengurangi sisa order.
- Bahan yang sama dari asal berbeda (impor / Alumindo) tetap **satu bahan**; asal terlihat dari Supplier di header penerimaan.

## 6. Pemakaian (IS)

Menu **Pemakaian**. Mencatat bahan yang **keluar ke produksi**. Satu dokumen = **satu tanggal + satu gudang + satu divisi**; mesin ada di **baris**.

**Header:** Tanggal pemakaian, Gudang, **Divisi** (hanya divisi milik gudang itu), **Shift** (1/2/3, opsional), Catatan.

**Baris:** **Bahan**, **Mesin** (opsional, hanya mesin milik divisi itu), **Berat dipakai (kg)** (wajib, > 0), Lembar, **Produk (opsional)**.

Langkah: Pemakaian → Baru → pilih tanggal, gudang, divisi → isi baris per bahan dan mesin → Finalkan. Untuk beberapa mesin di hari yang sama, tambah baris per mesin (bahan yang sama boleh ganti mesin).

**Aturan:**
- Pemakaian hanya mengambil stok **Baik (good)**. Stok reject tidak bisa dipakai di sini.
- Bila stok bahan di gudang itu **tidak cukup**, finalisasi **ditolak**: "Stok tidak mencukupi: {bahan} di gudang {kode} (Baik) menjadi {x} kg pada {tanggal}." Yang dicek bukan hanya saldo hari ini, tetapi **setiap tanggal** sejak tanggal dokumen sampai hari ini.
- Biasanya penyebabnya **penerimaan belum diinput**. Input penerimaannya dulu, baru finalkan pemakaian. Lihat saldo di **Kartu stok**.
- **Super User/Administrator** bisa memfinalkan walau stok jadi minus dengan mengisi **"Alasan bila stok menjadi minus"** (kolom itu hanya tampil untuk mereka). Dokumen ditandai "Difinalkan minus. Alasan: …", dan bahan itu muncul sebagai peringatan sampai stoknya kembali normal.
- Pesan lain: "Divisi tidak termasuk gudang yang dipilih.", "Mesin yang dipilih bukan milik divisi ini.", "Produk yang dipilih bukan milik divisi ini.", "Pemakaian belum punya baris bahan."
- Pemakaian harian dipakai untuk **rata-rata pemakaian** (dasar daya tahan stok). Pindah gudang **jangan** dicatat sebagai pemakaian; pakai **Transfer**.

## 7. Transfer

Menu **Transfer**. Memindahkan bahan **antar gudang** (mis. A3 ke A3-MKD). Dibuat sebagai transaksi sendiri supaya **tidak dihitung sebagai pemakaian**.

**Header:** Tanggal transfer, **Gudang asal**, **Gudang tujuan** (harus berbeda), Catatan.
**Baris:** Bahan, **Berat (kg)**, **Status stok** (Baik / Reject). Informasi baris: "Stok di gudang asal: … kg".

- Dibuat dan difinalkan oleh user **gudang asal**.
- Finalisasi menulis dua gerakan di tanggal yang sama: **Transfer keluar** (−) di gudang asal dan **Transfer masuk** (+) di gudang tujuan.
- Aturan stok minus berlaku di **gudang asal**.
- Periode terkunci di **salah satu** gudang menolak dokumen.
- Pesan: "Gudang asal dan tujuan harus berbeda.", "Berat transfer harus lebih dari 0."

## 7A. Konversi bahan (plong / potong pinggir)

Menu **Konversi bahan**. Dipakai bila satu bahan diproses menjadi ukuran lain di gudang yang sama, misalnya circle 0,4 × 295 diplong (pinggirnya dipotong) menjadi circle 0,4 × 285. **Bukan pemakaian**, jadi tidak memengaruhi pemakaian bulanan dan daya tahan stok. Jangan mencatatnya sebagai Pemakaian lalu Penerimaan.

**Header:** Tanggal, Gudang, **Bahan asal**, Status stok (Baik / Reject), **Berat bahan asal (kg)**, Catatan.
**Baris:** **Bahan hasil** dan **Berat hasil (kg)**. Satu bahan asal boleh menjadi beberapa bahan hasil (tambah baris).

- **Afalan = berat asal dikurangi jumlah berat hasil**, dihitung otomatis dan tampil di panel "Ringkasan konversi" (beserta persentasenya). Misalnya asal 5 kg, hasil 4,6 kg, afalan 0,4 kg. Afalan tidak masuk stok.
- Finalisasi menulis gerakan **Konversi keluar** (−) untuk bahan asal sebesar berat asal dan **Konversi masuk** (+) untuk tiap bahan hasil sebesar berat hasilnya, di gudang dan status stok yang sama.
- Semua user boleh membuat dan memfinalkan konversi di gudangnya. Batal tetap hanya Super User/Administrator, dan gerakannya dibalik.
- Aturan stok minus berlaku untuk bahan asal. Periode terkunci menolak dokumen.
- Pesan: "Konversi belum punya bahan hasil.", "Berat bahan asal harus lebih dari 0.", "Bahan hasil tidak boleh sama dengan bahan asal.", "Satu bahan hasil hanya boleh muncul satu kali. Gabungkan beratnya dalam satu baris.", "Jumlah berat hasil tidak boleh melebihi berat bahan asal."
- Bahan hasil harus sudah ada di Master data (mis. circle 0,4 × 285). Bila belum ada, tambahkan dulu di Master data > Bahan.
- Bila ingin mencatat tanpa selisih (hasil = asal), isi berat hasil sama dengan berat asal; afalan menjadi 0.

## 8. Opname & koreksi

Menu **Opname & koreksi**. Menyesuaikan stok sistem dengan kenyataan. **Menyiapkan draft boleh semua user, tetapi memfinalkan hanya Super User/Administrator.**

**Header:** Tanggal, Gudang, **Jenis** (tidak bisa diganti setelah disimpan).

| Jenis | Kapan dipakai | Isian baris utama | Efek |
|---|---|---|---|
| **Saldo awal** | Memasukkan stok awal sistem. **Satu kali per gudang**, hanya boleh difinalkan **sebelum ada gerakan stok lain** di gudang itu | Hasil hitung fisik | Stok = hasil hitung |
| **Opname** | Hitung fisik berkala (akhir bulan) | Hasil hitung fisik (kg) | Selisih = hitung − stok sistem pada tanggal dokumen |
| **Koreksi** | Membetulkan salah catat | Jumlah penyesuaian (+/−), **Alasan wajib** | Stok ditambah/dikurangi sebesar angka bertanda |
| **Afalan / rusak** | Mengeluarkan bahan rusak/afal dari stok | Jumlah (isi **angka positif**), **Alasan wajib** | Stok berkurang sebesar jumlah |
| **Pindah status** | Mengubah Baik ↔ Reject | Status stok (asal), **Menjadi status** (tujuan), jumlah | Mengurangi di status asal, menambah di status tujuan |

Baris punya **Status stok** (Baik/Reject): opname dan koreksi dilakukan **per bahan dan per status**.

- Untuk Opname, baris menampilkan "Stok sistem pada tanggal ini: … kg. Selisih: …". **Stok sistem dihitung ulang saat finalisasi**, jadi angka final bisa berbeda bila ada transaksi masuk di antaranya.
- Pesan: "Hasil hitung fisik wajib diisi untuk setiap baris.", "Alasan wajib diisi untuk koreksi dan afalan.", "Jumlah penyesuaian wajib diisi dan tidak boleh 0.", "Status tujuan harus berbeda dari status asal.", "Gudang ini sudah punya saldo awal yang final. Hanya satu saldo awal per gudang.", "Saldo awal hanya boleh difinalkan sebelum ada gerakan stok lain di gudang ini."
- Reject keluar dari stok lewat **Afalan / rusak** atau kembali Baik lewat **Pindah status**.

## 9. Stok dan Kartu stok (cara membaca)

### Stok
Menu **Stok**: baris per gudang dan bahan dengan kolom stok Baik, stok Reject, order berjalan, daya tahan, dan **Status** (Kritis, Waspada, Aman, Riwayat kurang, Tidak dihitung). Filter: **Cari**, **Gudang**, **Status**, dan opsi menampilkan bahan yang stok/ordernya kosong. User yang terikat gudang otomatis melihat gudangnya dulu. Klik baris untuk menuju kartu stoknya.

### Kartu stok
Menu **Kartu stok**. Pilih **Gudang**, **Bahan**, **Status** (Baik/Reject), dan rentang tanggal **Dari/Sampai**. Hasil: saldo awal, lalu tiap gerakan: tanggal, nomor dokumen (klik untuk membuka), jenis (Penerimaan, Pemakaian, Transfer keluar/masuk, Penyesuaian), **Masuk**, **Keluar**, **Saldo berjalan**, dan saldo akhir. Gerakan hasil pembatalan/pengubahan ditandai sebagai pembalik. Maksimal 500 baris terakhir ditampilkan (saldo awal menyesuaikan). Ini cara tercepat menelusuri **selisih stok**.

## 10. Daftar dokumen dan pencarian

Setiap menu dokumen menampilkan daftar dengan kolom Nomor, Tanggal, kolom khusus jenis, dan Status (Draft / Final / Batal). Gunakan **Cari**, **Status**, **Bulan**, **Gudang**. Draft yang tertinggal perlu difinalkan atau dihapus sebelum akhir bulan, karena **periode tidak bisa dikunci bila masih ada draft** di bulan itu.
