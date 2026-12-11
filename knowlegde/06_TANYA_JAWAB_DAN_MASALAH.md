# 06 · Tanya Jawab dan Pemecahan Masalah

## A. Pesan yang muncul dan artinya

| Pesan | Penyebab | Yang dilakukan |
|---|---|---|
| Username atau password tidak cocok. | Salah ketik. Sistem tidak menyebut mana yang salah | Ketik ulang. Setelah 5 kali salah dalam 1 menit, tunggu 1 menit |
| Akun ini dinonaktifkan. Hubungi administrator. | Akun dinonaktifkan | Hubungi administrator |
| Stok tidak mencukupi: {bahan} di gudang {kode} (Baik) menjadi {x} kg pada {tanggal}. | Finalisasi/edit/batal membuat saldo minus pada tanggal itu | Cek **Kartu stok** bahan itu. Biasanya penerimaan belum diinput atau tanggalnya terlalu lambat |
| Draft tersimpan, tetapi belum final: … | Dokumen baru tersimpan sebagai draft, tetapi finalisasi ditolak karena alasan di belakang titik dua | Perbaiki masalahnya, buka draft, lalu **Finalkan** lagi |
| Periode {YYYY-MM} di gudang {kode} sudah dikunci. Dokumen tidak bisa dibuat, diubah, atau dibatalkan. | Bulan dokumen sudah dikunci | Minta administrator membuka periode, atau pakai tanggal di periode yang masih terbuka bila memang benar |
| Anda hanya bisa mengubah dokumen di gudang Anda sendiri. | Akun terikat ke gudang lain | Minta user gudang tersebut, atau minta administrator mengubah gudang akun |
| Anda tidak punya hak untuk memfinalkan dokumen. | Akun tidak punya hak finalisasi | Hubungi administrator |
| Hanya super user dan administrator yang bisa memfinalkan opname dan koreksi. | Opname/koreksi hanya difinalkan level di atas User | Simpan sebagai draft dan minta Super User memfinalkan |
| Hanya super user dan administrator yang bisa membatalkan dokumen. | Void butuh level Super User ke atas | Minta Super User |
| Alasan pembatalan wajib diisi. | Kolom alasan batal kosong | Isi **Alasan membatalkan** |
| Hanya dokumen draft yang bisa difinalkan. | Dokumen sudah final/batal | Tidak perlu difinalkan lagi |
| Hanya draft yang bisa dihapus. Dokumen final dibatalkan, bukan dihapus. | Mencoba menghapus dokumen final | Gunakan **Batalkan dokumen** (Super User) |
| Pemakaian/Penerimaan/Transfer belum punya baris … | Tidak ada baris bahan | Tambah minimal satu baris |
| Berat … harus lebih dari 0. | Berat nol atau kosong | Isi berat > 0 |
| Divisi tidak termasuk gudang yang dipilih. | Divisi dan gudang tidak cocok | Pilih ulang gudang lalu divisinya |
| Mesin / Produk yang dipilih bukan milik divisi ini. | Mesin/produk milik divisi lain | Pilih divisi yang benar dulu |
| Gudang asal dan tujuan harus berbeda. | Transfer ke gudang yang sama | Ubah gudang tujuan |
| Kiriman wajib diisi untuk penerimaan kiriman impor. | Sumber = Kiriman impor tetapi kiriman kosong | Pilih kiriman, atau ganti Sumber |
| Supplier wajib diisi untuk penerimaan dari supplier. | Sumber Kiriman impor/Supplier lokal tanpa supplier | Pilih supplier |
| Gudang baris kiriman harus sama dengan gudang penerimaan. | Baris kiriman tujuan gudang lain | Buat penerimaan di gudang tujuan yang benar |
| Bahan pada baris … harus sama dengan bahan di baris PO/kiriman. | Bahan tidak cocok dengan baris acuan | Pilih baris PO/kiriman yang bahannya sama |
| Semua baris kiriman harus menunjuk ke PO yang sudah final. | Baris kiriman mengacu PO draft | Finalkan PO dulu |
| Baris PO harus milik supplier yang dipilih. | Supplier kiriman beda dengan supplier PO | Samakan supplier |
| PO tidak bisa dibatalkan karena sudah dipakai di kiriman. | Ada kiriman yang memakai PO | Batalkan kiriman dulu |
| Dokumen tidak bisa dibatalkan karena sudah dipakai di penerimaan. | Ada penerimaan dari kiriman itu | Batalkan penerimaan dulu |
| Jumlah yang ditutup melebihi sisa order (… kg). | Menutup lebih dari sisa | Kecilkan jumlah |
| Alasan penutupan sisa order wajib diisi. | Alasan kosong | Isi alasan |
| Alasan wajib diisi untuk koreksi dan afalan. | Alasan kosong di baris | Isi **Alasan** tiap baris |
| Gudang ini sudah punya saldo awal yang final. | Saldo awal hanya satu kali per gudang | Pakai Opname atau Koreksi |
| Saldo awal hanya boleh difinalkan sebelum ada gerakan stok lain di gudang ini. | Sudah ada transaksi stok | Pakai Opname/Koreksi |
| Bahan ini sudah ada: {nama} ({kode}). | Bahan dengan spesifikasi dan jenis cor yang sama sudah ada | Pakai bahan yang ada |
| Sudah ada bahan yang sama tanpa jenis cor: {nama} ({kode}). | Bahan lama dengan ukuran sama belum punya jenis cor | Buka bahan lama itu, isi jenis cornya, jangan buat bahan baru |
| Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja. | Master sudah dipakai transaksi | Klik **Nonaktifkan** |
| Parameter untuk gudang ini sudah ada. Edit yang lama. | Parameter stok ganda | Edit parameter yang ada |
| Data yang sama sudah ada. Periksa nomor atau referensinya. | No. kontrak / referensi kiriman kembar untuk supplier itu | Ubah nomornya atau buka dokumen yang sudah ada |
| Data ini dipakai dokumen lain, sehingga tidak bisa dihapus atau diubah. | Data terhubung dokumen lain | Batalkan dokumen turunannya dulu |
| Periode tidak valid atau belum berjalan. | Mengunci bulan di masa depan | Pilih bulan yang sudah berjalan |
| Masih ada N dokumen draft … Finalkan atau hapus dulu sebelum mengunci. | Ada draft di bulan itu | Finalkan atau hapus draft dulu |
| Anda tidak bisa menonaktifkan akun sendiri. / Harus ada minimal satu administrator aktif. | Pembatasan akun | Gunakan akun administrator lain |

Bila muncul halaman **403** (akses ditolak), akun Anda tidak punya hak untuk halaman/aksi itu.

## B. Pertanyaan yang sering diajukan

### Login dan akun

**Saya lupa password.** Hubungi administrator; ia akan reset password di Kelola user. Anda menerima password sementara dan wajib menggantinya saat login.

**Kenapa saya langsung diminta ganti password?** Login pertama atau setelah reset selalu memaksa ganti password. Aturan: minimal 10 karakter, ada huruf dan angka.

**Kenapa menu hanya sedikit / tidak ada Kunci periode atau Kelola user?** Menu itu hanya untuk level tertentu (Kunci periode: Super User ke atas; Kelola user: Administrator).

### Mencatat transaksi

**Kenapa tombol Finalisasi tidak ada?** Dokumen sudah final/batal, atau akun tidak punya hak finalisasi. Untuk Opname & koreksi, hanya Super User/Administrator yang punya tombol Finalisasi.

**Kenapa saya tidak bisa mengedit dokumen?** Kemungkinan: dokumen berstatus Batal; dokumen gudang lain; periodenya terkunci; atau (untuk Opname & koreksi difinalkan) Anda bukan Super User.

**Pemakaian ditolak karena stok kurang padahal bahan ada di gudang.** Stok sistem belum mencatat penerimaannya, atau penerimaan bertanggal lebih lambat dari pemakaian. Cek Kartu stok bahan itu, input/perbaiki penerimaan, lalu finalisasi ulang pemakaian.

**Bahan reject boleh dipakai produksi?** Tidak lewat Pemakaian biasa (hanya stok Baik yang dipakai). Reject dikeluarkan lewat **Afalan / rusak** atau dikembalikan jadi Baik lewat **Pindah status** (Super User).

**Satu kontainer isinya untuk dua gudang. Bagaimana?** Satu Kiriman, baris berbeda dengan Gudang tujuan berbeda. Di tiap gudang dibuat satu **Penerimaan** sendiri dengan Kiriman yang sama; baris yang muncul otomatis hanya yang untuk gudang itu.

**Kontainer sudah tiba tapi belum dibongkar.** Isi **Tanggal tiba** pada Kiriman. Penerimaan dibuat setelah bahan ditimbang.

**Pesanan yang sudah datang sebelum sistem dipakai (go-live) bagaimana?** Dicatat di baris PO kolom **Sudah diterima sebelum go-live (kg)**, supaya sisa order benar. Stoknya masuk lewat **Saldo awal**.

**Pindah bahan antar gudang?** Pakai **Transfer**, bukan Pemakaian + Penerimaan, supaya tidak menggelembungkan pemakaian.

**Salah tanggal di dokumen final.** Edit dokumen dan ganti tanggal (periode lama dan baru harus terbuka dan stok tidak boleh minus di tanggal mana pun). Nomor dokumen tidak berubah.

**Kenapa nomor dokumen saya DRAFT-… ?** Nomor resmi baru dibuat saat Finalisasi.

**Bisa dua orang memfinalkan bersamaan?** Bisa. Sistem mengunci per gudang dan bahan sehingga tidak ada pemakaian ganda yang lolos dan tidak ada nomor kembar.

### Stok dan angka

**Kenapa status bahan "Tidak dihitung" atau "Riwayat kurang"?** Belum ada pemakaian dalam 12 bulan (atau kelas Tidak bergerak) → Tidak dihitung. Riwayat pemakaian gudang itu kurang dari 3 bulan → Riwayat kurang. Status ini akan terisi sendiri setelah pemakaian tercatat.

**Dashboard kosong.** Dashboard belum terhubung ke data transaksi. Gunakan halaman **Stok** untuk daya tahan dan status, dan **Kartu stok** untuk riwayat.

**Kenapa stok Reject tidak masuk daya tahan?** Hanya stok Baik yang dihitung sebagai stok siap pakai.

**Bagaimana mengecek asal selisih stok?** Buka **Kartu stok** (gudang, bahan, status), urutkan lewat tanggal, periksa dokumen yang masuk/keluar dan saldo berjalannya. Dokumen bisa dibuka dari nomor dokumennya.

**Beda berat timbang dengan packing list tidak sampai 1%, apakah ditandai?** Tidak. Hanya yang melebihi toleransi (default 1%) yang ditandai.

### Master data

**Cara menambah ukuran circle baru?** Master data → Bahan baku → Tambah, Bentuk = Circle, pilih Alloy, Temper, isi Tebal dan Diameter, lihat pratinjau kode dan berat, Simpan.

**Bahan sudah ada tapi dengan kode lama gudang.** Cari memakai kode lama; kode lama tersimpan di kolom **Kode lama gudang**.

**Ubah buffer?** Master data → Bahan baku → klik bahan → **Parameter stok per gudang** → Edit.

**Ubah lead time supplier?** Master data → Supplier → Edit → **Lead time (hari)**. Kosong = default 90 hari.

**Ekspor ke Excel?** Tombol Ekspor menghasilkan file CSV yang bisa dibuka di Excel. Impor Excel dari layar tidak tersedia.

## C. Pertanyaan yang di luar jangkauan knowledge ini

Arahkan pengguna ke administrator / pemilik sistem untuk:

- Angka stok, nomor dokumen, atau transaksi tertentu (Bantuan tidak bisa membaca data langsung).
- Membuka kembali periode terkunci, reset password, mengubah level atau gudang user.
- Perubahan aturan (toleransi selisih timbang, lead time default, faktor waspada), data awal, atau impor data.
- Laporan khusus, harga, pembayaran, bea cukai, dan hal di luar gudang bahan.
- Kesalahan sistem (halaman error, aplikasi lambat, data hilang).

## D. Hal yang belum dipastikan (jangan dijawab dengan yakin)

- Arti akhiran kode stok lama gudang AA (D/F/G/S/U/L) dan cara hitung berat oval versi gudang.
- Mesin pemakaian untuk divisi A3 dan BLG; apakah "Pounch" dan "Pound" sama.
- Asal pesanan kode AMI, SS, PLASTIC (sementara ditampung divisi "Divisi lain" / OTHER).
- Apakah bahan reject pernah dipakai produksi tertentu.
- Toleransi selisih timbang yang ideal (sementara 1%).
