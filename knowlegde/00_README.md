# 00 · Knowledge Base ERP Gudang Bahan (untuk Bantuan)

Folder ini berisi pengetahuan tentang aplikasi **ERP Gudang Bahan Maspion Logam Jawa** dari sisi pengguna (staf gudang, admin input, kepala gudang, administrator). Isinya dipakai sebagai konteks untuk widget **Bantuan** (tombol melayang yang membuka jendela tanya-jawab), supaya pertanyaan yang sudah terjawab di sini tidak perlu ditanyakan ke pemilik sistem.

Semua isi ditulis dalam bahasa Indonesia dan mengikuti istilah yang tampil di layar aplikasi.

## Daftar berkas

| Berkas | Isi | Kapan dipakai |
|---|---|---|
| `01_PANDUAN_UMUM.md` | Gambaran aplikasi, menu, level user, login, ganti password, istilah, status dokumen | Pertanyaan dasar: "siapa boleh apa", "cara login", "arti istilah" |
| `02_MASTER_DATA.md` | Gudang, divisi, supplier, alloy, temper, bahan baku, parameter stok, mesin, produk, BOM | "Cara menambah bahan baru", "kenapa tidak bisa dihapus" |
| `03_ALUR_TRANSAKSI.md` | Langkah demi langkah PO, Kiriman, Penerimaan, Pemakaian, Transfer, Konversi bahan, Opname & koreksi | "Cara mencatat ...", "isi kolom ini apa" |
| `04_STOK_DAN_PERHITUNGAN.md` | Stok, kartu stok, daya tahan stok, titik order ulang, sisa order, berat bahan, contoh hitung | Semua pertanyaan angka dan rumus |
| `05_PERIODE_BATAL_EDIT.md` | Kunci periode, batal (void), edit dokumen final, stok minus, audit, akhir bulan | "Dokumen salah tapi sudah final", "periode terkunci" |
| `06_TANYA_JAWAB_DAN_MASALAH.md` | Pesan error yang sering muncul dan solusinya, pertanyaan yang sering diajukan | Pemecahan masalah |
| `07_ATURAN_ASISTEN_AI.md` | Cara Bantuan harus menjawab, batasan, kapan mengarahkan ke administrator | Dipasang paling atas pada system prompt |

## Cara memakai untuk widget Bantuan

1. **System prompt** = isi `07_ATURAN_ASISTEN_AI.md` + isi berkas `01` sampai `06` (urut nomor). Total sekitar 20 ribu token, cukup kecil untuk dimuat penuh pada setiap percakapan. Pakai **prompt caching** (blok knowledge ditandai `cache_control`) supaya biaya per pesan sangat murah.
2. Tidak perlu RAG/embedding selama ukurannya tetap di bawah sekitar 40 ribu token. Bila nanti membengkak, pisahkan per berkas dan pilih berkas berdasarkan kata kunci pertanyaan.
3. Berkas ini adalah **satu-satunya sumber** jawaban AI. Bila aplikasi berubah (fitur baru, aturan baru), perbarui berkas yang terkait dan tanggal di bagian "Terakhir diperbarui" di bawah.
4. Pertanyaan yang tidak terjawab oleh knowledge sebaiknya dicatat (pertanyaan + waktu + user) lalu ditinjau pemilik sistem untuk ditambahkan ke `06_TANYA_JAWAB_DAN_MASALAH.md`.

## Hal penting tentang keadaan aplikasi saat ini

Knowledge ini menggambarkan aplikasi **sebagaimana adanya sekarang**, bukan rencana. Beberapa hal yang sering salah dikira sudah ada:

- **Dashboard belum terhubung ke data transaksi.** Bagian dashboard tampil kosong ("Belum ada data stok…") sampai dihubungkan. Untuk melihat stok, daya tahan, dan peringatan, pakai halaman **Stok** dan **Kartu stok**.
- **Tidak ada impor Excel dari layar.** Data awal (master, PO, kiriman, saldo awal) dimuat oleh pengembang lewat seeder. Yang ada di layar: **ekspor ke CSV** pada daftar master.
- **Tidak ada "lupa password" mandiri.** Reset dilakukan administrator di menu **Kelola user**.
- **Notifikasi** saat ini hanya muncul untuk penutupan sisa order PO (dikirim ke administrator).
- Bantuan **tidak bisa membaca data langsung** (stok, nomor dokumen tertentu). Ia menjelaskan alur dan aturan, serta menghitung dari angka yang diberikan pengguna.

Terakhir diperbarui: 2 Desember 2026.
