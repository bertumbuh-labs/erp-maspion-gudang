<?php

namespace App\Services\Orders;

use App\Models\Shipment;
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
 * PDF dan Excel kiriman (packing list per kontainer), dengan kop perusahaan. Hanya kiriman yang sudah final.
 * Bahasa dokumen mengikuti negara supplier, dan berat memakai MT, sama seperti ekspor order.
 */
class ShipmentExport
{
    use FormatsExportDocuments;

    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'en' => [
            'title' => 'SHIPMENT / PACKING LIST',
            'supplier' => 'SUPPLIER',
            'details' => 'SHIPMENT DETAILS',
            'attn' => 'Attn.',
            'doc_no' => 'Document No.',
            'shipment_ref' => 'Shipment Ref.',
            'container_no' => 'Container No.',
            'vessel_name' => 'Vessel',
            'bl_no' => 'B/L No.',
            'customs_aju_no' => 'Customs Aju No.',
            'etd' => 'ETD',
            'eta' => 'ETA',
            'arrival' => 'Arrival Date',
            'no' => 'No.',
            'contract' => 'Contract No.',
            'description' => 'Description',
            'warehouse' => 'Warehouse',
            'pieces' => 'Pieces',
            'quantity' => 'Packing List (MT)',
            'total' => 'TOTAL',
            'notes' => 'Notes',
            'signature' => 'Authorized Signature',
            'issued' => 'Issued electronically by %s. This document is valid with the authorized signature.',
            'page' => 'Page',
            'of' => 'of',
            'tel' => 'Tel',
        ],
        'id' => [
            'title' => 'KIRIMAN / PACKING LIST',
            'supplier' => 'SUPPLIER',
            'details' => 'RINCIAN KIRIMAN',
            'attn' => 'u.p.',
            'doc_no' => 'No. Dokumen',
            'shipment_ref' => 'Referensi Kiriman',
            'container_no' => 'No. Kontainer',
            'vessel_name' => 'Nama Kapal',
            'bl_no' => 'No. B/L',
            'customs_aju_no' => 'No. Aju Bea Cukai',
            'etd' => 'ETD',
            'eta' => 'ETA',
            'arrival' => 'Tanggal Tiba',
            'no' => 'No.',
            'contract' => 'No. Kontrak',
            'description' => 'Deskripsi',
            'warehouse' => 'Gudang',
            'pieces' => 'Lembar',
            'quantity' => 'Packing List (MT)',
            'total' => 'TOTAL',
            'notes' => 'Catatan',
            'signature' => 'Tanda Tangan Berwenang',
            'issued' => 'Diterbitkan secara elektronik oleh %s. Dokumen sah dengan tanda tangan pihak berwenang.',
            'page' => 'Halaman',
            'of' => 'dari',
            'tel' => 'Telp',
        ],
    ];

    /**
     * Data siap tampil untuk PDF dan Excel.
     *
     * @return array<string, mixed>
     *
     * @throws StockException
     */
    public function document(Shipment $shipment): array
    {
        if (! $shipment->isPosted()) {
            throw new StockException('Hanya kiriman yang sudah final yang bisa diekspor.');
        }

        $shipment->loadMissing(['supplier', 'lines.material', 'lines.warehouse', 'lines.poLine.purchaseOrder']);

        $supplier = $shipment->supplier;
        $language = $supplier->country === 'ID' ? 'id' : 'en';

        $lines = $shipment->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
            'no' => $index + 1,
            'contract' => $line->poLine?->purchaseOrder?->contract_no,
            'description' => $this->description((string) $line->material->display_name, $language),
            'form' => $this->formLabel($line->material->form->value, $language),
            'warehouse' => $line->warehouse->code,
            'pieces' => $line->pieces,
            'quantity' => round((float) $line->packing_list_kg / 1000, 3),
        ])->all();

        $pieces = array_filter(array_column($lines, 'pieces'), fn ($value) => $value !== null);

        return [
            'language' => $language,
            'labels' => self::LABELS[$language],
            'company' => [
                'name' => CompanyProfile::name(),
                'address' => CompanyProfile::address(),
                'phone' => CompanyProfile::phone(),
                'email' => CompanyProfile::email(),
                'colors' => CompanyProfile::colors(),
                'logo' => CompanyProfile::logoDataUri(),
                'logo_ratio' => CompanyProfile::logoRatio(),
            ],
            'supplier' => [
                'name' => $supplier->name,
                'country' => $this->countryName($supplier->country, $language),
                'contact' => $supplier->contact_name,
                'email' => $supplier->contact_email,
                'phone' => $supplier->contact_phone,
            ],
            'header' => [
                'doc_no' => $shipment->doc_no,
                'shipment_ref' => $shipment->shipment_ref,
                'container_no' => $shipment->container_no,
                'vessel_name' => $shipment->vessel_name,
                'bl_no' => $shipment->bl_no,
                'customs_aju_no' => $shipment->customs_aju_no,
                'etd' => $shipment->etd_date === null ? null : $this->date($shipment->etd_date, $language),
                'eta' => $shipment->eta_date === null ? null : $this->date($shipment->eta_date, $language),
                'arrival' => $shipment->arrival_date === null ? null : $this->date($shipment->arrival_date, $language),
            ],
            'lines' => $lines,
            'total_pieces' => $pieces === [] ? null : array_sum($pieces),
            'total_quantity' => round(array_sum(array_column($lines, 'quantity')), 3),
            'notes' => $shipment->notes,
            'filename' => $this->filename($shipment),
        ];
    }

    /**
     * Pasangan label dan nilai rincian kiriman yang terisi, untuk PDF dan Excel.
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
            ['doc_no', 'shipment_ref', 'container_no', 'vessel_name', 'bl_no', 'customs_aju_no', 'etd', 'eta', 'arrival'],
        )));
    }

    public function pdf(Shipment $shipment): string
    {
        $data = $this->document($shipment);

        return Pdf::loadView('exports.shipment', ['shipment' => $data, 'details' => $this->details($data), 'format' => $this])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'Helvetica')
            ->setOption('dpi', 110)
            ->output();
    }

    public function xlsx(Shipment $shipment): string
    {
        $data = $this->document($shipment);
        $labels = $data['labels'];

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($data['company']['name'])->setTitle($labels['title'].' '.$data['header']['doc_no']);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Str::limit(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $data['header']['shipment_ref']), 28, ''));
        $sheet->setShowGridlines(false);

        foreach (['A' => 6, 'B' => 46, 'C' => 18, 'D' => 12, 'E' => 10, 'F' => 18] as $column => $width) {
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

        // Supplier (kiri) dan rincian kiriman (kanan).
        $sheet->setCellValue('A7', $labels['supplier']);
        $sheet->setCellValue('C7', $labels['details']);
        $sheet->getStyle('A7:F7')->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9AA3A9']]],
        ]);

        $supplierLines = array_values(array_filter([
            $data['supplier']['name'],
            $data['supplier']['country'],
            $data['supplier']['contact'] ? $labels['attn'].' '.$data['supplier']['contact'] : null,
            $data['supplier']['email'],
            $data['supplier']['phone'],
        ]));

        $details = $this->details($data);
        $row = 8;
        $blockEnd = $row + max(count($supplierLines), count($details)) - 1;

        foreach ($supplierLines as $index => $text) {
            $sheet->setCellValueExplicit('A'.($row + $index), (string) $text, DataType::TYPE_STRING);
        }

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);

        foreach ($details as $index => [$label, $value]) {
            $sheet->setCellValue('C'.($row + $index), $label);
            $sheet->setCellValueExplicit('E'.($row + $index), $value, DataType::TYPE_STRING);
        }

        $sheet->getStyle("E{$row}:E{$blockEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Tabel baris.
        $headerRow = $blockEnd + 2;

        foreach ([
            'A' => $labels['no'],
            'B' => $labels['description'],
            'C' => $labels['contract'],
            'D' => $labels['warehouse'],
            'E' => $labels['pieces'],
            'F' => $labels['quantity'],
        ] as $column => $text) {
            $sheet->setCellValue($column.$headerRow, $text);
        }

        $sheet->getRowDimension($headerRow)->setRowHeight(28);
        $sheet->getStyle("A{$headerRow}:F{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $first = $headerRow + 1;

        foreach ($data['lines'] as $index => $line) {
            $current = $first + $index;
            $sheet->getRowDimension($current)->setRowHeight(28);
            $sheet->setCellValue("A{$current}", $line['no']);
            $sheet->setCellValueExplicit("B{$current}", $line['description']."\n".$line['form'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$current}", (string) $line['contract'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$current}", $line['warehouse'], DataType::TYPE_STRING);

            if ($line['pieces'] !== null) {
                $sheet->setCellValue("E{$current}", $line['pieces']);
            }

            $sheet->setCellValue("F{$current}", $line['quantity']);
        }

        $last = $first + count($data['lines']) - 1;
        $sheet->getStyle("A{$first}:F{$last}")->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'B8BFC4']]],
        ]);
        $sheet->getStyle("A{$first}:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D{$first}:D{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$first}:B{$last}")->getAlignment()->setWrapText(true);
        $sheet->getStyle("E{$first}:E{$last}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("F{$first}:F{$last}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("E{$first}:F{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Total.
        $totalRow = $last + 1;
        $sheet->setCellValue("A{$totalRow}", $labels['total']);

        if ($data['total_pieces'] !== null) {
            $sheet->setCellValue("E{$totalRow}", "=SUM(E{$first}:E{$last})");
        }

        $sheet->setCellValue("F{$totalRow}", "=SUM(F{$first}:F{$last})");
        $sheet->getStyle("A{$totalRow}:F{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);
        $sheet->getStyle("E{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("F{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("E{$totalRow}:F{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $next = $totalRow + 2;

        if (filled($data['notes'])) {
            $sheet->setCellValue("A{$next}", $labels['notes']);
            $sheet->getStyle("A{$next}")->getFont()->setBold(true);
            $next++;
            $sheet->mergeCells("A{$next}:F{$next}");
            $sheet->setCellValueExplicit("A{$next}", (string) $data['notes'], DataType::TYPE_STRING);
            $sheet->getStyle("A{$next}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($next)->setRowHeight(max(16, 14 * (substr_count((string) $data['notes'], "\n") + 1 + intdiv(mb_strlen((string) $data['notes']), 110))));
            $next += 2;
        }

        // Tanda tangan.
        $sheet->setCellValue("E{$next}", $data['company']['name']);
        $sheet->getStyle("E{$next}")->getFont()->setBold(true);
        $signatureLine = $next + 4;
        $sheet->setCellValue("E{$signatureLine}", $labels['signature']);
        $sheet->getStyle("E{$signatureLine}:F{$signatureLine}")->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '59636A']],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '59636A']]],
        ]);

        $footer = $signatureLine + 2;
        $sheet->setCellValue("A{$footer}", sprintf($labels['issued'], $data['company']['name']));
        $sheet->getStyle("A{$footer}")->getFont()->setSize(8)->setItalic(true)->setColor(new Color('59636A'));

        // Cetak: A4 tegak, selebar satu halaman, nomor halaman di bawah.
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:F{$footer}");
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.5)->setRight(0.5);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getHeaderFooter()->setOddFooter('&C&8'.$labels['page'].' &P '.$labels['of'].' &N');

        $path = (string) tempnam(sys_get_temp_dir(), 'shipment');
        (new Xlsx($spreadsheet))->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    public function filename(Shipment $shipment): string
    {
        $supplier = $shipment->relationLoaded('supplier') ? $shipment->supplier : $shipment->supplier()->first();

        return Str::of('KIRIMAN-'.$shipment->doc_no.'-'.($supplier?->code ?? 'SUPPLIER'))->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString();
    }
}
