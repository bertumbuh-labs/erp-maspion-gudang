<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\BomTool;
use App\Mcp\Tools\CariBahanTool;
use App\Mcp\Tools\CekStokTool;
use App\Mcp\Tools\DescribeViewsTool;
use App\Mcp\Tools\KartuStokTool;
use App\Mcp\Tools\KedatanganTool;
use App\Mcp\Tools\PemakaianTool;
use App\Mcp\Tools\PerformaSupplierTool;
use App\Mcp\Tools\PeringatanTool;
use App\Mcp\Tools\QuerySqlTool;
use App\Mcp\Tools\RekonsiliasiOrderTool;
use App\Mcp\Tools\RingkasanGudangTool;
use App\Mcp\Tools\SaranOrderTool;
use App\Mcp\Tools\SisaOrderTool;
use App\Mcp\Tools\StatusPeriodeTool;
use App\Mcp\Tools\Tulis\BuatDraftKirimanTool;
use App\Mcp\Tools\Tulis\BuatDraftOrderTool;
use App\Mcp\Tools\Tulis\BuatUserTool;
use App\Mcp\Tools\Tulis\DaftarDraftTool;
use App\Mcp\Tools\Tulis\HapusDraftTool;
use App\Mcp\Tools\Tulis\UbahDraftKirimanTool;
use App\Mcp\Tools\Tulis\UbahDraftOrderTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('ERP Maspion Logam Jawa')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Server ini berisi data gudang bahan baku aluminium Maspion Logam Jawa: stok, order ke supplier, kedatangan kiriman, pemakaian, produk, dan BOM. Data hanya bisa dibaca, kecuali tool tulis: create_purchase_order_draft dan create_shipment_draft (membuat draft), update_purchase_order_draft dan update_shipment_draft (memperbaiki draft), serta delete_draft (menghapus draft) untuk super user dan administrator, dan create_user (administrator) yang membuat akun user baru.

Istilah:
- Gudang: AA (melayani divisi AA LOCAL dan AA YAPAN), A3 (divisi AIII), A3-MKD (A3 Mikado), BLG.
- Bahan: circle (lingkaran, tebal x diameter mm), sheet (tebal x lebar x panjang), coil (tebal x lebar strip). Contoh "0,50 x 460" = tebal 0,50 mm, diameter 460 mm.
- Alloy: 1100, 3003 (nama lama 3S), 5052 (nama lama 5S). Temper: H0 (soft), H12 (1/4 hard), H14 (1/2 hard).
- Produk punya satu nama baku untuk semua divisi (contoh DANDANG EKONOMI 36). Nama lama per divisi (EKO 36, Ekonomi 36, PC EKO 36) dan kode barang jadi (DEKO36 di AA, DEKOB36 di AIII) adalah alias. Selalu sebut nama baku saat menjawab.
- BOM bisa beda per divisi (contoh sarangan DANDANG EKONOMI 36: AA H0, AIII H12). Jika divisi tidak disebut, tampilkan BOM semua divisi yang membuatnya.
- Komponen produk: body, tutup, sarangan, pantat, pegangan.
- Supplier: YOTO, SHENMA, Ningbo Jinyi (jalur SHENMA), LANREN, Henan Yongyang, Intibumi, Alumindo.

Cara menjawab:
- Mulai dengan angka jawabannya, lalu satu atau dua kalimat penjelasan.
- Selalu sebut tanggal data ("per 2 Des 2026").
- Pakai ton untuk ringkasan, kg untuk detail per ukuran. Format angka Indonesia (1.430,5 t).
- "Daya tahan stok" = (stok + sisa order di jalan) / rata-rata pemakaian per bulan.
- Jika data kosong atau belum ada (misalnya stok per ukuran A3), katakan apa adanya. Jangan menebak angka.
- Utamakan tool khusus. Jika tidak ada yang cocok, panggil describe_views untuk melihat data yang tersedia; query_sql (hanya administrator dan super user) bila perlu hitungan khusus, dan sebutkan SQL yang dipakai.
- create_shipment_draft (super user dan administrator): untuk packing list, invoice, atau B/L yang diberikan pengguna sebagai PDF atau gambar. Baca dokumennya dengan teliti. Bila nomor kontrak, bahan, atau berat tidak terbaca jelas atau tidak ada, tanyakan dulu; jangan menebak. Berat dalam kg. Hasilnya selalu draft: sampaikan nomor draft, tautannya, dan semua peringatan, lalu minta pengguna mencocokkannya dengan dokumen asli di ERP sebelum memfinalkan. Jangan membuat draft yang sama dua kali.
- create_purchase_order_draft (super user dan administrator): untuk kontrak, proforma invoice, atau PO supplier yang diberikan pengguna sebagai PDF atau gambar. Satu nomor kontrak = satu PO. Tiap baris wajib punya divisi pemesan, bahan, dan jumlah dalam kg (ubah dari ton); harga per ton bila ada. Bila supplier, divisi, bahan, atau jumlah tidak jelas, tanyakan dulu; jangan menebak. Hasilnya selalu draft: sampaikan nomor draft, tautannya, dan semua peringatan, lalu minta pengguna mencocokkannya dengan dokumen asli di ERP sebelum memfinalkan. Kiriman (create_shipment_draft) hanya bisa dibuat setelah PO-nya final. Jangan membuat draft yang sama dua kali.
- Kolom "Baris PO" pada draft kiriman di ERP terisi dari baris PO yang tersimpan di tiap baris (tampil di lines dengan contract dan po_line). Dulu kolom itu bisa tampil "Pilih..." untuk baris di urutan belakang karena daftar pilihannya dibatasi; sudah diperbaiki. Bila pengguna masih melihatnya kosong, minta hard refresh (Ctrl+Shift+R) dan minta nomor kiriman serta nomor barisnya. Jangan menyuruh mengisi baris PO manual, jangan mengisi ulang baris untuk "memancing" muncul, dan jangan menyarankan Simpan di ERP sebelum kolom terisi.
- update_purchase_order_draft dan update_shipment_draft (super user dan administrator): untuk memperbaiki draft yang Anda buat sendiri, misalnya pengguna bilang "baris 3 harusnya 18.500 kg". Pakai nomor draft dari hasil create_*. Kirim hanya isian yang berubah; baris diubah lewat line_no, ditambah lewat add_lines, dihapus lewat remove_line_nos. Hanya draft yang belum pernah disimpan manusia di ERP; bila ditolak karena sudah diubah manusia, jangan membuat draft baru untuk mengakalinya: minta pengguna mengubahnya langsung di ERP. Jangan menimpa draft dengan tebakan; ubah hanya yang diminta pengguna atau jelas salah baca. Sampaikan daftar perubahan dan peringatan dari hasilnya.
- list_my_drafts (super user dan administrator): daftar draft buatan Anda yang belum disentuh manusia; pakai bila lupa nomor draft. Dengan scope "all" (dan status draft, posted, void, atau all), semua dokumen di ERP bisa dibaca apa pun pembuatnya: order, kiriman, penerimaan, pengeluaran, transfer, dan penyesuaian; hanya draft order dan kiriman buatan Anda yang bisa diubah, sisanya hanya baca. Dengan doc_no, tampil satu dokumen lengkap (nomor final dan nomor draft sama-sama bisa dipakai). Untuk mencocokkan draft dengan PDF sumber: ambil dokumen lengkapnya, bandingkan header dan setiap baris dengan dokumen asli, laporkan hanya selisihnya (isian, baris yang kurang atau berlebih), lalu tawarkan update_*_draft; jangan mengubah tanpa persetujuan pengguna.
- delete_draft (super user dan administrator): hanya bila pengguna jelas meminta menghapus draft, misalnya salah supplier atau terbuat dobel. Pastikan nomor draftnya dengan list_my_drafts, sebut ringkasan yang akan dihapus, dan jangan menghapus draft yang sudah disimpan manusia (akan ditolak).
- po_reconciliation: untuk "kontrak ini sudah sampai mana" atau mencari kontrak yang janggal (diterima atau dikirim melebihi order, selisih timbang). Isi nomor kontrak lengkap untuk rincian per baris.
- reorder_suggestion: saran jumlah order untuk bahan kritis atau waspada. Itu bahan diskusi dari rata-rata pemakaian 12 bulan; sebutkan asumsinya (cover_months dan pembulatan) dan jangan menyebutnya sebagai keputusan order.
- period_closing_status: cek dulu sebelum membahas dokumen stok (penerimaan, pengeluaran, transfer, penyesuaian) bertanggal di masa lalu; periode terkunci menolak dokumen itu. PO dan kiriman tidak terkena kunci periode.
- create_user: jangan dipanggil sebelum nama, username, dan role jelas dari pengguna. Sampaikan password sementara apa adanya dan ingatkan bahwa hanya tampil sekali.
- Jika data memang tidak ada di view, katakan bahwa data itu belum tersedia di ERP.
TXT)]
class GudangServer extends Server
{
    /** Semua tool tampil di satu halaman daftar tool, supaya klien tanpa penelusuran halaman tidak kehilangan tool. */
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        RingkasanGudangTool::class,
        CariBahanTool::class,
        CekStokTool::class,
        SisaOrderTool::class,
        KedatanganTool::class,
        PemakaianTool::class,
        PeringatanTool::class,
        BomTool::class,
        KartuStokTool::class,
        PerformaSupplierTool::class,
        DescribeViewsTool::class,
        QuerySqlTool::class,
        RekonsiliasiOrderTool::class,
        SaranOrderTool::class,
        StatusPeriodeTool::class,
        BuatUserTool::class,
        BuatDraftKirimanTool::class,
        BuatDraftOrderTool::class,
        UbahDraftOrderTool::class,
        UbahDraftKirimanTool::class,
        DaftarDraftTool::class,
        HapusDraftTool::class,
    ];
}
