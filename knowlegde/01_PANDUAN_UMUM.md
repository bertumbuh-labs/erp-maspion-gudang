# 01 · Panduan Umum

## 1. Aplikasi ini untuk apa

ERP Gudang Bahan mencatat **bahan baku aluminium** (circle, coil, sheet, dan sejenisnya) di gudang Maspion Logam Jawa: dari order ke supplier, kiriman kontainer, penerimaan di gudang, pemakaian ke produksi, pindah antar gudang, sampai opname. Dari catatan itu aplikasi menghitung **stok**, **sisa order**, dan **daya tahan stok** supaya orang tahu kapan harus memesan lagi.

Gudang yang dikelola: **AA** (Gudang Bahan AA, melayani divisi AA Local dan AA Yapan), **A3** (divisi Aluminium III), **A3-MKD** (A3 Mikado), dan **BLG** (divisi BLG Metal Ware). Gudang LIS 2 tidak ikut sistem.

Alamat aplikasi: `https://erp.logamjawa.com`.

## 2. Menu di sebelah kiri

| Menu | Gunanya |
|---|---|
| Dashboard | Ringkasan. Saat ini belum terhubung ke data transaksi (lihat `00_README.md`) |
| Stok | Stok per gudang dan bahan (good dan reject), order berjalan, daya tahan, status |
| Kartu stok | Riwayat gerakan satu bahan di satu gudang beserta saldo berjalan |
| Order (PO) | Kontrak pembelian ke supplier |
| Kiriman | Kontainer / pengiriman dari supplier, ETA, isi packing list |
| Penerimaan | Bahan yang benar-benar diterima dan ditimbang di gudang |
| Pemakaian | Bahan yang dipakai produksi per hari, divisi, dan mesin |
| Transfer | Pindah bahan antar gudang |
| Konversi bahan | Mengubah satu bahan menjadi ukuran lain di gudang yang sama (mis. plong potong pinggir), selisih berat menjadi afalan |
| Opname & koreksi | Hitung fisik, saldo awal, koreksi, afalan, pindah status baik/reject |
| Master data | Data acuan: gudang, divisi, supplier, bahan, produk, dan lainnya |
| Kunci periode | Hanya tampil untuk super user dan administrator |
| Notifikasi | Pemberitahuan (jumlah baru tampil di samping menu) |
| Kelola user | Hanya tampil untuk administrator |

Di bagian bawah menu: nama dan level akun, **Ganti password**, dan tombol **Keluar**. Di layar kecil (HP), menu dibuka dengan tombol di kiri atas.

## 3. Level user dan hak akses

Ada tiga level: **User**, **Super User**, **Administrator**.

| Aksi | User | Super User | Administrator |
|---|:-:|:-:|:-:|
| Melihat dashboard, stok, kartu stok, semua dokumen, master data | ya | ya | ya |
| Tambah dan edit master data, nonaktifkan / aktifkan | ya | ya | ya |
| Hapus master data (yang belum pernah dipakai) | tidak | ya | ya |
| Ekspor daftar master ke CSV | ya | ya | ya |
| Buat dan edit dokumen (PO, kiriman, penerimaan, pemakaian, transfer, konversi bahan) | ya | ya | ya |
| Finalkan PO, kiriman, penerimaan, pemakaian, transfer, konversi bahan | ya | ya | ya |
| Siapkan draft opname/koreksi | ya | ya | ya |
| **Finalkan opname/koreksi** (saldo awal, opname, koreksi, afalan, pindah status) | tidak | ya | ya |
| **Batalkan (void)** dokumen final | tidak | ya | ya |
| Finalkan yang membuat stok minus (dengan alasan) | tidak | ya | ya |
| **Tutup sisa order** PO | tidak | ya | ya |
| **Kunci periode** | tidak | ya | ya |
| **Buka kembali periode** | tidak | tidak | ya |
| Kelola user, reset password | tidak | tidak | ya |
| Hitung ulang berat bahan per alloy | tidak | tidak | ya |

### Akses per gudang

Setiap user bisa terikat ke satu gudang (diatur administrator di Kelola user).

- User **terikat gudang**: bisa **melihat** semua gudang, tetapi hanya bisa **membuat, mengedit, dan memfinalkan** dokumen di gudangnya sendiri. Untuk **Transfer**, yang dihitung adalah **gudang asal**.
- User **tanpa gudang**, **Super User**, dan **Administrator**: bisa menulis di semua gudang.
- **PO dan Kiriman tidak terikat gudang.** Semua user boleh membuat dan mengeditnya. Khusus user terikat gudang: boleh membuat PO baru, tetapi hanya dengan baris untuk gudangnya sendiri dan hanya sebagai draft. Header terkunci setelah PO dibuat, dan memfinalkan PO tetap oleh Super User atau Administrator. Bila nomor kontrak sudah ada untuk supplier itu, sistem menolak dan menunjukkan PO yang ada supaya baris ditambahkan di sana.
- Pesan jika melanggar: "Anda hanya bisa mengubah dokumen di gudang Anda sendiri."

## 4. Login, logout, password

- Login memakai **username** dan **password** (bukan email). Tidak ada pendaftaran sendiri. Akun dibuat oleh administrator.
- Pesan gagal login sengaja tidak menyebut mana yang salah: "Username atau password tidak cocok."
- Setelah **5 kali salah dalam 1 menit** (per kombinasi username dan alamat IP), login dikunci sebentar. Tunggu 1 menit lalu coba lagi.
- Akun nonaktif tidak bisa masuk: "Akun ini dinonaktifkan. Hubungi administrator." Bila sedang login lalu dinonaktifkan, user langsung keluar pada halaman berikutnya.
- Opsi **Ingat saya** berlaku 30 hari. Tanpa itu, sesi habis setelah 8 jam tidak aktif.
- **Login pertama** (atau setelah password direset): sistem memaksa ke halaman **Ganti password** dan menu lain tidak bisa dibuka sampai password diganti.
- Aturan password baru: **minimal 10 karakter**, mengandung **huruf dan angka**.
- **Lupa password**: hubungi administrator. Administrator memakai **Kelola user → Reset password**. Sistem membuat password sementara yang ditampilkan **sekali saja**; administrator menyampaikannya ke user, yang lalu wajib menggantinya.
- **Ganti password sendiri**: menu **Ganti password** di bawah sidebar.

## 5. Kelola user (khusus administrator)

Tabel user: nama, username, level, gudang, status, login terakhir. Aksi: **Tambah user**, **Edit**, **Reset password**, **Nonaktifkan / Aktifkan**.

- Isian: Nama lengkap, Username (huruf kecil, angka, titik, garis bawah, strip; 3 sampai 40 karakter), Email (opsional), Level, Gudang (kosong = semua gudang).
- Saat **Tambah user**, sistem membuat **password sementara** (12 karakter) yang ditampilkan **sekali** setelah disimpan. Catat dan sampaikan ke user; ia wajib menggantinya saat login pertama.
- **Tidak ada hapus user.** Yang keluar cukup dinonaktifkan supaya riwayat transaksinya tetap terbaca.
- Administrator tidak bisa menonaktifkan akunnya sendiri ("Anda tidak bisa menonaktifkan akun sendiri.") dan harus selalu ada minimal satu administrator aktif.
- Level akun sendiri tidak bisa diubah. Reset password akun sendiri tidak lewat Kelola user, tetapi lewat menu Ganti password.
- Setiap login, gagal login, dan logout tercatat.

## 6. Pola layar yang sama di mana-mana

- **Daftar dokumen** (Order, Kiriman, Penerimaan, Pemakaian, Transfer, Opname) punya filter: **Cari** (nomor dll.), **Status**, **Bulan**, dan **Gudang**. Klik baris untuk membuka dokumen.
- **Dokumen** terdiri dari **header** (tanggal, gudang, dll.) dan **baris** (bahan dan berat). Tombol **Tambah baris** menambah bahan; tombol hapus di baris membuangnya.
- Memilih **Bahan** memakai kotak pencarian: ketik satu atau beberapa potongan kata yang dipisah spasi (semuanya harus cocok) dari kode, nama, atau **kode lama gudang**, misalnya `1100 H0 460` atau `0.50 460`. Hanya bahan **aktif** yang muncul, dan hasil dibatasi 12 teratas, jadi perpanjang kata kunci bila belum ketemu.
- Pilihan lain (gudang, divisi, supplier, dan seterusnya) berupa dropdown yang bisa dicari bila pilihannya banyak.
- Hasil aksi muncul sebagai **toast** (pesan kecil sementara): hijau/biasa untuk berhasil, merah untuk gagal.
- Aksi yang berisiko (finalisasi, hapus draft, batalkan, reset password, nonaktifkan, hitung ulang berat) selalu meminta **konfirmasi** dulu lewat jendela konfirmasi.
- Angka berat ditulis dalam **kg** dengan pemisah ribuan titik (mis. 12.500 kg). Tanggal tampil `hari-bulan-tahun`.

## 7. Status dokumen

```
Draft  ──Finalkan──▶  Final  ──Batal──▶  Batal (void)
```

| Status di layar | Arti | Mengubah stok? |
|---|---|---|
| **Draft** | Sedang diisi. Bebas diubah dan bisa dihapus. Nomor sementara `DRAFT-xxxxxxxx` | Tidak |
| **Final** | Sudah final, mendapat nomor resmi | Ya (untuk dokumen stok) |
| **Batal** | Dibatalkan super user/administrator, gerakan stoknya dibalik. Tidak bisa diubah lagi | Dibalik |

Dokumen yang **mengubah stok**: Penerimaan, Pemakaian, Transfer, Konversi bahan, Opname & koreksi. **PO dan Kiriman tidak mengubah stok**; keduanya hanya rencana dan acuan.

**Nomor dokumen** dibuat **saat finalisasi** (bukan saat menyimpan draft), jadi tidak ada nomor yang bolong:

| Jenis | Format | Contoh |
|---|---|---|
| Order (PO) | `PO-YYMM-urut` | `PO-2612-0007` |
| Kiriman | `SHP-YYMM-urut` | `SHP-2612-0012` |
| Penerimaan | `GR-GUDANG-YYMM-urut` | `GR-AA-2612-0031` |
| Pemakaian | `IS-GUDANG-YYMM-urut` | `IS-A3-2612-0154` |
| Transfer | `TRF-GUDANGASAL-YYMM-urut` | `TRF-AA-2612-0003` |
| Konversi bahan | `CNV-GUDANG-YYMM-urut` | `CNV-AA-2612-0001` |
| Opname & koreksi | `ADJ-GUDANG-YYMM-urut` | `ADJ-BLG-2612-0002` |

`YYMM` diambil dari **tanggal dokumen**, urutan mulai dari 0001 lagi tiap bulan. Nomor kontrak supplier (mis. SLPT…, CM46…) disimpan terpisah di kolom **No. kontrak**, bukan sebagai nomor dokumen.

## 8. Istilah yang sering dipakai

| Istilah | Arti |
|---|---|
| **Bahan / bahan baku** | Satu spesifikasi bahan unik: bentuk, alloy, temper, tebal, ukuran |
| **Circle** | Lembaran bundar dengan diameter tetap (mis. 0,50 × 460) |
| **Coil** | Gulungan strip; angka lebar (mis. 110) adalah lebar strip |
| **Sheet (per kg)** | Lembaran lebar tanpa ukuran potong tetap, dicatat per kg |
| **Sheet (lembar persegi) / rectangle** | Potongan persegi panjang ukuran tetap (mis. 2,00 × 500 × 750) |
| **Alloy** | Jenis paduan aluminium: 1100, 3003, 5052, 6061. `3S` = 3003 dan `5S`/`5251` = 5052 (penamaan lama) |
| **Temper** | Tingkat kekerasan: H0 (soft), H12, H14, H18, dan lain-lain |
| **CC / DC** | Jenis cor (continuous cast / direct chill). Membedakan bahan: CC dan DC dengan ukuran sama adalah dua bahan dengan stok terpisah, kodenya berakhiran `-CC` atau `-DC`. Bahan lama yang belum diketahui jenisnya dibiarkan kosong |
| **/IMP dan /AL** | Bukan temper. Artinya asal bahan: impor / Alumindo. Bahan dengan spesifikasi sama tetap satu bahan |
| **PO / kontrak** | Pesanan ke supplier. Satu PO punya banyak baris (per divisi dan bahan) |
| **Kiriman / kontainer** | Pengiriman fisik dari supplier. Satu kiriman bisa berisi beberapa kontrak dan beberapa gudang tujuan |
| **Packing list** | Berat menurut dokumen pengiriman, pembanding hasil timbang |
| **ETD / ETA** | Perkiraan berangkat / perkiraan tiba |
| **Penerimaan (GR)** | Bahan masuk gudang berdasarkan hasil timbang |
| **Pemakaian (IS)** | Bahan keluar gudang ke produksi |
| **Opname** | Hitung fisik stok lalu disesuaikan ke sistem |
| **Afalan** | Sisa/limbah bahan; juga dipakai untuk bahan rusak yang dikeluarkan dari stok (jenis "Afalan / rusak") |
| **Good (Baik) / Reject** | Status kualitas stok. Reject tidak dihitung sebagai stok siap pakai |
| **Sisa order** | Pesanan yang belum datang: dipesan dikurangi sudah diterima, dikurangi sebelum go-live, dikurangi yang ditutup |
| **Go-live** | Tanggal mulai memakai sistem. Penerimaan sebelumnya dicatat di kolom "Sudah diterima sebelum go-live" |
| **Buffer** | Stok pengaman (kg) per bahan per gudang |
| **Titik order ulang** | Batas stok (+ order berjalan) di mana order baru harus segera dibuat |
| **Lead time** | Lama hari dari order sampai bahan siap pakai di gudang (default 90 hari) |
| **Daya tahan stok / runway** | Berapa bulan stok + order berjalan cukup untuk pemakaian rata-rata |
| **Finalkan** | Menjadikan dokumen final dan (untuk dokumen stok) menulis gerakan ke buku stok |
| **Void / batal** | Membatalkan dokumen final dengan jurnal pembalik |
| **Jurnal pembalik** | Catatan stok yang meniadakan catatan lama tanpa menghapusnya |
| **Buku stok** | Catatan semua gerakan stok; satu-satunya sumber angka stok. Tidak pernah diubah atau dihapus |
| **Periode / kunci periode** | Bulan per gudang yang sudah ditutup; dokumen stok di bulan itu tidak bisa diubah |
| **BOM** | Daftar bahan (circle) yang dibutuhkan satu produk |
| **FAST / NORMAL / SLOW / DEAD** | Kelas pemakaian bahan: Fast moving, Normal, Slow moving, Tidak bergerak |
