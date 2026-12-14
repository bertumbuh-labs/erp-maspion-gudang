# 02 · Aturan UI ERP Gudang Bahan

Dokumen ini adalah aturan desain yang **wajib diikuti** oleh developer dan AI coding agent saat membuat tampilan ERP Gudang Bahan Maspion Logam Jawa. Jika ada permintaan yang bertentangan dengan dokumen ini, tanyakan dulu sebelum menyimpang.

Tahap pertama: **halaman login** dan **dashboard**.

---

## 1. Untuk siapa dan untuk apa

| | |
|---|---|
| **Pengguna** | Staf gudang bahan, kepala gudang, dan administrator. Dipakai di PC kantor gudang, sesekali di HP |
| **Tugas utama** | Dalam 5 detik tahu: stok tiap gudang cukup sampai kapan, ukuran apa yang bermasalah, dan barang apa yang akan datang |
| **Materi** | Aluminium circle, coil, dan sheet: logam abu-abu dingin, permukaan *brushed*, warna anodisasi, angka berat dalam ton dan kg |

Prinsip desain: **seperti alat ukur di lantai pabrik.** Tenang, presisi, dan angka adalah tokoh utamanya. Bukan halaman pemasaran, bukan aplikasi startup.

---

## 2. Token desain

Semua warna, huruf, dan jarak **hanya** diambil dari token ini. Dilarang menulis nilai hex, ukuran font, atau jarak acak langsung di komponen.

### Warna

Palet diambil dari aluminium itu sendiri: abu-abu dingin logam, grafit, dan biru anodisasi.

| Token | Hex | Dipakai untuk |
|---|---|---|
| `--ingot` | `#E4E8EA` | Latar aplikasi |
| `--sheet` | `#F8F9F9` | Permukaan panel, tabel, input |
| `--graphite` | `#1C2226` | Teks utama, angka besar |
| `--mill` | `#59636A` | Teks sekunder, label kolom |
| `--rule` | `#C8CFD3` | Garis tabel, border panel, pemisah |
| `--anodize` | `#1F4F86` | Satu-satunya warna aksen: tombol utama, menu aktif, link, fokus |
| `--anodize-soft` | `#DCE6F2` | Latar baris terpilih, latar menu aktif |

Warna status, **hanya** untuk menyatakan status, bukan hiasan:

| Token | Hex | Arti |
|---|---|---|
| `--ok` | `#2C7A4B` | Aman: di atas titik order ulang |
| `--watch` | `#8F5B00` | Waspada: mendekati titik order ulang |
| `--critical` | `#B3261E` | Kritis: stok minus, di bawah buffer, atau lewat titik order ulang |
| `--watch-vivid` | `#B85C00` | Oranye terang khusus kepala toast peringatan di latar gelap |

Setiap warna status **selalu disertai teks atau ikon**, tidak pernah hanya warna (pengguna buta warna tetap harus paham).

Mode gelap: **tidak dibuat di phase 1.** Gudang dipakai di ruang terang, dan satu mode yang rapi lebih baik daripada dua mode setengah jadi.

### Huruf

Satu keluarga saja: **Archivo** (Google Fonts, variable, sumbu lebar 62–125).

| Peran | Setelan |
|---|---|
| Judul halaman | Archivo 600, lebar 112, 24/30 px |
| Judul bagian | Archivo 600, lebar 100, 17/24 px |
| Teks isi dan tabel | Archivo 400, lebar 100, 14/20 px |
| Teks kecil (keterangan) | Archivo 400, 12.5/18 px, warna `--mill` |
| **Angka besar** (daya tahan stok) | Archivo 650, lebar 118, 40/44 px, `font-variant-numeric: tabular-nums` |
| Semua angka di tabel | `tabular-nums`, rata kanan |

Lebar huruf yang melebar (112–118) dipakai **hanya** untuk judul halaman dan angka besar. Itulah ciri visual aplikasi ini: angka terasa seperti pelat nama mesin.

### Jarak, sudut, dan garis

| Token | Nilai |
|---|---|
| Satuan jarak | 4 px (pakai 4, 8, 12, 16, 24, 32, 48) |
| Radius panel | 6 px |
| Radius input dan tombol | 4 px |
| Border | 1 px `--rule` |
| Bayangan | **Tidak ada**, kecuali dropdown dan dialog (`0 8px 24px rgba(28,34,38,.16)`) |
| Lebar konten maksimum | 1440 px |

---

## 3. Halaman login

### Tata letak

```
┌──────────────────────────────────────────────────────────────┐
│ latar --ingot                                                │
│                                                ╭──────────╮  │
│   ┌──────────────────────────┐              ╭──╯          ╰─╮│
│   │ [logo Maspion]           │            ╭─╯  piringan      ││
│   │                          │            │   circle (SVG),  ││
│   │ Masuk ke                 │            │   garis putar    ││
│   │ ERP Gudang Bahan         │            │   konsentris     ││
│   │                          │            ╰─╮  halus        ╭╯│
│   │ Username  [__________]   │              ╰──╮          ╭─╯ │
│   │ Password  [__________]👁 │                 ╰──────────╯   │
│   │ ☐ Ingat saya 30 hari     │                                │
│   │ [        Masuk        ]  │                                │
│   │                          │                                │
│   │ Lupa password? Hubungi   │                                │
│   │ administrator.           │                                │
│   └──────────────────────────┘                                │
└──────────────────────────────────────────────────────────────┘
```

- **Satu elemen yang diingat:** piringan aluminium circle besar (SVG) di sisi kanan, sebagian terpotong tepi layar. Isinya ratusan lingkaran konsentris tipis (warna `--rule` dan `--sheet` bergantian, ketebalan 0.5–1 px) sehingga tampak seperti permukaan logam bekas bubut. Tanpa gradien, tanpa foto.
- Panel form rata kiri, lebar 400 px, latar `--sheet`, border 1 px.
- Di HP (lebar < 768 px): piringan pindah ke atas sebagai potongan setengah lingkaran setinggi 160 px, form penuh lebar di bawahnya.

### Teks yang dipakai (persis)

| Elemen | Teks |
|---|---|
| Judul | Masuk ke ERP Gudang Bahan |
| Label | Username · Password |
| Kotak centang | Ingat saya selama 30 hari |
| Tombol | Masuk |
| Saat diproses | Tombol berubah jadi "Memeriksa…" dan nonaktif |
| Salah login | Username atau password tidak cocok. |
| Terkunci | Terlalu banyak percobaan. Coba lagi dalam 60 detik. |
| Akun nonaktif | Akun ini dinonaktifkan. Hubungi administrator. |
| Bantuan | Lupa password? Hubungi administrator. |

Tidak ada slogan, tidak ada "Selamat datang kembali!", tidak ada ilustrasi orang.

### Interaksi

- Fokus otomatis ke kolom Username
- Tombol mata untuk melihat password, dengan label aksesibilitas "Tampilkan password"
- Pesan error tampil di atas tombol, warna `--critical`, dengan ikon, dan diumumkan ke pembaca layar (`role="alert"`)
- Enter di kolom password langsung mengirim form

---

## 4. Halaman dashboard

### Kerangka aplikasi

```
┌────────┬─────────────────────────────────────────────────────┐
│ [logo] │ Dashboard            Gudang: [Semua ▾] Per 2 Des 2026│
│        ├─────────────────────────────────────────────────────┤
│ Dash-  │ DAYA TAHAN STOK  (bagian utama, lebar penuh)         │
│ board  │                                                     │
│ Stok   │ AA       4,5 bln ████████████████░░░░░░│░░░          │
│ Order  │ A3       7,0 bln ██████████████████████████│░░░░░░   │
│ Terima │ BLG      5,2 bln ███████████████████│░░░░            │
│ Pakai  │ A3-MKD   — bln   (stok belum diinput)                │
│ Master │          stok gudang ▇  sisa order ░  │ titik order │
│        ├──────────────────────────┬──────────────────────────┤
│ ────── │ Perlu tindakan (8)       │ Kedatangan 30 hari       │
│ Kelola │ tabel ringkas            │ daftar per tanggal       │
│ user   ├──────────────────────────┴──────────────────────────┤
│        │ Pemakaian bulan ini vs rata-rata 12 bulan           │
│ [nama] ├─────────────────────────────────────────────────────┤
│ Keluar │ Sisa order per kontrak (tabel)                      │
└────────┴─────────────────────────────────────────────────────┘
```

(Label "DAYA TAHAN STOK" di gambar hanya penanda wireframe. Di layar ditulis biasa: "Daya tahan stok".)

### Sidebar

- Lebar 216 px, latar `--sheet`, border kanan 1 px
- Menu: Dashboard, Stok, Order, Penerimaan, Pemakaian, Master data. Di bawah garis pemisah: Kelola user (hanya administrator)
- Menu aktif: latar `--anodize-soft`, teks `--anodize`, garis 3 px `--anodize` di kiri
- Bawah sidebar: nama user, level, tombol **Keluar**
- Di layar < 1024 px sidebar jadi menu geser (tombol ☰)

### Bagian 1: Daya tahan stok (elemen utama)

Ini **satu-satunya** bagian yang boleh tampil menonjol. Semua bagian lain tenang.

- Satu baris per gudang: kode gudang, angka besar "4,5 bln", lalu batang horizontal
- Batang: segmen stok gudang (`--graphite`), segmen sisa order di jalan (`--rule` dengan arsir tipis), dan **garis vertikal titik order ulang** (`--anodize`, 2 px)
- Angka besar diberi warna status: `--ok`, `--watch`, atau `--critical`, **dan** diberi teks status di bawahnya ("Aman", "Mulai order ±Feb 2027", "Order sekarang")
- Arahkan kursor/ketuk baris: tampil rincian ton (stok, sisa order per supplier, pemakaian rata-rata, titik order ulang)
- Klik baris: buka halaman stok gudang tersebut

### Bagian 2: Perlu tindakan

Tabel ringkas, maksimum 8 baris, lalu tautan "Lihat semua (23)".

| Kolom | Contoh |
|---|---|
| Ukuran | CC 0,50 × 460 · 1100 H0 |
| Gudang | AA |
| Masalah | Stok minus |
| Stok | −1,2 t |
| Cukup untuk | 0 hari |

Urutan: kritis dulu, lalu waspada. Jika kosong: "Tidak ada ukuran yang perlu ditindaklanjuti hari ini."

### Bagian 3: Kedatangan 30 hari

Daftar dikelompokkan per tanggal perkiraan tiba: kontrak, supplier, gudang tujuan, berat. Contoh: "SLPT260915-3 · YOTO · AA · 25,4 t". Jika kosong: "Belum ada kiriman yang dijadwalkan tiba dalam 30 hari."

### Bagian 4: Pemakaian bulan ini

Grafik batang per gudang: pemakaian bulan berjalan (batang `--graphite`) dengan penanda rata-rata 12 bulan (garis pendek `--mill`). Di bawahnya satu kalimat: "AA memakai 282,9 t bulan ini, 11% di bawah rata-rata."

### Bagian 5: Sisa order

Tabel per kontrak: kontrak, supplier, tanggal order, order (t), diterima (t), sisa (t), % diterima (batang kecil). Bisa diurutkan per kolom.

---

## 5. Aturan isi dan bahasa

- **Bahasa Indonesia baku sederhana.** Istilah gudang yang sudah dipakai sehari-hari boleh tetap: circle, coil, sheet, SLPT, afalan.
- **Huruf kalimat biasa**, bukan HURUF KAPITAL. Kode (SLPT260915, AA, H0) tetap seperti aslinya.
- **Tombol menyebut aksinya**: "Simpan penerimaan", bukan "Submit". Notifikasi memakai kata yang sama: "Penerimaan disimpan."
- **Error menjelaskan apa yang salah dan apa yang harus dilakukan.** Tidak minta maaf, tidak samar.
- **Halaman kosong memberi arah**: "Belum ada penerimaan bulan ini. Catat penerimaan pertama."

### Format angka, satuan, dan tanggal

| Jenis | Format | Contoh |
|---|---|---|
| Berat di ringkasan | ton, 1 desimal | 282,9 t |
| Berat di detail ukuran | kg, tanpa desimal | 1.245 kg |
| Pemisah ribuan / desimal | titik / koma (id-ID) | 1.430,5 t |
| Warna desimal | koma dan angka di belakangnya berwarna oranye tua `--decimal` (`#C2410C`), supaya beda dari titik ribuan di layar kecil. Otomatis lewat `resources/js/decimal-highlight.js`; matikan per elemen dengan `data-no-decimal-highlight` | <span style="color:#C2410C">,5</span> pada 1.430,5 t |
| Daya tahan | bulan, 1 desimal | 4,5 bln |
| Negatif | tanda minus asli, warna `--critical` | −1,2 t |
| Tanggal | tanggal bulan-singkat tahun | 2 Des 2026 |
| Tanggal dan jam | | 2 Des 2026, 14.05 |
| Ukuran circle | tebal × diameter, koma desimal | 0,50 × 460 |
| Mata uang (phase berikutnya) | kode di depan | RMB 29.500 |

Gunakan `Intl.NumberFormat('id-ID')` di frontend dan `Number::format(..., locale: 'id')` di Laravel. Jangan memformat angka secara manual.

---

## 6. Dilarang (penanda tampilan "buatan AI")

Jangan pernah membuat hal berikut, kecuali administrator memintanya secara tertulis:

1. **Deretan kartu KPI identik** di bagian atas (4 kotak bulat sama besar berisi angka + ikon + "↑ 12%"). Dashboard ini memakai bagian "Daya tahan stok", bukan kartu KPI
2. **Gradien** pada latar, tombol, kartu, atau teks
3. **Bayangan** di setiap panel. Panel cukup dipisah border 1 px
4. **Label kecil HURUF KAPITAL berjarak lebar** di atas setiap judul
5. **Emoji** di antarmuka
6. Ikon dekoratif di sebelah setiap judul. Ikon hanya untuk aksi dan status
7. Satu kata di judul yang diwarnai atau dimiringkan berbeda
8. Animasi masuk (fade/slide) pada setiap bagian saat halaman dibuka
9. Efek hover yang menggeser atau membesarkan kartu
10. Panah "→" di akhir teks tombol atau tautan
11. Teks pemasaran: "Kelola gudang Anda dengan mudah!", "Selamat datang kembali 👋", "Powered by AI"
12. Data palsu yang tampil di layar produksi. Data contoh hanya boleh di lingkungan pengembangan
13. Warna baru di luar token. Termasuk ungu, oranye bata/terakota, dan hijau neon
14. Font tambahan selain Archivo, termasuk font monospace untuk label kecil
15. Grafik donat/pai untuk data yang lebih jelas sebagai batang atau tabel
16. Tombol utama lebih dari satu dalam satu area

---

## 7. Komponen

| Komponen | Aturan |
|---|---|
| Tombol utama | Latar `--anodize`, teks putih, tinggi 40 px, radius 4. Maksimal satu per area |
| Tombol sekunder | Latar `--sheet`, border `--rule`, teks `--graphite` |
| Tombol bahaya (batal transaksi) | Teks `--critical`, border `--critical`, selalu dengan konfirmasi SweetAlert2 yang menyebut apa yang dibatalkan |
| Input | Tinggi 40 px, border `--rule`, fokus: outline 2 px `--anodize` dengan jarak 2 px |
| Tabel | Header teks `--mill` 12.5 px tebal 600 (bukan kapital), baris 44 px, garis bawah `--rule`, angka rata kanan, header lengket saat digulir |
| Badge status | Teks + titik warna status, latar transparan. Bukan pil penuh warna |
| Panel | Latar `--sheet`, border 1 px `--rule`, radius 6, padding 24 px, judul bagian di dalam |
| Ikon | Lucide, garis 1.5 px, ukuran 16 atau 20 px |
| Konfirmasi | SweetAlert2 lewat `<x-button confirm="...">`. Lihat bagian 7.1 |
| Notifikasi (toast) | Kanan bawah, latar gelap dengan kepala berwarna sesuai jenis (hijau berhasil, merah gagal, oranye perhatian, biru info), garis hitung mundur, berhenti bila disorot kursor, bisa ditutup. Hilang setelah 5 detik (galat 8 detik). Lihat bagian 7.1 |

| Layar tunggu | Kotak kecil di tengah layar dengan bilah biru dan satu candaan dari developer (berganti tiap 3,5 detik). Muncul hanya bila permintaan ke server lebih dari 0,6 detik, bertahan minimal 0,6 detik, dan menutup klik supaya tombol tidak terpencet dua kali. Dilewati untuk pemuatan dashboard per bagian (kerangka abu-abu) dan bantuan AI. Daftar candaan di `resources/js/loading-jokes.js`, tampilan di `<x-loading-jokes />` |

### 7.1 Konfirmasi dan notifikasi (aturan baku)

Dua mekanisme saja, tidak ada yang lain:

| Kebutuhan | Pakai | Cara |
|---|---|---|
| Menanyakan persetujuan sebelum tindakan (hapus, nonaktifkan, reset, batalkan, hitung ulang) | **SweetAlert2** | `<x-button wire:click="aksi(1)" confirm="Pesan" confirm-title="Judul" confirm-label="Hapus" confirm-danger>` |
| Memberi tahu hasil (berhasil, gagal, ditolak) | **Toast** | Livewire: `$this->dispatch('toast', message: '...', kind: 'error')`. `kind` boleh dihilangkan untuk info. Jenis lain: `success`, `warning`, `error` |

Aturan:

1. **Dilarang** `confirm()`, `alert()`, `prompt()`, `wire:confirm`, dan dialog bawaan browser lainnya. Tes `FeedbackRulesTest` menggagalkan build bila ada.
2. Konfirmasi ditulis di tombolnya lewat `<x-button confirm="...">`. Jangan membuat dialog konfirmasi sendiri dengan `x-dialog` dan status `confirming...` di komponen. `x-dialog` hanya untuk form dan tampilan informasi.
3. Aksi di komponen Livewire menerima id langsung, misalnya `delete(int $id)`, dan **memeriksa ulang** aturan bisnisnya di server (dipakai atau tidak, hak akses, diri sendiri). Konfirmasi di browser bukan pengaman.
4. Pesan konfirmasi menyebut apa yang terjadi pada data, misalnya "Hapus PC-EKO-50? Data yang sudah dipakai tidak bisa dihapus." Judul singkat, label tombol berupa kata kerja (Hapus, Nonaktifkan), bukan "OK" atau "Ya".
5. Tindakan merusak atau tidak bisa dibatalkan memakai `confirm-danger` (tombol merah, fokus awal ke Batal).
6. Hasil tindakan selalu lewat toast. Galat validasi tetap di bawah field. Galat yang menghalangi tindakan memakai toast `kind: 'error'`.
7. Kode JavaScript konfirmasi ada di satu tempat, `resources/js/confirm.js`. Jangan menulis `Swal.fire` di view atau komponen lain. Perlu perilaku baru, tambahkan di sana.

---

## 8. Grafik

- Pustaka: **Apache ECharts** (atau Chart.js), dengan tema dari token di dokumen ini
- Tanpa animasi pembuka. Tooltip boleh
- Sumbu dan garis bantu `--rule`, teks sumbu `--mill` 12 px
- Data utama `--graphite`, pembanding `--mill`, sorotan `--anodize`, status hanya untuk status
- Setiap grafik punya judul yang menyebut satuan dan periode: "Pemakaian circle per gudang, Nov 2026 (ton)"
- Setiap grafik punya ringkasan teks satu kalimat untuk pembaca layar dan HP

---

## 9. Kualitas minimum

- Responsif sampai lebar 360 px. Tabel lebar boleh digulir horizontal di dalam panelnya, halaman tidak boleh
- Semua elemen bisa dipakai dengan keyboard, fokus selalu terlihat
- Kontras teks minimal 4.5 : 1 (cek `--mill` di atas `--ingot`)
- Hormati `prefers-reduced-motion`
- Halaman dashboard tampil < 1 detik di jaringan kantor. Data berat dimuat per bagian (Livewire lazy) dengan kerangka abu-abu sederhana, bukan spinner berputar

---

## 10. Implementasi teknis

- Laravel 13 + **Livewire** + Blade + **Tailwind CSS** (token didaftarkan di `@theme`)
- Token CSS di `resources/css/tokens.css`, satu-satunya tempat nilai warna, huruf, dan jarak didefinisikan
- Komponen Blade di `resources/views/components/` (`x-button`, `x-panel`, `x-table`, `x-status`, `x-input`)
- Font Archivo di-host sendiri (`public/fonts`), tidak memanggil Google Fonts saat runtime
- Halaman CRUD master data nanti boleh memakai Filament, **dengan tema yang memakai token yang sama**

---

## 11. Checklist sebelum menyerahkan halaman

- [ ] Hanya memakai token warna, huruf, dan jarak dari dokumen ini
- [ ] Tidak ada satu pun pola di bagian 6
- [ ] Teks sesuai bagian 3 dan 5, bahasa Indonesia, huruf kalimat biasa
- [ ] Angka memakai format id-ID dan `tabular-nums`
- [ ] Status selalu berupa warna **dan** teks
- [ ] Diperiksa di lebar 360 px, 768 px, dan 1440 px
- [ ] Bisa dipakai penuh dengan keyboard
- [ ] Ada tangkapan layar desktop dan HP untuk ditinjau
