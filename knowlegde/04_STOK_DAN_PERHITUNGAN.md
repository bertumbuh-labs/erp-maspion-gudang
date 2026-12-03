# 04 · Stok dan Perhitungan

Semua angka di bawah memakai **kg** kecuali disebut lain. 1 ton = 1.000 kg. Pemisah ribuan di layar adalah titik (12.500 = dua belas ribu lima ratus).

## 1. Bagaimana stok dihitung

- Setiap penerimaan, pemakaian, transfer, dan penyesuaian yang **final** menulis gerakan ke **buku stok**: angka **positif** untuk masuk, **negatif** untuk keluar.
- **Stok = jumlah semua gerakan** per **gudang + bahan + status** (Baik / Reject).
- Buku stok **tidak pernah diubah atau dihapus**. Kesalahan dibetulkan dengan jurnal pembalik (otomatis saat dokumen diedit atau dibatalkan).
- PO dan Kiriman **tidak** memengaruhi stok.
- **Saldo pada tanggal tertentu** = jumlah gerakan sampai dengan tanggal itu. Karena itu dokumen yang tanggalnya mundur ikut memengaruhi saldo masa lalu, dan pengecekan stok minus dilakukan di setiap tanggal.

Contoh: penerimaan 20.000 kg (+20.000), pemakaian 6.500 kg (−6.500), transfer keluar 2.000 kg (−2.000), koreksi +150. Stok = 20.000 − 6.500 − 2.000 + 150 = **11.650 kg**.

## 2. Berat per lembar bahan

Hanya untuk **Circle**, **Sheet (lembar persegi)**, dan **Oval**. Satuan: tebal (t), diameter (D), lebar (L), panjang (P) dalam **mm**; density ρ dalam **g/cm³** (semua alloy saat ini **2,70**). Hasil dalam **kg per lembar**.

```
Circle                  : π/4 × D² × t × ρ / 1.000.000
Sheet lembar persegi    : P × L × t × ρ / 1.000.000
Oval                    : π/4 × P × L × t × ρ / 1.000.000
Coil, Sheet per kg, Lainnya : tidak dihitung (dicatat per kg)
```

Contoh dengan ρ = 2,70:

| Bahan | Perhitungan | Berat per lembar |
|---|---|---|
| Circle 1100 H0, 0,50 × 460 | π/4 × 460² × 0,50 × 2,70 / 1.000.000 | **0,2244 kg** |
| Circle 1100, 0,70 × 195 | π/4 × 195² × 0,70 × 2,70 / 1.000.000 | **0,0564 kg** |
| Circle 0,90 × 950 | π/4 × 950² × 0,90 × 2,70 / 1.000.000 | **1,7224 kg** |
| Sheet lembar persegi 2,00 × 500 × 750 | 500 × 750 × 2,00 × 2,70 / 1.000.000 | **2,0250 kg** |
| Oval 1,40 × 425 × 425 | π/4 × 425 × 425 × 1,40 × 2,70 / 1.000.000 | **0,5362 kg** |

Catatan:
- Bila bahan memakai **berat manual** (dari timbangan), angka itu yang dipakai, bukan rumus.
- Berat per lembar **disimpan** saat bahan dibuat. Mengubah density tidak mengubah berat lama kecuali administrator menjalankan **Hitung ulang berat**.
- Selisih rumus dengan daftar timbangan gudang umumnya di bawah 1,5%.

### Konversi lembar ↔ kg

```
berat (kg)   = jumlah lembar × berat per lembar
jumlah lembar = berat (kg) / berat per lembar
```

Contoh (circle 0,50 × 460, 0,2244 kg/lembar):
- 100 lembar = 100 × 0,2244 = **22,44 kg**
- 5.000 kg = 5.000 / 0,2244 ≈ **22.282 lembar**
- 1 ton ≈ 1.000 / 0,2244 ≈ **4.456 lembar**

(Angka lembar hanya informasi; yang dicatat dan dipegang sistem adalah **berat kg**.)

### Kebutuhan bahan untuk produksi produk (BOM)

```
kebutuhan bahan (kg) = jumlah unit produk × lembar per unit × berat per lembar
```

Contoh: produk memakai 1 body circle 0,90 × 950 (1,7224 kg). Memproduksi 2.500 unit butuh 2.500 × 1 × 1,7224 ≈ **4.306 kg**. Susut (%) pada BOM hanya untuk analisis, **tidak** otomatis ditambahkan.

## 3. Sisa order

```
sisa order (kg) = dipesan − sudah diterima sebelum go-live − diterima (penerimaan final) − ditutup
```

Contoh: dipesan 20.000, sebelum go-live 4.000, penerimaan final 9.000 (termasuk 500 reject), ditutup 1.000 → sisa = 20.000 − 4.000 − 9.000 − 1.000 = **6.000 kg**. Barang reject ikut dihitung sebagai "diterima".

Status baris: **Belum diterima** (belum ada penerimaan), **Sebagian**, **Selesai** (sisa ≤ 0), **Ditutup** (sisa ditutup manual).

**Nilai baris PO** = (dipesan kg / 1.000) × harga per ton. Contoh: 20.000 kg × 3.035 USD/ton → 20 × 3.035 = **60.700 USD**.

## 4. Selisih timbang vs packing list

```
selisih (kg) = berat timbang − packing list
selisih (%)  = selisih / packing list × 100
```

Ditandai **melebihi toleransi** bila nilai mutlak selisih % lebih besar dari toleransi (default **1%**, dapat diubah administrator di pengaturan).

Contoh: packing list 21.000, timbang 20.700 → selisih −300 kg = −1,43% → melebihi toleransi 1%. Timbang 20.900 → −0,48% → masih wajar.

## 5. Selisih opname

```
selisih = hasil hitung fisik − stok sistem pada tanggal dokumen
```

Contoh: hitung fisik 8.420, sistem 8.650 → selisih **−230 kg** (stok sistem dikurangi 230). Stok sistem dihitung ulang saat finalisasi, jadi gunakan tanggal dokumen yang tepat (tanggal hitung fisik).

## 6. Rata-rata pemakaian

Untuk setiap **bahan per gudang**:

```
pemakaian rata-rata per bulan = total pemakaian 12 bulan penuh terakhir ÷ jumlah bulan yang tersedia (maks. 12)
pemakaian harian               = pemakaian rata-rata per bulan ÷ 30
```

- "12 bulan penuh terakhir" **tidak termasuk bulan berjalan**.
- Pemakaian = jumlah gerakan **Pemakaian** (sudah memperhitungkan pembatalan/koreksi dokumen) ditambah riwayat pemakaian sebelum go-live bila ada. **Transfer, konversi bahan, dan opname tidak dihitung** sebagai pemakaian.
- Jumlah bulan tersedia dihitung dari bulan pemakaian pertama di gudang itu (maks. 12). Bila **kurang dari 3 bulan**, status **Riwayat kurang** (belum bisa menilai).
- Bahan tanpa pemakaian sama sekali dalam 12 bulan, atau berkelas **Tidak bergerak**, berstatus **Tidak dihitung**.

## 7. Titik order ulang dan status

Untuk setiap bahan per gudang:

```
titik order ulang = pemakaian harian × lead time (hari) + buffer
lead time         = lead time supplier utama bahan itu; bila kosong, 90 hari (default)
posisi stok       = stok Baik + sisa order
daya tahan (bulan)= (stok Baik + sisa order) ÷ pemakaian rata-rata per bulan
```

**Status:**

| Status | Syarat (diperiksa berurutan) |
|---|---|
| **Kritis** | Stok minus, **atau** stok Baik < buffer, **atau** posisi stok < titik order ulang |
| **Waspada** | Posisi stok < titik order ulang × **1,25** |
| **Aman** | Selain itu |
| **Riwayat kurang** | Riwayat pemakaian < 3 bulan (belum dinilai) |
| **Tidak dihitung** | Tidak ada pemakaian 12 bulan atau kelas Tidak bergerak |

Alasan peringatan: **minus**, **di bawah buffer**, **lewat titik order**, atau **mendekati titik order**.

Hal penting:
- Hanya stok **Baik** yang dihitung. **Reject tidak** dihitung sebagai stok.
- Sisa order (yang belum datang) ikut dihitung sebagai posisi stok.
- Bila **buffer = 0** untuk bahan tertentu, titik order hanya berdasarkan pemakaian × lead time.

### Contoh lengkap

Bahan X di gudang AA: pemakaian 12 bulan terakhir total **120.000 kg** (12 bulan riwayat). Supplier utama lead time **90 hari**. Buffer **5.000 kg**.

```
rata-rata per bulan = 120.000 / 12 = 10.000 kg
pemakaian harian    = 10.000 / 30  ≈ 333,3 kg
titik order ulang   = 333,3 × 90 + 5.000 = 35.000 kg
batas waspada       = 35.000 × 1,25 = 43.750 kg
```

| Stok Baik | Sisa order | Posisi stok | Daya tahan | Status |
|---:|---:|---:|---:|---|
| 30.000 | 20.000 | 50.000 | 5,0 bulan | **Aman** (≥ 43.750) |
| 15.000 | 25.000 | 40.000 | 4,0 bulan | **Waspada** (35.000 ≤ 40.000 < 43.750) |
| 12.000 | 20.000 | 32.000 | 3,2 bulan | **Kritis** (< 35.000) |
| 4.000 | 60.000 | 64.000 | 6,4 bulan | **Kritis** (stok < buffer 5.000, walau order banyak) |

**Berapa hari lagi harus order?** (selama posisi stok masih di atas titik order)

```
hari = (posisi stok − titik order ulang) ÷ pemakaian harian
```
Contoh baris Aman di atas: (50.000 − 35.000) / 333,3 ≈ **45 hari** sebelum menyentuh titik order ulang. Karena lead time 90 hari sudah dimasukkan ke titik order, order sebaiknya dibuat **tidak lebih lambat dari saat itu**.

**Berapa lama stok fisik saja cukup?** stok Baik ÷ pemakaian harian. Contoh: 30.000 / 333,3 ≈ **90 hari**.

### Per gudang (ringkasan)

Total semua bahan yang dihitung di gudang itu: (total stok Baik + total sisa order) ÷ total pemakaian rata-rata per bulan, dibandingkan dengan total titik order ulang gudang dan total buffer. Aturan status sama (Kritis bila ada bahan minus, stok < buffer, atau posisi < titik order; Waspada bila < titik × 1,25).

## 8. Kunci cepat: rumus dan jawabannya

| Pertanyaan | Rumus |
|---|---|
| Berapa berat 1 lembar circle? | π/4 × D² × t × 2,70 / 1.000.000 (kg; D, t dalam mm) |
| Berapa lembar dalam X kg? | X ÷ berat per lembar |
| Berapa kg dalam N lembar? | N × berat per lembar |
| Ton ke kg | × 1.000 |
| Sisa order? | dipesan − sebelum go-live − diterima − ditutup |
| Selisih timbang %? | (timbang − packing list) ÷ packing list × 100 |
| Selisih opname? | hitung fisik − stok sistem |
| Rata-rata pemakaian per bulan? | total 12 bulan penuh ÷ bulan tersedia |
| Titik order ulang? | (rata-rata per bulan ÷ 30) × lead time + buffer |
| Daya tahan stok? | (stok Baik + sisa order) ÷ rata-rata per bulan |
| Stok sekarang? | jumlah semua gerakan (masuk − keluar) |
