<?php

namespace App\Services\Orders;

use App\Models\Material;
use App\Models\Warehouse;
use App\Services\Stock\StockCardReport;
use App\Services\Stock\StockOverviewReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Menyusun laporan stok (stok per gudang dan kartu stok) menjadi bentuk data yang sama dengan dokumen stok,
 * supaya `StockDocumentExport` bisa mencetaknya ke PDF dan Excel. Laporan tidak punya tanda tangan,
 * semua angka dalam kg, dan mengikuti filter yang sedang tampil di halaman.
 */
class StockReportData
{
    use FormatsExportDocuments;

    private const LANGUAGE = 'id';

    public function __construct(
        private readonly StockOverviewReport $overview,
        private readonly StockCardReport $card,
    ) {}

    /** @return array<string, mixed> */
    public function overview(string $warehouse, string $status, bool $showEmpty, string $search): array
    {
        $warehouseModel = ctype_digit($warehouse) ? Warehouse::query()->find((int) $warehouse) : null;
        $statusLabel = StockOverviewReport::STATUSES[$status][1] ?? null;
        $now = Carbon::now();

        $rows = $this->overview->query($warehouse, $status, $showEmpty, $search)->get()
            ->values()
            ->map(fn (object $row, int $index): array => [
                'no' => $index + 1,
                'warehouse' => $row->warehouse_code,
                'material' => [(string) $row->material_name, (string) $row->material_code],
                'good' => (float) $row->stock_good_kg,
                'reject' => (float) $row->stock_reject_kg,
                'open_order' => (float) $row->open_order_kg,
                'avg_monthly' => $row->avg_monthly_kg === null ? null : (float) $row->avg_monthly_kg,
                'runway' => $row->runway_months === null ? null : (float) $row->runway_months,
                'status' => StockOverviewReport::STATUSES[$row->status][1] ?? (string) $row->status,
            ])->all();

        return [
            'title' => 'LAPORAN STOK PER GUDANG',
            'reference' => 'STOK-'.$now->format('Ymd'),
            'orientation' => 'landscape',
            'filename' => $this->filename('STOK', $warehouseModel?->code ?? 'SEMUA', $now->format('Ymd')),
            'blocks' => [
                ['heading' => 'FILTER', 'lines' => array_values(array_filter([
                    'Gudang: '.($warehouseModel === null ? 'Semua gudang' : $warehouseModel->code.' · '.$warehouseModel->name),
                    'Status: '.($statusLabel ?? 'Semua'),
                    trim($search) === '' ? null : 'Pencarian: '.trim($search),
                    $showEmpty ? 'Termasuk bahan tanpa stok' : 'Bahan tanpa stok tidak ditampilkan',
                ]))],
            ],
            'details' => [
                ['Tanggal Cetak', $this->date($now, self::LANGUAGE)],
                ['Jumlah Baris', (string) count($rows)],
                ['Satuan Berat', 'kg'],
            ],
            'columns' => [
                ['key' => 'no', 'label' => 'No.', 'align' => 'center', 'format' => 'int', 'width' => 4, 'xl' => 6],
                ['key' => 'warehouse', 'label' => 'Gudang', 'align' => 'center', 'format' => 'text', 'width' => 7, 'xl' => 10],
                ['key' => 'material', 'label' => 'Bahan', 'align' => 'left', 'format' => 'material', 'width' => 29, 'xl' => 38],
                ['key' => 'good', 'label' => 'Stok Good (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 11, 'xl' => 16],
                ['key' => 'reject', 'label' => 'Reject (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 10, 'xl' => 16],
                ['key' => 'open_order', 'label' => 'Order Jalan (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 11, 'xl' => 16],
                ['key' => 'avg_monthly', 'label' => 'Rata-rata/Bulan (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 11, 'xl' => 18],
                ['key' => 'runway', 'label' => 'Ketahanan (bulan)', 'align' => 'right', 'format' => 'dec1', 'width' => 9, 'xl' => 12],
                ['key' => 'status', 'label' => 'Status', 'align' => 'center', 'format' => 'text', 'width' => 8, 'xl' => 16],
            ],
            'rows' => $rows,
            'summary' => [],
            'notes' => 'Stok good dipakai untuk menghitung ketahanan. Stok reject dipisah.',
            'signatures' => [],
        ];
    }

    /** @return array<string, mixed> */
    public function stockCard(int $warehouseId, int $materialId, string $stockStatus, string $from, string $to): array
    {
        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $material = Material::withTrashed()->findOrFail($materialId);
        $card = $this->card->build($warehouseId, $materialId, $stockStatus, $from, $to);
        $now = Carbon::now();
        $showStatus = $stockStatus === 'all';

        $rows = [[
            'date' => null,
            'doc_no' => 'Saldo awal',
            'type' => null,
            'status' => null,
            'note' => null,
            'in' => null,
            'out' => null,
            'balance' => $card['opening'],
        ]];

        foreach ($card['rows'] as $row) {
            $rows[] = [
                'date' => Carbon::parse($row['date'])->format('d-m-Y'),
                'doc_no' => $row['doc_no'],
                'type' => $row['type'].($row['reversal'] ? ' (pembalik)' : ''),
                'status' => $row['status'],
                'note' => $row['note'],
                'in' => $row['in'],
                'out' => $row['out'],
                'balance' => $row['balance'],
            ];
        }

        $columns = array_values(array_filter([
            ['key' => 'date', 'label' => 'Tanggal', 'align' => 'center', 'format' => 'text', 'width' => 10, 'xl' => 12],
            ['key' => 'doc_no', 'label' => 'Dokumen', 'align' => 'left', 'format' => 'text', 'width' => $showStatus ? 15 : 17, 'xl' => 22],
            ['key' => 'type', 'label' => 'Jenis', 'align' => 'left', 'format' => 'text', 'width' => $showStatus ? 13 : 15, 'xl' => 18],
            $showStatus ? ['key' => 'status', 'label' => 'Status', 'align' => 'center', 'format' => 'text', 'width' => 7, 'xl' => 9] : null,
            ['key' => 'note', 'label' => 'Keterangan', 'align' => 'left', 'format' => 'text', 'width' => $showStatus ? 22 : 26, 'xl' => 34],
            ['key' => 'in', 'label' => 'Masuk (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 11, 'xl' => 15],
            ['key' => 'out', 'label' => 'Keluar (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 11, 'xl' => 15],
            ['key' => 'balance', 'label' => 'Saldo (kg)', 'align' => 'right', 'format' => 'kg', 'width' => 11, 'xl' => 15],
        ]));

        $summary = [['Saldo Akhir', $card['closing'], 'kg']];

        if ($showStatus) {
            $summary[] = ['Saldo Akhir Good', $card['closingByStatus']['good'], 'kg'];
            $summary[] = ['Saldo Akhir Reject', $card['closingByStatus']['reject'], 'kg'];
        }

        return [
            'title' => 'KARTU STOK',
            'reference' => 'KARTU-'.$warehouse->code.'-'.$material->code,
            'orientation' => 'landscape',
            'filename' => $this->filename('KARTU-STOK', $warehouse->code.'-'.$material->code, $now->format('Ymd')),
            'blocks' => [
                ['heading' => 'GUDANG DAN BAHAN', 'lines' => [
                    $warehouse->code.' · '.$warehouse->name,
                    $this->description((string) $material->display_name, self::LANGUAGE),
                    'Kode: '.$material->code,
                ]],
            ],
            'details' => array_values(array_filter([
                ['Status Stok', ['all' => 'Semua (good + reject)', 'good' => 'Good', 'reject' => 'Reject'][$stockStatus] ?? $stockStatus],
                ['Dari Tanggal', filled($from) ? Carbon::parse($from)->format('d-m-Y') : 'Awal'],
                ['Sampai Tanggal', filled($to) ? Carbon::parse($to)->format('d-m-Y') : 'Sekarang'],
                ['Tanggal Cetak', $this->date($now, self::LANGUAGE)],
            ])),
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $summary,
            'notes' => $card['truncated']
                ? 'Memuat '.StockCardReport::MAX_ROWS.' gerakan terakhir. Saldo awal sudah memuat gerakan sebelumnya. Persempit dengan tanggal untuk melihat yang lebih lama.'
                : null,
            'signatures' => [],
        ];
    }

    private function filename(string $prefix, string $middle, string $suffix): string
    {
        return Str::of($prefix.'-'.$middle.'-'.$suffix)->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString();
    }
}
