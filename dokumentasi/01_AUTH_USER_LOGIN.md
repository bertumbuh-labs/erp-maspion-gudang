# 01 · User, Level Akses, dan Login

Spesifikasi phase 1 untuk ERP Gudang Bahan Maspion Logam Jawa. Dokumen ini dipakai sebagai acuan developer dan AI coding agent.

**Stack:** Laravel 13 · PHP 8.5 · PostgreSQL 18 · Livewire + Blade + Tailwind · `spatie/laravel-permission`
**Domain:** `https://erp.logamjawa.com`

---

## 1. Ruang lingkup tahap ini

Yang dibangun sekarang:

1. Login dan logout
2. Tiga level user beserta hak aksesnya
3. Kelola user (administrator; super user terbatas)
4. Ganti password
5. Halaman dashboard (kerangka dan widget, data menyusul)
6. Log aktivitas login

Tidak termasuk: registrasi publik, login Google/SSO, 2FA (bisa ditambahkan nanti).

---

## 2. Level user

| Kode role | Nama di layar | Untuk siapa |
|---|---|---|
| `user` | User | Staf gudang dan admin input |
| `super_user` | Super User | Kepala gudang, supervisor |
| `administrator` | Administrator | Pemilik sistem (Setyo) |

### Matriks hak akses

| Permission | user | super_user | administrator |
|---|:-:|:-:|:-:|
| `dashboard.view` | ✓ | ✓ | ✓ |
| `master.view` / `master.create` / `master.update` | ✓ | ✓ | ✓ |
| `master.delete` | | ✓ | ✓ |
| `trx.view` / `trx.create` / `trx.update` | ✓ | ✓ | ✓ |
| `trx.void` (batal transaksi) | | ✓ | ✓ |
| `period.close` (kunci periode) | | ✓ | ✓ |
| `period.reopen` (buka periode) | | | ✓ |
| `user.manage` (Kelola user; super user terbatas, lihat bagian 5) | | ✓ | ✓ |
| `audit.view` | | | ✓ |
| `settings.manage` (termasuk token MCP) | | | ✓ |

Aturan tambahan:

- Hapus transaksi = **batal (void)**, bukan hapus permanen. Data tetap ada dan tercatat siapa yang membatalkan.
- `trx.update` hanya berlaku selama periode transaksinya belum dikunci.
- Administrator tidak bisa menghapus atau menurunkan level akunnya sendiri. Minimal harus selalu ada satu administrator aktif.
- Akses AI/MCP **bukan** salah satu role di atas. Dibuat terpisah sebagai user database read-only yang hanya membaca view `vw_`.

---

## 3. Struktur data

Tabel bawaan Laravel dan Spatie dibiarkan tanpa awalan. Tabel milik aplikasi memakai `md_` (master) dan `trx_` (transaksi).

### `users` (tambahan kolom dari bawaan Laravel)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `name` | varchar(120) | Nama lengkap |
| `username` | varchar(40), unik | Dipakai untuk login |
| `email` | varchar(160), unik, nullable | Opsional |
| `password` | varchar | Hash bcrypt/argon |
| `warehouse_id` | FK → `md_warehouses`, nullable | Kosong = semua gudang |
| `is_active` | boolean, default true | Nonaktif = tidak bisa login |
| `must_change_password` | boolean, default true | Wajib ganti password saat login pertama |
| `last_login_at` | timestamptz, nullable | |
| `last_login_ip` | inet, nullable | |
| `remember_token`, `created_at`, `updated_at` | | Bawaan Laravel |

### `md_warehouses`

| Kolom | Tipe | Contoh |
|---|---|---|
| `id` | bigint | |
| `code` | varchar(20), unik | `AA`, `A3`, `A3-MKD`, `BLG` |
| `name` | varchar(80) | Gudang Bahan AA (Lokal + Yapan) |
| `is_active` | boolean | |

### `trx_login_logs`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `user_id` | FK, nullable | Kosong jika username tidak dikenal |
| `username_input` | varchar(40) | Yang diketik saat login |
| `status` | varchar(20) | `success`, `failed`, `locked`, `inactive`, `logout` |
| `ip` | inet | |
| `user_agent` | text | |
| `created_at` | timestamptz | |

Tabel Spatie (`roles`, `permissions`, `model_has_roles`, `role_has_permissions`, `model_has_permissions`) dipakai apa adanya.

---

## 4. Alur login

```
Buka erp.logamjawa.com
        │
        ▼
   Sudah login? ──ya──▶ /dashboard
        │ tidak
        ▼
     /login  ── isi username + password ──▶ validasi
        │
        ├─ salah                 → pesan error, catat log "failed"
        ├─ 5x salah dalam 1 mnt  → kunci 1 menit, catat "locked"
        ├─ akun nonaktif         → pesan "akun dinonaktifkan", catat "inactive"
        └─ benar
             │
             ├─ must_change_password = true → /password/change (wajib)
             └─ selain itu → /dashboard, catat "success"
```

### Aturan login

| Aturan | Nilai |
|---|---|
| Login dengan | **username** + password |
| Batas percobaan | 5 kali gagal per menit per kombinasi username + IP |
| Pesan gagal | Tidak menyebut mana yang salah (username atau password) |
| "Ingat saya" | Ada, berlaku 30 hari |
| Sesi tanpa "ingat saya" | Habis setelah 8 jam tidak aktif |
| Password minimal | 10 karakter, kombinasi huruf dan angka |
| Registrasi publik | Tidak ada. User hanya dibuat oleh administrator |
| Lupa password | Hubungi administrator, yang akan reset dan menandai `must_change_password` |

### Route

| Method | URL | Middleware | Keterangan |
|---|---|---|---|
| GET | `/` | | Redirect ke `/dashboard` atau `/login` |
| GET/POST | `/login` | `guest`, throttle | Form login |
| POST | `/logout` | `auth` | Logout, catat log |
| GET/POST | `/password/change` | `auth` | Ganti password |
| GET | `/dashboard` | `auth`, `active`, `password.changed` | Dashboard |
| GET | `/admin/users` | `auth`, `permission:user.manage` | Kelola user |
| GET | `/admin/audit` | `auth`, `permission:audit.view` | Log audit (hanya baca) |

Middleware `active`: user yang dinonaktifkan saat sedang login langsung keluar pada request berikutnya.
Middleware `password.changed`: user dengan `must_change_password = true` selalu diarahkan ke `/password/change`.

---

## 5. Kelola user (administrator dan super user)

Halaman `/admin/users`:

- Tabel: nama, username, level, gudang, status, login terakhir
- Aksi: **Tambah user**, **Edit**, **Reset password**, **Nonaktifkan / Aktifkan**
- Tidak ada hapus user. User yang keluar cukup dinonaktifkan supaya riwayat transaksinya tetap terbaca
- Reset password membuat password sementara, ditampilkan sekali, dan menandai `must_change_password`

Batas untuk **super user** (diperiksa di server, bukan hanya disembunyikan di tampilan):

- Boleh menambah user baru, tetapi hanya level **User**
- Boleh mengubah, mereset password, dan menonaktifkan atau mengaktifkan akun level **User**; tidak boleh menaikkan levelnya
- Tidak boleh mengubah, mereset password, atau menonaktifkan **super user lain** dan **administrator**; tombol aksinya tidak ditampilkan
- Boleh mengubah nama, username, dan email akunnya sendiri; level dan gudangnya terkunci
- Tool MCP `create_user` tetap khusus administrator

---

## 6. Data awal (seeder)

1. Role dan permission sesuai matriks di bagian 2
2. Gudang: `AA`, `A3`, `A3-MKD`, `BLG`
3. Satu administrator:

| Field | Nilai |
|---|---|
| name | Setyo Nugroho |
| username | `setyo` |
| email | setyonugroho@logamjawa.com |
| role | administrator |
| password | diambil dari `.env` (`ADMIN_INITIAL_PASSWORD`), `must_change_password = true` |

Password awal **tidak boleh** ditulis di kode atau di repositori.

---

## 7. Dashboard (kerangka phase 1)

Isi dashboard mengikuti **02_UI_DESIGN_RULES.md**. Untuk tahap ini, widget boleh memakai data contoh selama tabel transaksi belum ada, tetapi harus jelas ditandai sebagai data contoh di kode (bukan di tampilan).

| Urutan | Widget | Isi |
|---|---|---|
| 1 | Daya tahan stok | Per gudang: stok + sisa order dalam bulan, dibanding titik order ulang |
| 2 | Perlu tindakan | Ukuran minus, di bawah buffer, sudah lewat titik order ulang |
| 3 | Kedatangan 30 hari | Kontainer/kiriman yang dijadwalkan tiba |
| 4 | Pemakaian bulan ini | Ton per gudang vs rata-rata 12 bulan |
| 5 | Sisa order | Per supplier dan per kontrak |

Isi dashboard sama untuk semua level. Bedanya hanya pada tombol aksi yang muncul. User dengan `warehouse_id` terisi melihat gudangnya lebih dulu, tetapi tetap bisa melihat ringkasan gudang lain.

---

## 8. Kriteria selesai

- [ ] Tidak bisa membuka `/dashboard` tanpa login
- [ ] Login dengan username dan password berhasil, dan login yang salah tidak membocorkan mana yang salah
- [ ] Percobaan ke-6 dalam 1 menit ditolak
- [ ] User baru wajib ganti password sebelum bisa membuka halaman lain
- [ ] User nonaktif tidak bisa login, dan langsung keluar jika sedang login
- [ ] Menu **Kelola user** terlihat dan bisa diakses oleh administrator dan super user, tidak oleh user biasa
- [ ] Super user tidak bisa mengubah super user lain atau administrator, dan tidak bisa menaikkan level siapa pun
- [ ] Administrator tidak bisa menonaktifkan dirinya sendiri
- [ ] Setiap login, gagal login, dan logout tercatat di `trx_login_logs`
- [ ] Tes otomatis (Pest) untuk semua poin di atas
