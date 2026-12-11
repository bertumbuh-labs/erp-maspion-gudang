# 02 · Master Data

Master data adalah data acuan yang dipilih saat membuat dokumen. Menu: **Master data**. Halaman utama menampilkan kartu per jenis master beserta jumlah yang aktif. Klik kartu untuk membuka daftarnya.

## 1. Pola yang sama di semua daftar master

- Kolom **Cari**, filter **status** (default menampilkan yang **aktif**), dan tombol **Tambah**.
- **Tambah / Edit**: jendela isian (dialog). Isi lalu **Simpan**; toast "… disimpan." muncul.
- **Nonaktifkan / Aktifkan**: master nonaktif **tidak muncul** di pilihan saat membuat dokumen baru, tetapi dokumen lama tetap utuh. Semua level boleh.
- **Hapus**: hanya **Super User** dan **Administrator**, dan hanya untuk data yang **belum pernah dipakai**. Bila sudah dipakai, muncul "Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja."
- **Ekspor**: mengunduh daftar sebagai file **CSV** (dipisah titik koma, bisa dibuka di Excel).
- Tidak ada impor Excel di layar. Data awal dimuat pengembang.
- Kolom **Kode** otomatis huruf besar dan harus unik.

Urutan mengisi bila membuat dari nol: Gudang → Divisi → Supplier → Alloy → Temper → Bahan baku → Parameter stok → Mesin → Kelompok produk → Produk → BOM.

## 2. Jenis master

| Master | Isi | Isian utama |
|---|---|---|
| **Gudang** | Gudang fisik: AA, A3, A3-MKD, BLG | Kode, Nama, Lokasi, Catatan |
| **Divisi** | Pemakai/pemesan bahan. Satu gudang bisa melayani beberapa divisi | Kode, Nama, Gudang, **Tulisan di kolom PO** (nama lain yang muncul di file supplier), Catatan |
| **Supplier** | Pemasok | Kode, Nama resmi, Negara (2 huruf: CN, ID), Jenis (impor/lokal), Mata uang, Awalan nomor kontrak, **Lead time (hari)**, Syarat pembayaran, **Di bawah supplier** (induk), kontak |
| **Alloy** | Paduan aluminium | Kode, Nama, **Density (g/cm³)** |
| **Temper** | Kekerasan bahan | Kode, Nama, alias |
| **Bahan baku** | Spesifikasi bahan (inti) | Lihat bagian 3 |
| **Mesin** | Mesin / pos pemakaian per divisi | Kode, Nama, Divisi |
| **Kelompok produk** | Panci, Teko & ketel, Dandang, Loyang, Baskom, dan lainnya | Kode, Nama |
| **Produk** | Barang jadi, **satu nama baku untuk semua divisi** (contoh DANDANG EKONOMI 36) | Kode, Nama baku, Kelompok, Ukuran, Status nama. Divisi pembuat tercatat otomatis dari BOM |

### Divisi per gudang (data yang ada)

| Gudang | Divisi |
|---|---|
| AA | AA Local (`AA-LOCAL`), AA Yapan (`AA-YAPAN`), Divisi lain (`OTHER`, penampung kode AA, AMI, SS, PLASTIC) |
| A3 | Aluminium III (`AIII`) |
| A3-MKD | A3 Mikado (`A3-MIKADO`) |
| BLG | BLG Metal Ware (`BLG`) |

### Mesin per divisi (data yang ada)

AA Yapan: Mesin Press, Mesin Pounch, Teko. AA Local: Mesin Press, Mesin Pound, Tumbuk. Mesin untuk A3 dan BLG belum dikonfirmasi gudang (jadi di Pemakaian kolom Mesin untuk divisi itu kosong sampai mesinnya ditambahkan di master).

### Supplier (data yang ada)

| Kode | Keterangan singkat |
|---|---|
| YOTO | Impor, awalan kontrak SLPT, lead time 90 hari |
| SHENMA | Impor, awalan CM46, lead time 150 hari |
| NINGBO-JINYI | Impor, awalan CM46, lead time 150 hari, **di bawah SHENMA** (nama beda di kontrak/invoice) |
| LANREN | Impor, awalan HXF / LJY |
| CHIMA, HENAN-YONGYANG | Impor, data order sedikit |
| INTIBUMI | Lokal (IDR), SKBDN |
| ALUMINDO | Lokal (IDR); akhiran `/AL` pada kode stok lama |

- **Mata uang** disimpan dengan kode ISO: `USD`, `CNY`, `IDR`. Di layar `CNY` ditulis **RMB**.
- **Lead time kosong** = sistem memakai **lead time default 90 hari** (ditandai "Default" di daftar).
- **Di bawah supplier** dipakai bila satu supplier sebenarnya bagian dari supplier lain, sehingga laporan bisa digabung.

## 3. Bahan baku

Menu **Master data → Bahan baku**. Satu baris = satu spesifikasi unik.

### Cara menambah bahan baru

1. Klik **Tambah**.
2. Pilih **Bentuk**: Circle, Coil, Sheet (per kg), Sheet (lembar persegi), Oval, atau Lainnya.
3. Pilih **Alloy** dan **Temper**, isi **Tebal (mm)**.
4. Isi ukuran sesuai bentuk:
   - Circle: **Diameter**
   - Coil: **Lebar** (lebar strip)
   - Sheet (lembar persegi) / Oval: **Lebar** dan **Panjang**
   - Sheet (per kg) / Lainnya: tidak perlu ukuran
5. Pilih **Jenis cor** CC atau DC (wajib untuk bahan baru). Opsional: **Kode lama gudang** (boleh lebih dari satu, dipisah koma, supaya bahan tetap bisa dicari dengan kode kebiasaan gudang) dan Catatan.
6. Lihat **pratinjau**: kode, nama tampilan, dan berat per lembar muncul otomatis sebelum disimpan.
7. **Simpan**.

### Aturan

- **Kode** dan **nama tampilan** dibuat otomatis dan tidak diketik. Pola kode (angka tanpa nol berlebih, titik sebagai desimal):

| Bentuk | Pola kode | Contoh |
|---|---|---|
| Circle | `{alloy}-{temper}-{tebal}x{diameter}` | `1100-H0-0.50x460` |
| Sheet (lembar persegi) | `{alloy}-{temper}-{tebal}x{lebar}x{panjang}` | `3003-H0-2.00x500x750` |
| Oval | `{alloy}-{temper}-{tebal}x{lebar}x{panjang}-OVAL` | `3003-H0-1.40x425x425-OVAL` |
| Coil | `{alloy}-{temper}-{tebal}xW{lebar}-COIL` | `1100-H14-0.50xW110-COIL` |
| Sheet (per kg) | `{alloy}-{temper}-{tebal}-SHEET` | `1100-H0-0.50-SHEET` |
| Lainnya | `{alloy}-{temper}-{tebal}-OTHER` | |

- **Jenis cor ditulis di belakang kode dan nama**: `1100-H0-0.50x460-CC` dan `1100-H0-0.50x460-DC`, nama `0,50 × 460 · 1100 H0 · CC`. Stok CC dan DC **terpisah** karena keduanya bahan yang berbeda. Bahan boleh hanya ada versi CC atau hanya DC; versi lainnya dibuat bila memang ada barangnya. Bahan lama yang jenis cornya **belum diketahui** tetap memakai kode tanpa akhiran sampai jenisnya diisi.
- **Tidak boleh ada bahan kembar** dengan kombinasi bentuk + jenis cor + alloy + temper + tebal + diameter + lebar + panjang yang sama. Pesan: "Bahan ini sudah ada: {nama} ({kode})." Gunakan bahan yang sudah ada.
- **Bahan baru ditolak bila bahan yang sama tanpa jenis cor sudah ada.** Pesan: "Sudah ada bahan yang sama tanpa jenis cor: {nama} ({kode}). Isi jenis cornya di bahan itu, jangan buat bahan baru." Buka bahan lama itu, pilih jenis cornya, lalu simpan.
- **Berat per lembar** dihitung otomatis hanya untuk Circle, Sheet (lembar persegi), dan Oval, memakai density alloy (lihat `04_STOK_DAN_PERHITUNGAN.md`). Coil, Sheet per kg, dan Lainnya dicatat per kg saja.
- **Berat manual**: centang pilihan berat manual (override) lalu isi **Berat per lembar** dari timbangan bila hasil timbangan gudang berbeda dari rumus. Berat manual tidak ikut berubah saat density diubah.
- **Berat tersimpan**: berat per lembar disimpan saat bahan dibuat. Mengubah density alloy **tidak** mengubah berat bahan yang sudah ada.
- Bahan yang **nonaktif** (mis. temper belum dikenal, ukuran mencurigakan) tidak muncul di pilihan dokumen sampai dicek dan diaktifkan.
- Daftar bahan bisa difilter: **Bentuk, Alloy, Temper, Tebal, Gudang, Kelas pemakaian**, plus pencarian kode/nama/kode lama.

### Halaman detail bahan

Klik bahan untuk membuka detail: **Spesifikasi**, **Dipakai untuk produk** (dari BOM), dan **Parameter stok per gudang**.

## 4. Parameter stok per bahan per gudang

Di detail bahan, bagian **Parameter stok per gudang**, tombol **Tambah**. Satu bahan hanya boleh punya **satu** parameter per gudang ("Parameter untuk gudang ini sudah ada. Edit yang lama.").

| Isian | Arti |
|---|---|
| **Gudang** | Gudang tempat bahan ini disimpan |
| **Kelas pemakaian** | Fast moving, Normal, Slow moving, Tidak bergerak |
| **Buffer (kg)** | Stok pengaman. Dipakai untuk menghitung titik order ulang dan status kritis |
| **Kelipatan order (kg)** | Kelipatan order yang wajar (opsional, informasi) |
| **Supplier utama** | Menentukan lead time. Kosong = lead time default 90 hari |

Hanya yang tertera di sini yang diatur manual. Rata-rata pemakaian, stok, titik order ulang, dan daya tahan **dihitung otomatis** (jangan dicari di master).

Bahan berkelas **Tidak bergerak** atau tanpa pemakaian 12 bulan tidak dihitung di peringatan; di halaman Stok berstatus "Tidak dihitung".

## 5. Alloy dan density

- Density semua alloy saat ini **2,70 g/cm³** karena itu angka yang dipakai timbangan gudang (selisih dengan rumus ≤ 1%).
- Hanya administrator yang punya tombol **Hitung ulang berat** per alloy: menghitung ulang berat semua bahan alloy tersebut dari density sekarang (bahan dengan berat manual dilewati). Ada konfirmasi sebelum jalan; hasilnya toast "Berat N bahan dihitung ulang."

## 6. Temper dan penulisan lama

| Kode | Penulisan lain yang sama |
|---|---|
| H0 | H-0, H-O, HO, O, SF |
| H12 | H-12, ¼ |
| H14 | H-14, ½ H |
| H18 | H-18 |

H11, H22, dan T6 dipakai apa adanya. Penulisan yang belum dikenal (WARNA, 1/5 H, FAB) dibuat sebagai temper **nonaktif** sampai gudang memastikan artinya. Akhiran `/IMP` dan `/AL` **bukan** temper (asal bahan).

## 7. Produk dan BOM

**Satu barang jadi = satu nama baku untuk semua divisi.** Contoh: "PC EKO 36" (AA LOCAL) dan "Ekonomi 36" (AIII) adalah satu produk, **DANDANG EKONOMI 36**. Nama lama per divisi dan kode barang jadi (DEKO36 di AA, DEKOB36 di AIII) disimpan sebagai **nama lama** (alias).

Aturan nama produk: **JENIS + VARIAN + UKURAN**, huruf besar, tanpa singkatan jenis (TEKO, bukan TK), ukuran tanpa "cm" (liter ditulis `L`, contoh TEKO AIC 3 L), tanpa nama komponen (bukan "PC EKO 36" atau "SAR EKO 36"). Nama yang sudah dipakai produk lain, atau sudah menjadi nama lama produk lain, ditolak: pakai produk yang ada lalu tambahkan BOM divisinya.

**Status nama:** Baku (sudah pasti), Usulan (wajar tetapi baru dari satu sumber), Perlu dicek (nama hanya ukuran, gabungan beberapa produk, atau singkatan yang belum dikenal). Produk Perlu dicek diimpor apa adanya, dirapikan dari halaman produk.

**Mencari produk:** kotak Cari di daftar produk juga mengenali nama lama dan kode barang jadi. Mengetik "EKO 36" atau "DEKOB36" menemukan DANDANG EKONOMI 36.

Detail produk menampilkan **Komposisi bahan (BOM) per divisi** dalam tab, satu tab per divisi pembuat, lalu daftar **Nama lama dan kode barang jadi**.

- Pilih tab divisi, lalu tombol **Tambah** komponen: **Komponen** (Body, Tutup, Sarangan, Pantat, Pegangan, Tengahan, Bawahan, Lepek, Mulut teko, Lainnya), **Bahan**, **Lembar per unit**, **Susut (%)** (opsional, hanya analisis), Catatan.
- **Tambah divisi** (di samping tab) untuk divisi yang juga membuat produk ini. Bila BOM divisi baru masih kosong, tombol **Salin BOM dari …** menyalin BOM divisi lain supaya tidak mengetik ulang.
- BOM bisa **berbeda per divisi**. Contoh DANDANG EKONOMI 36: body sama (0,65 × 680), tetapi sarangan dan tutup AA LOCAL memakai temper H0, AIII memakai H12.
- Kebutuhan circle per unit produk = **Lembar per unit × berat per lembar bahan**, memakai BOM divisi yang memproduksi.
- Satu ukuran circle boleh dipakai banyak produk, dan satu produk boleh butuh beberapa circle (body, tutup, dan lain-lain).
- Lembar per unit masih **1** untuk semua produk (file gudang tidak mencatat jumlah lembar). Perlu dirapikan bertahap oleh penanggung jawab tiap divisi.
- **Produk tidak wajib** diisi saat mencatat pemakaian (kolom Produk di Pemakaian opsional).

## 8. Pertanyaan umum master data

**Bahan yang saya cari tidak muncul saat membuat dokumen.** Kemungkinan bahan nonaktif, atau kata kunci terlalu umum (hanya 12 teratas yang tampil). Cek di Master data → Bahan baku dengan filter status "nonaktif".

**Mesin tidak muncul di Pemakaian.** Mesin difilter oleh divisi. Pilih Divisi dulu. Bila "Divisi ini belum punya mesin", tambahkan mesinnya di Master data → Mesin.

**Produk tidak muncul di Pemakaian.** Sama: produk difilter menurut divisi pembuatnya. Produk muncul bila divisi itu punya BOM untuk produk tersebut (atau divisinya ditambahkan di halaman produk).

**Saya salah membuat bahan, bagaimana?** Edit bahan (semua level), atau nonaktifkan. Hapus hanya bila belum dipakai dan hanya Super User/Administrator.

**Kenapa dua bahan beda kode lama tapi sama ukuran?** Bahan dengan spesifikasi sama digabung menjadi satu; kode lama dikumpulkan di kolom **Kode lama gudang**. Pengecualiannya CC dan DC: keduanya tetap dua bahan dengan stok masing-masing.

**Bahan DC ditolak karena "sudah ada", padahal yang ada CC.** Jenis cor sekarang membedakan bahan, jadi bahan DC boleh dibuat berdampingan dengan CC. Bila masih ditolak, kemungkinan sudah ada bahan DC dengan ukuran itu, atau bahan sama yang jenis cornya masih kosong. Pesan di layar menunjuk bahan yang bentrok.
