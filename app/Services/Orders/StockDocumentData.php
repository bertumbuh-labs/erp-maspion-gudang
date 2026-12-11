<?php

namespace App\Services\Orders;

use App\Enums\AdjustmentType;
use App\Enums\StockStatus;
use App\Models\Adjustment;
use App\Models\Conversion;
use App\Models\Issue;
use App\Models\Material;
use App\Models\ProductionReturn;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Menyusun data tampil untuk dokumen stok internal (pemakaian, transfer, retur produksi, konversi,
 * dan penyesuaian stok) menjadi satu bentuk yang sama, supaya satu tampilan PDF dan satu pembuat Excel
 * bisa dipakai untuk semuanya. Semua dokumen berbahasa Indonesia dan beratnya dalam kg.
 *
 * Bentuk hasil: `title`, `reference`, `blocks` (kotak kiri), `details` (pasangan label dan nilai),
 * `columns` (`key`, `label`, `align`, `format`, `sum`, `width`, `xl`), `rows`, `summary`, `notes`, `signatures`.
 * Format kolom: `text`, `material` (nilai `[judul, keterangan]`), `int`, `kg`, `pct`.
 */
class StockDocumentData
{
    use FormatsExportDocuments;

    private const LANGUAGE = 'id';

    /** @return array<string, mixed> */
    public function build(Model $document): array
    {
        if (! $document->isPosted()) {
            throw new StockException('Hanya dokumen yang sudah final yang bisa diekspor.');
        }

        $data = match (true) {
            $document instanceof Issue => $this->issue($document),
            $document instanceof Transfer => $this->transfer($document),
            $document instanceof ProductionReturn => $this->productionReturn($document),
            $document instanceof Conversion => $this->conversion($document),
            $document instanceof Adjustment => $this->adjustment($document),
            default => throw new StockException('Jenis dokumen ini belum bisa diekspor.'),
        };

        $data['reference'] = $document->doc_no;
        $data['notes'] = $document->notes;
        $data['negative_reason'] = $document->negative_override_reason;
        $data['filename'] = $this->filename($data['file_prefix'], $document->doc_no, $data['file_suffix']);

        if (filled($data['negative_reason'])) {
            $data['details'][] = ['Alasan Stok Minus', (string) $data['negative_reason']];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function issue(Issue $issue): array
    {
        $issue->loadMissing(['warehouse', 'division', 'lines.material', 'lines.machine', 'lines.product']);

        return [
            'title' => 'BUKTI PEMAKAIAN BAHAN',
            'file_prefix' => 'PEMAKAIAN',
            'file_suffix' => $issue->warehouse->code,
            'blocks' => [
                ['heading' => 'GUDANG DAN DIVISI', 'lines' => array_values(array_filter([
                    $this->warehouseName($issue->warehouse),
                    'Divisi: '.$issue->division->code.' · '.$issue->division->name,
                ]))],
            ],
            'details' => $this->details([
                ['No. Pemakaian', $issue->doc_no],
                ['Tanggal', $this->date($issue->doc_date, self::LANGUAGE)],
                ['Shift', $issue->shift === null ? null : (string) $issue->shift],
            ]),
            'columns' => [
                $this->numberColumn(),
                $this->materialColumn('Bahan', 34, 34),
                ['key' => 'machine', 'label' => 'Mesin', 'align' => 'center', 'format' => 'text', 'width' => 14, 'xl' => 16],
                ['key' => 'product', 'label' => 'Produk', 'align' => 'left', 'format' => 'text', 'width' => 18, 'xl' => 24],
                ['key' => 'pieces', 'label' => 'Lembar', 'align' => 'right', 'format' => 'int', 'sum' => true, 'width' => 8, 'xl' => 10],
                ['key' => 'kg', 'label' => 'Berat Dipakai (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 18, 'xl' => 18],
            ],
            'rows' => $issue->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'no' => $index + 1,
                'material' => $this->material($line->material),
                'machine' => $line->machine?->code,
                'product' => $line->product?->name,
                'pieces' => $line->pieces,
                'kg' => (float) $line->issued_kg,
            ])->all(),
            'summary' => [],
            'signatures' => ['Petugas Gudang', 'Penerima (Produksi)', 'Mengetahui'],
        ];
    }

    /** @return array<string, mixed> */
    private function transfer(Transfer $transfer): array
    {
        $transfer->loadMissing(['fromWarehouse', 'toWarehouse', 'lines.material']);

        return [
            'title' => 'BUKTI TRANSFER ANTAR GUDANG',
            'file_prefix' => 'TRANSFER',
            'file_suffix' => $transfer->fromWarehouse->code.'-'.$transfer->toWarehouse->code,
            'blocks' => [
                ['heading' => 'GUDANG ASAL', 'lines' => array_values(array_filter([$this->warehouseName($transfer->fromWarehouse), $transfer->fromWarehouse->location]))],
                ['heading' => 'GUDANG TUJUAN', 'lines' => array_values(array_filter([$this->warehouseName($transfer->toWarehouse), $transfer->toWarehouse->location]))],
            ],
            'details' => $this->details([
                ['No. Transfer', $transfer->doc_no],
                ['Tanggal', $this->date($transfer->doc_date, self::LANGUAGE)],
            ]),
            'columns' => [
                $this->numberColumn(),
                $this->materialColumn('Bahan', 56, 50),
                ['key' => 'status', 'label' => 'Status Stok', 'align' => 'center', 'format' => 'text', 'width' => 14, 'xl' => 14],
                ['key' => 'kg', 'label' => 'Berat (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 25, 'xl' => 18],
            ],
            'rows' => $transfer->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'no' => $index + 1,
                'material' => $this->material($line->material),
                'status' => StockStatus::from($line->stock_status)->label(),
                'kg' => (float) $line->qty_kg,
            ])->all(),
            'summary' => [],
            'signatures' => ['Pengirim (Gudang Asal)', 'Penerima (Gudang Tujuan)', 'Mengetahui'],
        ];
    }

    /** @return array<string, mixed> */
    private function productionReturn(ProductionReturn $return): array
    {
        $return->loadMissing(['warehouse', 'division', 'lines.material', 'lines.issuedMaterial']);

        return [
            'title' => 'BUKTI RETUR PRODUKSI',
            'file_prefix' => 'RETUR',
            'file_suffix' => $return->warehouse->code,
            'blocks' => [
                ['heading' => 'GUDANG DAN DIVISI', 'lines' => array_values(array_filter([
                    $this->warehouseName($return->warehouse),
                    $return->division ? 'Divisi: '.$return->division->code.' · '.$return->division->name : null,
                ]))],
            ],
            'details' => $this->details([
                ['No. Retur', $return->doc_no],
                ['Tanggal', $this->date($return->doc_date, self::LANGUAGE)],
            ]),
            'columns' => [
                $this->numberColumn(),
                ['key' => 'issued', 'label' => 'Bahan Dikeluarkan', 'align' => 'left', 'format' => 'material', 'width' => 27, 'xl' => 34],
                ['key' => 'material', 'label' => 'Kembali Sebagai', 'align' => 'left', 'format' => 'material', 'width' => 27, 'xl' => 34],
                ['key' => 'quality', 'label' => 'Kualitas', 'align' => 'center', 'format' => 'text', 'width' => 10, 'xl' => 10],
                ['key' => 'effect', 'label' => 'Dampak Stok', 'align' => 'center', 'format' => 'text', 'width' => 14, 'xl' => 20],
                ['key' => 'kg', 'label' => 'Berat (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 12, 'xl' => 15],
            ],
            'rows' => $return->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'no' => $index + 1,
                'issued' => $this->material($line->issuedMaterial),
                'material' => $this->material($line->material),
                'quality' => StockStatus::from($line->quality)->label(),
                'effect' => $line->offsetsUsage() ? 'Kurangi pemakaian' : 'Masuk stok baru',
                'kg' => (float) $line->returned_kg,
            ])->all(),
            'summary' => [],
            'signatures' => ['Pengembali (Produksi)', 'Petugas Gudang', 'Mengetahui'],
        ];
    }

    /** @return array<string, mixed> */
    private function conversion(Conversion $conversion): array
    {
        $conversion->loadMissing(['warehouse', 'sourceMaterial', 'lines.material']);

        $source = (float) $conversion->source_kg;
        $result = round((float) $conversion->lines->sum('result_kg'), 3);

        return [
            'title' => 'BUKTI KONVERSI BAHAN',
            'file_prefix' => 'KONVERSI',
            'file_suffix' => $conversion->warehouse->code,
            'blocks' => [
                ['heading' => 'GUDANG', 'lines' => [$this->warehouseName($conversion->warehouse)]],
                ['heading' => 'BAHAN ASAL', 'lines' => array_values(array_filter([
                    $this->description((string) $conversion->sourceMaterial->display_name, self::LANGUAGE),
                    $this->formLabel($conversion->sourceMaterial->form->value, self::LANGUAGE).' · '.StockStatus::from($conversion->stock_status)->label(),
                ]))],
            ],
            'details' => $this->details([
                ['No. Konversi', $conversion->doc_no],
                ['Tanggal', $this->date($conversion->doc_date, self::LANGUAGE)],
            ]),
            'columns' => [
                $this->numberColumn(),
                $this->materialColumn('Bahan Hasil', 55, 50),
                ['key' => 'kg', 'label' => 'Berat Hasil (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 22, 'xl' => 18],
                ['key' => 'share', 'label' => 'Porsi (%)', 'align' => 'right', 'format' => 'pct', 'sum' => true, 'width' => 18, 'xl' => 12],
            ],
            'rows' => $conversion->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'no' => $index + 1,
                'material' => $this->material($line->material),
                'kg' => (float) $line->result_kg,
                'share' => $source > 0 ? (float) $line->result_kg / $source * 100 : null,
            ])->all(),
            'summary' => [
                ['Berat bahan asal', $source, 'kg'],
                ['Total berat hasil', $result, 'kg'],
                ['Afalan', (float) $conversion->scrap_kg, 'kg'],
                ['Rendemen', $source > 0 ? $result / $source * 100 : 0.0, 'pct'],
            ],
            'signatures' => ['Petugas Gudang', 'Mengetahui'],
        ];
    }

    /** @return array<string, mixed> */
    private function adjustment(Adjustment $adjustment): array
    {
        $adjustment->loadMissing(['warehouse', 'lines.material']);

        $type = $adjustment->type;
        $lines = $adjustment->lines->sortBy('id')->values();
        $status = fn (?string $value): string => $value === null ? '-' : StockStatus::from($value)->label();

        $columns = [$this->numberColumn(), $this->materialColumn('Bahan', 34, 38)];
        $rows = $lines->map(fn ($line, int $index): array => [
            'no' => $index + 1,
            'material' => $this->material($line->material),
            'status' => $status($line->stock_status),
        ])->all();

        if ($type->usesCount()) {
            $columns[] = ['key' => 'status', 'label' => 'Status', 'align' => 'center', 'format' => 'text', 'width' => 10, 'xl' => 10];
            $columns[] = ['key' => 'system', 'label' => 'Stok Sistem (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 18, 'xl' => 16];
            $columns[] = ['key' => 'counted', 'label' => 'Hitung Fisik (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 18, 'xl' => 16];
            $columns[] = ['key' => 'adjust', 'label' => 'Selisih (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 15, 'xl' => 14];

            foreach ($lines as $index => $line) {
                $rows[$index] += ['system' => (float) $line->system_kg, 'counted' => (float) $line->counted_kg, 'adjust' => (float) $line->adjust_kg];
            }
        } elseif ($type === AdjustmentType::Reclass) {
            $columns[] = ['key' => 'status', 'label' => 'Dari Status', 'align' => 'center', 'format' => 'text', 'width' => 14, 'xl' => 14];
            $columns[] = ['key' => 'to_status', 'label' => 'Menjadi Status', 'align' => 'center', 'format' => 'text', 'width' => 14, 'xl' => 14];
            $columns[] = ['key' => 'adjust', 'label' => 'Jumlah (kg)', 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 25, 'xl' => 16];

            foreach ($lines as $index => $line) {
                $rows[$index] += ['to_status' => $status($line->to_stock_status), 'adjust' => abs((float) $line->adjust_kg)];
            }
        } else {
            $label = $type === AdjustmentType::Scrap ? 'Jumlah Afalan (kg)' : 'Penyesuaian (kg)';
            $columns[] = ['key' => 'status', 'label' => 'Status', 'align' => 'center', 'format' => 'text', 'width' => 10, 'xl' => 10];
            $columns[] = ['key' => 'adjust', 'label' => $label, 'align' => 'right', 'format' => 'kg', 'sum' => true, 'width' => 18, 'xl' => 18];
            $columns[] = ['key' => 'reason', 'label' => 'Alasan', 'align' => 'left', 'format' => 'text', 'width' => 20, 'xl' => 30];

            foreach ($lines as $index => $line) {
                $rows[$index] += ['adjust' => (float) $line->adjust_kg, 'reason' => $line->reason];
            }
        }

        return [
            'title' => match ($type) {
                AdjustmentType::Opening => 'BUKTI SALDO AWAL STOK',
                AdjustmentType::StockCount => 'BERITA ACARA OPNAME STOK',
                AdjustmentType::Correction => 'BUKTI KOREKSI STOK',
                AdjustmentType::Scrap => 'BERITA ACARA AFALAN / BARANG RUSAK',
                AdjustmentType::Reclass => 'BUKTI PINDAH STATUS STOK',
            },
            'file_prefix' => 'OPNAME',
            'file_suffix' => $adjustment->warehouse->code,
            'blocks' => [
                ['heading' => 'GUDANG', 'lines' => [$this->warehouseName($adjustment->warehouse)]],
            ],
            'details' => $this->details([
                ['No. Dokumen', $adjustment->doc_no],
                ['Tanggal', $this->date($adjustment->doc_date, self::LANGUAGE)],
                ['Jenis', $type->label()],
            ]),
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [],
            'signatures' => $type === AdjustmentType::StockCount
                ? ['Petugas Hitung', 'Kepala Gudang', 'Mengetahui']
                : ['Petugas Gudang', 'Mengetahui'],
        ];
    }

    /**
     * @param  list<array{0: string, 1: ?string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    private function details(array $pairs): array
    {
        return array_values(array_map(
            fn (array $pair): array => [$pair[0], (string) $pair[1]],
            array_filter($pairs, fn (array $pair): bool => filled($pair[1])),
        ));
    }

    /** @return array{0: string, 1: string} */
    private function material(Material $material): array
    {
        return [
            $this->description((string) $material->display_name, self::LANGUAGE),
            $this->formLabel($material->form->value, self::LANGUAGE),
        ];
    }

    private function warehouseName(Warehouse $warehouse): string
    {
        return $warehouse->code.' · '.$warehouse->name;
    }

    /** @return array<string, mixed> */
    private function numberColumn(): array
    {
        return ['key' => 'no', 'label' => 'No.', 'align' => 'center', 'format' => 'int', 'width' => 5, 'xl' => 6];
    }

    /** @return array<string, mixed> */
    private function materialColumn(string $label, int $width, int $excelWidth): array
    {
        return ['key' => 'material', 'label' => $label, 'align' => 'left', 'format' => 'material', 'width' => $width, 'xl' => $excelWidth];
    }

    private function filename(string $prefix, string $docNo, string $suffix): string
    {
        return Str::of($prefix.'-'.$docNo.'-'.$suffix)->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString();
    }
}
