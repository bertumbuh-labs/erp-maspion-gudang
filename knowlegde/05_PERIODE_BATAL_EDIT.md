# 05 · Kunci Periode, Batal, Edit Dokumen Final, dan Akhir Bulan

## 1. Dokumen sudah final tapi salah. Apa yang bisa dilakukan?

Ada tiga cara, dari yang paling ringan:

| Situasi | Tindakan | Siapa |
|---|---|---|
| Hanya isi (berat, bahan, tanggal, catatan) yang salah, periode belum dikunci | **Edit dokumen final** lalu **Simpan perubahan** | Semua user (di gudangnya), dengan syarat di bawah |
| Dokumen salah total atau seharusnya tidak ada | **Batalkan dokumen** (void) | Super User / Administrator |
| Stok salah tanpa jelas dokumennya | **Opname & koreksi** (Koreksi atau Opname) | Finalkan oleh Super User / Administrator |

Dokumen final **tidak bisa dihapus**. Hanya draft yang bisa dihapus.

## 2. Edit dokumen final

- Buka dokumen final, ubah isi, klik **Simpan perubahan**. Muncul konfirmasi yang mengingatkan bahwa stok akan berubah.
- **Nomor dokumen tetap sama.** Di belakang layar, sistem menulis **jurnal pembalik** untuk nilai lama, lalu gerakan baru untuk nilai baru. Kartu stok memperlihatkan keduanya (yang pembalik ditandai).
- Syarat edit berhasil:
  1. Anda punya hak mengubah dokumen di **gudang itu** (user terikat gudang hanya gudangnya).
  2. **Periode** tanggal lama **dan** tanggal baru belum dikunci.
  3. Hasil edit **tidak membuat stok minus** di tanggal mana pun. Bila membuat minus, hanya **Super User/Administrator** yang bisa, dengan mengisi **Alasan bila stok menjadi minus**.
  4. Dokumen bukan **Batal**. Dokumen Batal tidak bisa diedit lagi.
  5. Untuk **Opname & koreksi** difinalkan, hanya Super User/Administrator.
- **PO dan Kiriman final** juga bisa diedit dan **tidak** terkena kunci periode. Perubahan baris PO/kiriman tidak mengubah stok.

## 3. Batal (void)

- Hanya **Super User/Administrator**. Di dokumen final, isi **Alasan membatalkan** (wajib, maksimal 160 karakter) lalu klik **Batalkan dokumen** dan konfirmasi.
- Gerakan stok dokumen itu **dibalik**, status menjadi **Batal**, tercatat siapa, kapan, dan alasannya. **Tidak bisa dikembalikan.**
- Pembatalan bisa ditolak bila membuat stok minus di tanggal sesudahnya (mis. membatalkan penerimaan yang sudah dipakai produksi). Dalam kasus itu: batalkan/ubah pemakaian yang bergantung padanya dulu, atau Super User/Administrator mengisi **Alasan bila stok menjadi minus** sebelum membatalkan.
- Pembatalan ditolak bila periode terkunci.
- **PO** tidak bisa dibatalkan bila sudah dipakai di Kiriman; **Kiriman** tidak bisa dibatalkan bila sudah dipakai di Penerimaan. Batalkan dokumen turunannya lebih dulu.
- Setelah dibatalkan, **dokumen pengganti** dibuat sebagai dokumen baru bila perlu.

## 4. Stok minus

- Finalisasi/edit/batal yang membuat stok sebuah bahan **minus di tanggal mana pun** ditolak: "Stok tidak mencukupi: {bahan} di gudang {kode} ({status}) menjadi {x} kg pada {tanggal}."
- Penyebab tersering: **penerimaan belum diinput** atau tanggalnya lebih lambat dari pemakaian. Solusi: input/perbaiki penerimaan, lalu ulangi.
- Super User/Administrator dapat memfinalkan dengan **alasan** bila memang harus. Dokumen ditandai "Difinalkan minus. Alasan: …", dan bahan itu muncul sebagai kritis di halaman **Stok** sampai stoknya normal.
- Penerimaan yang **memperbaiki** stok minus tidak ditolak oleh aturan ini.

## 5. Kunci periode

Menu **Kunci periode** (Super User dan Administrator).

- Tabel: baris = bulan (12 bulan terakhir), kolom = gudang. Sel menampilkan **Kunci** (tombol) atau **Terkunci** (dengan tombol **Buka** untuk administrator).
- Yang dikunci adalah **dokumen yang mengubah stok** (Penerimaan, Pemakaian, Transfer, Konversi bahan, Opname & koreksi) untuk **gudang dan bulan** itu. **PO dan Kiriman tidak dikunci.**
- Setelah terkunci, dokumen stok bertanggal di bulan itu **tidak bisa dibuat, diubah, dibatalkan, atau dipindah** ke/dari bulan itu. Pesan: "Periode {YYYY-MM} di gudang {kode} sudah dikunci. Dokumen tidak bisa dibuat, diubah, atau dibatalkan."
- Syarat mengunci:
  - Periode tidak boleh di masa depan: "Periode tidak valid atau belum berjalan."
  - **Tidak boleh ada draft** di gudang dan bulan itu (Penerimaan, Pemakaian, Opname, dan Transfer yang menyentuh gudang itu): "Masih ada N dokumen draft di {gudang} pada {periode}. Finalkan atau hapus dulu sebelum mengunci."
  - Belum terkunci sebelumnya.
- **Buka kembali** (hanya **Administrator**): klik **Buka**, isi **alasan** (wajib), konfirmasi. Tercatat siapa dan alasannya.
- Transfer: periode terkunci di **salah satu** gudang (asal atau tujuan) menolak dokumen.

## 6. Alur akhir bulan yang disarankan (per gudang)

1. Pastikan **semua penerimaan dan pemakaian** bulan itu sudah final (tidak ada draft tertinggal; cek daftar dokumen dengan filter Status = Draft dan Bulan).
2. Lakukan **opname fisik**, buat dokumen **Opname** dengan tanggal hari hitung fisik (atau akhir bulan), isi hasil hitung per bahan dan per status, minta Super User **memfinalkan**.
3. Periksa **Stok** dan **Kartu stok** untuk bahan yang selisihnya besar atau berstatus kritis/minus.
4. Super User **mengunci periode** di menu Kunci periode.
5. Laporan bulan itu dianggap final.

## 7. Audit dan jejak

- Setiap finalisasi, edit dokumen final, dan pembatalan tercatat di log audit (siapa, kapan, apa yang berubah). Log ini tidak dapat diubah atau dihapus.
- Saat ini belum ada layar khusus untuk membaca log audit. Bila perlu penelusuran, hubungi pemilik sistem.
- Pada dokumen final terlihat siapa yang memfinalkan dan kapan; pada dokumen batal terlihat siapa, kapan, dan alasan pembatalan.

## 8. Notifikasi

Menu **Notifikasi** menampilkan pemberitahuan untuk Anda atau untuk level Anda. Saat ini notifikasi yang ada: **penutupan sisa order PO** (untuk administrator). Tombol **Tandai dibaca** atau **Tandai semua sudah dibaca**. Jumlah yang belum dibaca tampil di samping menu.
