<?php

namespace App\Services\Orders;

use App\Enums\StockStatus;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Setting;
use App\Support\CompanyProfile;
use App\Support\StockException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * PDF dan Excel bukti penerimaan barang, dengan kop perusahaan. Hanya penerimaan yang sudah final.
 * Dokumen ini untuk arsip gudang, jadi selalu berbahasa Indonesia dan beratnya dalam kg.
 */
class ReceiptExport
{
    use FormatsExportDocuments;

    private const LANGUAGE = 'id';

    /** @var array<string, string> */
    private const LABELS = [
        'title' => 'BUKTI PENERIMAAN BARANG',
        'warehouse' => 'GUDANG PENERIMA',
        'details' => 'RINCIAN PENERIMAAN',
        'from' => 'Dari',
        'doc_no' => 'No. Penerimaan',
        'date' => 'Tanggal Terima',
        'source' => 'Sumber',
        'delivery_note_no' => 'No. Surat Jalan',
        'shipment_ref' => 'Referensi Kiriman',
        'container_no' => 'No. Kontainer',
        'vessel_name' => 'Nama Kapal',
        'bl_no' => 'No. B/L',
        'no' => 'No.',
        'description' => 'Deskripsi',
        'contract' => 'No. Kontrak',
        'pieces' => 'Lembar',
        'packing' => 'Packing List (kg)',
        'received' => 'Diterima (kg)',
        'variance' => 'Selisih',
        'quality' => 'Kualitas',
        'total' => 'TOTAL',
        'good' => 'Baik',
        'reject' => 'Reject',
        'tolerance' => 'melebihi toleransi selisih %s%%',
        'notes' => 'Catatan',
        'warehouse_officer' => 'Petugas Gudang',
        'acknowledged' => 'Mengetahui',
        'issued' => 'Diterbitkan secara elektronik oleh %s. Dokumen sah dengan tanda tangan pihak berwenang.',
        'page' => 'Halaman',
        'of' => 'dari',
        'tel' => 'Telp',
    ];

    /**
     * Data siap tampil untuk PDF dan Excel.
     *
     * @return array<string, mixed>
     *
     * @throws StockException
     */
    public function document(Receipt $receipt): array
    {
        if (! $receipt->isPosted()) {
            throw new StockException('Hanya penerimaan yang sudah final yang bisa diekspor.');
        }

        $receipt->loadMissing(['warehouse', 'supplier', 'shipment', 'lines.material', 'lines.poLine.purchaseOrder', 'lines.shipmentLine']);

        $language = self::LANGUAGE;
        $tolerance = Setting::number('receipt_variance_pct', 1);

        $lines = $receipt->lines->sortBy('id')->values()->map(function (ReceiptLine $line, int $index) use ($language, $tolerance): array {
            $received = (float) $line->received_kg;
            $packing = $line->shipmentLine === null ? null : (float) $line->shipmentLine->packing_list_kg;
            $variance = $packing === null || $packing <= 0 ? null : ($received - $packing) / $packing * 100;

            return [
                'no' => $index + 1,
                'description' => $this->description((string) $line->material->display_name, $language),
                'form' => $this->formLabel($line->material->form->value, $language),
                'contract' => $line->poLine?->purchaseOrder?->contract_no,
                'pieces' => $line->pieces,
                'packing' => $packing,
                'received' => $received,
                'variance' => $variance === null ? null : round($variance, 2),
                'exceeds' => $variance !== null && abs($variance) > $tolerance,
                'quality' => $line->quality,
                'quality_label' => StockStatus::from($line->quality)->label(),
                'quality_note' => $line->quality_note,
            ];
        })->all();

        $pieces = array_filter(array_column($lines, 'pieces'), fn ($value) => $value !== null);
        $packingValues = array_filter(array_column($lines, 'packing'), fn ($value) => $value !== null);
        $rejected = collect($lines)->where('quality', StockStatus::Reject->value)->sum('received');

        return [
            'language' => $language,
            'labels' => self::LABELS,
            'tolerance' => $tolerance,
            'company' => [
                'name' => CompanyProfile::name(),
                'address' => CompanyProfile::address(),
                'phone' => CompanyProfile::phone(),
                'email' => CompanyProfile::email(),
                'colors' => CompanyProfile::colors(),
                'logo' => CompanyProfile::logoDataUri(),
                'logo_ratio' => CompanyProfile::logoRatio(),
            ],
            'warehouse' => [
                'name' => $receipt->warehouse->code.' · '.$receipt->warehouse->name,
                'location' => $receipt->warehouse->location,
            ],
            'supplier' => $receipt->supplier?->name,
            'header' => [
                'doc_no' => $receipt->doc_no,
                'date' => $this->date($receipt->doc_date, $language),
                'source' => $receipt->source->label(),
                'delivery_note_no' => $receipt->delivery_note_no,
                'shipment_ref' => $receipt->shipment?->shipment_ref,
                'container_no' => $receipt->shipment?->container_no,
                'vessel_name' => $receipt->shipment?->vessel_name,
                'bl_no' => $receipt->shipment?->bl_no,
            ],
            'lines' => $lines,
            'has_packing' => $packingValues !== [],
            'total_pieces' => $pieces === [] ? null : array_sum($pieces),
            'total_packing' => $packingValues === [] ? null : round(array_sum($packingValues), 3),
            'total_received' => round(array_sum(array_column($lines, 'received')), 3),
            'total_reject' => round((float) $rejected, 3),
            'notes' => $receipt->notes,
            'filename' => $this->filename($receipt),
        ];
    }

    /**
     * Pasangan label dan nilai rincian penerimaan yang terisi, untuk PDF dan Excel.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{0: string, 1: string}>
     */
    public function details(array $data): array
    {
        $labels = $data['labels'];
        $header = $data['header'];

        return array_values(array_filter(array_map(
            fn (string $key): ?array => filled($header[$key]) ? [$labels[$key], (string) $header[$key]] : null,
            ['doc_no', 'date', 'source', 'delivery_note_no', 'shipment_ref', 'container_no', 'vessel_name', 'bl_no'],
        )));
    }

    public function pdf(Receipt $receipt): string
    {
        $data = $this->document($receipt);

        return Pdf::loadView('exports.receipt', ['receipt' => $data, 'details' => $this->details($data), 'format' => $this])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'Helvetica')
            ->setOption('dpi', 110)
            ->output();
    }

    public function xlsx(Receipt $receipt): string
    {
        $data = $this->document($receipt);
        $labels = $data['labels'];

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($data['company']['name'])->setTitle($labels['title'].' '.$data['header']['doc_no']);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Str::limit(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $data['header']['doc_no']), 28, ''));
        $sheet->setShowGridlines(false);

        foreach (['A' => 6, 'B' => 38, 'C' => 16, 'D' => 9, 'E' => 15, 'F' => 15, 'G' => 10, 'H' => 10] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        // Kop: teks biasa, tanpa logo atau warna.
        $sheet->setCellValue('A1', $data['company']['name']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $data['company']['address']);
        $sheet->setCellValue('A3', $labels['tel'].' '.$data['company']['phone'].'  |  '.$data['company']['email']);
        $sheet->getStyle('A2:A3')->getFont()->setColor(new Color('59636A'));

        $sheet->setCellValue('A5', $labels['title']);
        $sheet->getStyle('A5')->getFont()->setBold(true)->setSize(14);

        // Gudang (kiri) dan rincian penerimaan (kanan).
        $sheet->setCellValue('A7', $labels['warehouse']);
        $sheet->setCellValue('E7', $labels['details']);
        $sheet->getStyle('A7:H7')->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9AA3A9']]],
        ]);

        $warehouseLines = array_values(array_filter([
            $data['warehouse']['name'],
            $data['warehouse']['location'],
            $data['supplier'] ? $labels['from'].': '.$data['supplier'] : null,
        ]));

        $details = $this->details($data);
        $row = 8;
        $blockEnd = $row + max(count($warehouseLines), count($details)) - 1;

        foreach ($warehouseLines as $index => $text) {
            $sheet->setCellValueExplicit('A'.($row + $index), (string) $text, DataType::TYPE_STRING);
        }

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);

        foreach ($details as $index => [$label, $value]) {
            $sheet->setCellValue('E'.($row + $index), $label);
            $sheet->setCellValueExplicit('G'.($row + $index), $value, DataType::TYPE_STRING);
        }

        // Tabel baris.
        $headerRow = $blockEnd + 2;

        foreach ([
            'A' => $labels['no'],
            'B' => $labels['description'],
            'C' => $labels['contract'],
            'D' => $labels['pieces'],
            'E' => $labels['packing'],
            'F' => $labels['received'],
            'G' => $labels['variance'].' (%)',
            'H' => $labels['quality'],
        ] as $column => $text) {
            $sheet->setCellValue($column.$headerRow, $text);
        }

        $sheet->getRowDimension($headerRow)->setRowHeight(28);
        $sheet->getStyle("A{$headerRow}:H{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $first = $headerRow + 1;

        foreach ($data['lines'] as $index => $line) {
            $current = $first + $index;
            $sheet->getRowDimension($current)->setRowHeight(28);
            $sheet->setCellValue("A{$current}", $line['no']);
            $description = $line['description']."\n".$line['form'];
            $sheet->setCellValueExplicit("B{$current}", filled($line['quality_note']) ? $description."\n".$line['quality_note'] : $description, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$current}", (string) $line['contract'], DataType::TYPE_STRING);

            if ($line['pieces'] !== null) {
                $sheet->setCellValue("D{$current}", $line['pieces']);
            }

            if ($line['packing'] !== null) {
                $sheet->setCellValue("E{$current}", $line['packing']);
                $sheet->setCellValue("G{$current}", "=IF(E{$current}=0,\"\",ROUND((F{$current}-E{$current})/E{$current}*100,2))");
            }

            $sheet->setCellValue("F{$current}", $line['received']);
            $sheet->setCellValueExplicit("H{$current}", $line['quality_label'], DataType::TYPE_STRING);

            if (filled($line['quality_note'])) {
                $sheet->getRowDimension($current)->setRowHeight(40);
            }
        }

        $last = $first + count($data['lines']) - 1;
        $sheet->getStyle("A{$first}:H{$last}")->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'B8BFC4']]],
        ]);
        $sheet->getStyle("A{$first}:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("H{$first}:H{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$first}:B{$last}")->getAlignment()->setWrapText(true);
        $sheet->getStyle("D{$first}:D{$last}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("E{$first}:F{$last}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("G{$first}:G{$last}")->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle("D{$first}:G{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Total, lalu rincian baik dan reject bila ada barang reject.
        $totalRow = $last + 1;
        $sheet->setCellValue("A{$totalRow}", $labels['total']);

        if ($data['total_pieces'] !== null) {
            $sheet->setCellValue("D{$totalRow}", "=SUM(D{$first}:D{$last})");
        }

        if ($data['has_packing']) {
            $sheet->setCellValue("E{$totalRow}", "=SUM(E{$first}:E{$last})");
        }

        $sheet->setCellValue("F{$totalRow}", "=SUM(F{$first}:F{$last})");
        $sheet->getStyle("A{$totalRow}:H{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);
        $sheet->getStyle("D{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("E{$totalRow}:F{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("D{$totalRow}:F{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $next = $totalRow + 1;

        if ($data['total_reject'] > 0) {
            foreach ([['good', $labels['good']], ['reject', $labels['reject']]] as [$quality, $label]) {
                $sheet->setCellValue("A{$next}", $label);
                $sheet->setCellValue("F{$next}", "=SUMIF(H{$first}:H{$last},\"{$label}\",F{$first}:F{$last})");
                $sheet->getStyle("F{$next}")->getNumberFormat()->setFormatCode('#,##0.000');
                $sheet->getStyle("F{$next}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $next++;
            }
        }

        $next++;

        if (filled($data['notes'])) {
            $sheet->setCellValue("A{$next}", $labels['notes']);
            $sheet->getStyle("A{$next}")->getFont()->setBold(true);
            $next++;
            $sheet->mergeCells("A{$next}:H{$next}");
            $sheet->setCellValueExplicit("A{$next}", (string) $data['notes'], DataType::TYPE_STRING);
            $sheet->getStyle("A{$next}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($next)->setRowHeight(max(16, 14 * (substr_count((string) $data['notes'], "\n") + 1 + intdiv(mb_strlen((string) $data['notes']), 110))));
            $next += 2;
        }

        // Tanda tangan: petugas gudang (kiri) dan mengetahui (kanan).
        $sheet->setCellValue("A{$next}", $labels['warehouse_officer']);
        $sheet->setCellValue("F{$next}", $labels['acknowledged']);
        $sheet->getStyle("A{$next}:H{$next}")->getFont()->setBold(true);
        $signatureLine = $next + 4;

        foreach (['A' => 'B', 'F' => 'H'] as $from => $to) {
            $sheet->getStyle("{$from}{$signatureLine}:{$to}{$signatureLine}")->applyFromArray([
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '59636A']]],
            ]);
        }

        $footer = $signatureLine + 2;
        $sheet->setCellValue("A{$footer}", sprintf($labels['issued'], $data['company']['name']));
        $sheet->getStyle("A{$footer}")->getFont()->setSize(8)->setItalic(true)->setColor(new Color('59636A'));

        // Cetak: A4 tegak, selebar satu halaman, nomor halaman di bawah.
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:H{$footer}");
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.5)->setRight(0.5);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getHeaderFooter()->setOddFooter('&C&8'.$labels['page'].' &P '.$labels['of'].' &N');

        $path = (string) tempnam(sys_get_temp_dir(), 'receipt');
        (new Xlsx($spreadsheet))->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    public function filename(Receipt $receipt): string
    {
        $warehouse = $receipt->relationLoaded('warehouse') ? $receipt->warehouse : $receipt->warehouse()->first();

        return Str::of('PENERIMAAN-'.$receipt->doc_no.'-'.($warehouse?->code ?? 'GUDANG'))->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString();
    }
}
