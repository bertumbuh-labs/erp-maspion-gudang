<?php

namespace App\Services\Orders;

use App\Models\PurchaseOrder;
use App\Support\CompanyProfile;
use App\Support\StockException;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * PDF dan Excel order (PO) untuk dikirim ke supplier, lengkap dengan kop perusahaan. Hanya order yang
 * sudah final. Bahasa dokumen mengikuti negara supplier: Indonesia untuk supplier lokal, Inggris untuk
 * supplier luar negeri. Berat memakai MT (ton metrik) karena harga kontrak per ton.
 */
class PurchaseOrderExport
{
    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'en' => [
            'title' => 'PURCHASE ORDER',
            'supplier' => 'SUPPLIER',
            'details' => 'ORDER DETAILS',
            'attn' => 'Attn.',
            'po_no' => 'PO No.',
            'contract_no' => 'Contract No.',
            'date' => 'Date',
            'etd' => 'ETD',
            'currency' => 'Currency',
            'payment' => 'Payment Terms',
            'lc_no' => 'L/C No.',
            'no' => 'No.',
            'description' => 'Description',
            'quantity' => 'Quantity (MT)',
            'unit_price' => 'Unit Price (%s/MT)',
            'amount' => 'Amount (%s)',
            'total' => 'TOTAL',
            'notes' => 'Notes',
            'signature' => 'Authorized Signature',
            'issued' => 'Issued electronically by %s. This document is valid with the authorized signature.',
            'page' => 'Page',
            'of' => 'of',
            'tel' => 'Tel',
        ],
        'id' => [
            'title' => 'ORDER PEMBELIAN',
            'supplier' => 'SUPPLIER',
            'details' => 'RINCIAN ORDER',
            'attn' => 'u.p.',
            'po_no' => 'No. PO',
            'contract_no' => 'No. Kontrak',
            'date' => 'Tanggal',
            'etd' => 'ETD',
            'currency' => 'Mata uang',
            'payment' => 'Termin Pembayaran',
            'lc_no' => 'No. L/C',
            'no' => 'No.',
            'description' => 'Deskripsi',
            'quantity' => 'Jumlah (MT)',
            'unit_price' => 'Harga (%s/MT)',
            'amount' => 'Nilai (%s)',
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
    public function document(PurchaseOrder $order): array
    {
        if (! $order->isPosted()) {
            throw new StockException('Hanya order yang sudah final yang bisa diekspor.');
        }

        $order->loadMissing(['supplier', 'lines.material']);

        $supplier = $order->supplier;
        $language = $supplier->country === 'ID' ? 'id' : 'en';
        $currency = $order->currency === 'CNY' ? 'RMB' : $order->currency;

        $lines = $order->lines->values()->map(function ($line, int $index) use ($language): array {
            $quantity = round((float) $line->ordered_kg / 1000, 3);
            $price = $line->unit_price_per_ton === null ? null : (float) $line->unit_price_per_ton;

            return [
                'no' => $index + 1,
                'description' => $this->description((string) $line->material->display_name, $language),
                'form' => $this->formLabel($line->material->form->value, $language),
                'quantity' => $quantity,
                'price' => $price,
                'amount' => $price === null ? null : round($quantity * $price, 2),
            ];
        })->all();

        $priced = array_filter(array_column($lines, 'amount'), fn ($amount) => $amount !== null);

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
                'po_no' => $order->doc_no,
                'contract_no' => $order->contract_no,
                'date' => $this->date($order->doc_date, $language),
                'etd' => $order->etd_date === null ? null : $this->date($order->etd_date, $language),
                'currency' => $currency,
                'payment_terms' => $order->payment_terms,
                'lc_no' => $order->lc_no,
            ],
            'currency' => $currency,
            'lines' => $lines,
            'total_quantity' => round(array_sum(array_column($lines, 'quantity')), 3),
            'total_amount' => $priced === [] ? null : round(array_sum($priced), 2),
            'notes' => $order->notes,
            'filename' => $this->filename($order),
        ];
    }

    public function pdf(PurchaseOrder $order): string
    {
        return Pdf::loadView('exports.purchase-order', ['po' => $this->document($order), 'format' => $this])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'Helvetica')
            ->setOption('dpi', 110)
            ->output();
    }

    public function xlsx(PurchaseOrder $order): string
    {
        $data = $this->document($order);
        $labels = $data['labels'];
        $color = $data['company']['colors'];

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($data['company']['name'])->setTitle($labels['title'].' '.$data['header']['po_no']);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Str::limit(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $data['header']['po_no']), 28, ''));
        $sheet->setShowGridlines(false);

        foreach (['A' => 6, 'B' => 52, 'C' => 17, 'D' => 20, 'E' => 20] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        // Pita merah di atas.
        $sheet->getRowDimension(1)->setRowHeight(8);
        $sheet->getStyle('A1:E1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color['red']);

        // Kop: logo, nama, alamat.
        foreach ([2 => 24, 3 => 15, 4 => 15, 5 => 15] as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $logo = CompanyProfile::logoPng();
        $logoImage = $logo === null ? false : imagecreatefromstring($logo);

        if ($logoImage !== false) {
            $drawing = new MemoryDrawing;
            $drawing->setImageResource($logoImage);
            $drawing->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
            $drawing->setMimeType(MemoryDrawing::MIMETYPE_DEFAULT);
            $drawing->setHeight(66);
            $drawing->setCoordinates('A2');
            $drawing->setOffsetX(6);
            $drawing->setOffsetY(4);
            $drawing->setWorksheet($sheet);
        }

        $sheet->mergeCells('B2:E2');
        $sheet->setCellValue('B2', $data['company']['name']);
        $sheet->getStyle('B2')->applyFromArray(['font' => ['bold' => true, 'size' => 20, 'color' => ['rgb' => $color['red']]], 'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 4]]);

        $sheet->mergeCells('B3:E3');
        $sheet->setCellValue('B3', $data['company']['address']);
        $sheet->mergeCells('B4:E4');
        $sheet->setCellValue('B4', $labels['tel'].' '.$data['company']['phone']);
        $sheet->mergeCells('B5:E5');
        $sheet->setCellValue('B5', $data['company']['email']);
        $sheet->getStyle('B3:B5')->applyFromArray(['font' => ['size' => 9, 'color' => ['rgb' => '59636A']], 'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 4]]);

        // Judul dokumen.
        $sheet->getRowDimension(6)->setRowHeight(8);
        $sheet->mergeCells('A7:E7');
        $sheet->setCellValue('A7', $labels['title']);
        $sheet->getRowDimension(7)->setRowHeight(28);
        $sheet->getStyle('A7:E7')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color['red']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(8)->setRowHeight(8);

        // Supplier (kiri) dan rincian order (kanan).
        $sheet->mergeCells('A9:B9');
        $sheet->setCellValue('A9', $labels['supplier']);
        $sheet->mergeCells('C9:E9');
        $sheet->setCellValue('C9', $labels['details']);
        $sheet->getStyle('A9:E9')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $color['deep']]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color['tint']]],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $color['red']]]],
        ]);

        $supplierLines = array_values(array_filter([
            $data['supplier']['name'],
            $data['supplier']['country'],
            $data['supplier']['contact'] ? $labels['attn'].' '.$data['supplier']['contact'] : null,
            $data['supplier']['email'],
            $data['supplier']['phone'],
        ]));

        $details = array_values(array_filter([
            [$labels['po_no'], $data['header']['po_no']],
            [$labels['contract_no'], $data['header']['contract_no']],
            [$labels['date'], $data['header']['date']],
            $data['header']['etd'] ? [$labels['etd'], $data['header']['etd']] : null,
            [$labels['currency'], $data['header']['currency']],
            $data['header']['payment_terms'] ? [$labels['payment'], $data['header']['payment_terms']] : null,
            $data['header']['lc_no'] ? [$labels['lc_no'], $data['header']['lc_no']] : null,
        ]));

        $row = 10;
        $blockEnd = $row + max(count($supplierLines), count($details)) - 1;

        foreach (range($row, $blockEnd) as $current) {
            $sheet->mergeCells("A{$current}:B{$current}");
            $sheet->mergeCells("D{$current}:E{$current}");
            $sheet->getRowDimension($current)->setRowHeight(16);
        }

        foreach ($supplierLines as $index => $text) {
            $sheet->setCellValueExplicit('A'.($row + $index), (string) $text, DataType::TYPE_STRING);
        }

        $sheet->getStyle("A{$row}:A{$blockEnd}")->getAlignment()->setIndent(1);
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(11);

        foreach ($details as $index => [$label, $value]) {
            $sheet->setCellValue('C'.($row + $index), $label);
            $sheet->setCellValueExplicit('D'.($row + $index), (string) $value, DataType::TYPE_STRING);
        }

        $sheet->getStyle("C{$row}:C{$blockEnd}")->applyFromArray(['font' => ['color' => ['rgb' => '59636A']], 'alignment' => ['indent' => 1]]);
        $sheet->getStyle("D{$row}:D{$blockEnd}")->getFont()->setBold(true);
        $sheet->getStyle("D{$row}:E{$blockEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("A{$blockEnd}:E{$blockEnd}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('C8CFD3');

        // Tabel baris.
        $headerRow = $blockEnd + 2;
        $sheet->getRowDimension($headerRow - 1)->setRowHeight(8);
        $sheet->getRowDimension($headerRow)->setRowHeight(30);

        foreach ([
            'A' => $labels['no'],
            'B' => $labels['description'],
            'C' => $labels['quantity'],
            'D' => sprintf($labels['unit_price'], $data['currency']),
            'E' => sprintf($labels['amount'], $data['currency']),
        ] as $column => $text) {
            $sheet->setCellValue($column.$headerRow, $text);
        }

        $sheet->getStyle("A{$headerRow}:E{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color['deep']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        $first = $headerRow + 1;

        foreach ($data['lines'] as $index => $line) {
            $current = $first + $index;
            $sheet->getRowDimension($current)->setRowHeight(32);
            $sheet->setCellValue("A{$current}", $line['no']);
            $sheet->setCellValueExplicit("B{$current}", $line['description']."\n".$line['form'], DataType::TYPE_STRING);
            $sheet->setCellValue("C{$current}", $line['quantity']);

            if ($line['price'] !== null) {
                $sheet->setCellValue("D{$current}", $line['price']);
                $sheet->setCellValue("E{$current}", "=ROUND(C{$current}*D{$current},2)");
            } else {
                $sheet->setCellValue("D{$current}", '-');
                $sheet->setCellValue("E{$current}", '-');
            }

            if ($index % 2 === 1) {
                $sheet->getStyle("A{$current}:E{$current}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color['tint']);
            }
        }

        $last = $first + count($data['lines']) - 1;
        $table = "A{$first}:E{$last}";
        $sheet->getStyle($table)->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'C8CFD3']], 'allBorders' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'C8CFD3']]],
        ]);
        $sheet->getStyle("A{$first}:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$first}:B{$last}")->getAlignment()->setWrapText(true)->setIndent(1);
        $sheet->getStyle("C{$first}:C{$last}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("D{$first}:E{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("C{$first}:E{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Total.
        $totalRow = $last + 1;
        $sheet->getRowDimension($totalRow)->setRowHeight(24);
        $sheet->mergeCells("A{$totalRow}:B{$totalRow}");
        $sheet->setCellValue("A{$totalRow}", $labels['total']);
        $sheet->setCellValue("C{$totalRow}", "=SUM(C{$first}:C{$last})");
        $sheet->setCellValue("E{$totalRow}", $data['total_amount'] === null ? '-' : "=SUM(E{$first}:E{$last})");
        $sheet->getStyle("A{$totalRow}:E{$totalRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => $color['deep']]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color['tint']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $color['red']]]],
        ]);
        $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
        $sheet->getStyle("C{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("E{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("C{$totalRow}:E{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $next = $totalRow + 2;

        if (filled($data['notes'])) {
            $sheet->mergeCells("A{$next}:E{$next}");
            $sheet->setCellValue("A{$next}", $labels['notes']);
            $sheet->getStyle("A{$next}")->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $color['deep']]]]);
            $next++;
            $sheet->mergeCells("A{$next}:E{$next}");
            $sheet->setCellValueExplicit("A{$next}", (string) $data['notes'], DataType::TYPE_STRING);
            $sheet->getStyle("A{$next}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($next)->setRowHeight(max(16, 14 * (substr_count((string) $data['notes'], "\n") + 1 + intdiv(mb_strlen((string) $data['notes']), 110))));
            $next += 2;
        }

        // Tanda tangan.
        $sheet->mergeCells("D{$next}:E{$next}");
        $sheet->setCellValue("D{$next}", $data['company']['name']);
        $sheet->getStyle("D{$next}")->applyFromArray(['font' => ['bold' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $signatureLine = $next + 4;

        foreach (range($next + 1, $signatureLine - 1) as $blank) {
            $sheet->getRowDimension($blank)->setRowHeight(16);
        }

        $sheet->mergeCells("D{$signatureLine}:E{$signatureLine}");
        $sheet->setCellValue("D{$signatureLine}", $labels['signature']);
        $sheet->getStyle("D{$signatureLine}:E{$signatureLine}")->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '59636A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '59636A']]],
        ]);

        // Kaki dokumen.
        $footer = $signatureLine + 2;
        $sheet->mergeCells("A{$footer}:E{$footer}");
        $sheet->setCellValue("A{$footer}", sprintf($labels['issued'], $data['company']['name']));
        $sheet->getStyle("A{$footer}:E{$footer}")->applyFromArray([
            'font' => ['size' => 8, 'italic' => true, 'color' => ['rgb' => '59636A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $color['red']]]],
        ]);

        // Cetak: A4 tegak, selebar satu halaman, nomor halaman di bawah.
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:E{$footer}");
        $sheet->getPageSetup()->setHorizontalCentered(true);
        $sheet->getPageMargins()->setTop(0.4)->setBottom(0.6)->setLeft(0.5)->setRight(0.5);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getHeaderFooter()->setOddFooter('&C&8'.$labels['page'].' &P '.$labels['of'].' &N');
        $sheet->getSheetView()->setZoomScale(100);

        $path = (string) tempnam(sys_get_temp_dir(), 'po');
        (new Xlsx($spreadsheet))->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    public function filename(PurchaseOrder $order): string
    {
        $supplier = $order->relationLoaded('supplier') ? $order->supplier : $order->supplier()->first();

        return Str::of('PO-'.$order->doc_no.'-'.($supplier?->code ?? 'SUPPLIER'))->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString();
    }

    public function number(float $value, string $language, int $decimals): string
    {
        return $language === 'id'
            ? number_format($value, $decimals, ',', '.')
            : number_format($value, $decimals, '.', ',');
    }

    private function description(string $displayName, string $language): string
    {
        return $language === 'en' ? preg_replace('/(\d),(\d)/', '$1.$2', $displayName) : $displayName;
    }

    private function formLabel(string $form, string $language): string
    {
        $labels = [
            'circle' => ['Aluminium Circle', 'Circle Aluminium'],
            'coil' => ['Aluminium Coil', 'Coil Aluminium'],
            'sheet' => ['Aluminium Sheet', 'Sheet Aluminium'],
            'rectangle' => ['Aluminium Sheet', 'Sheet Aluminium'],
            'oval' => ['Aluminium Oval', 'Oval Aluminium'],
            'other' => ['Aluminium', 'Aluminium'],
        ];

        return $labels[$form][$language === 'en' ? 0 : 1] ?? 'Aluminium';
    }

    private function countryName(string $code, string $language): string
    {
        $names = [
            'CN' => ['China', 'Tiongkok'],
            'ID' => ['Indonesia', 'Indonesia'],
            'IN' => ['India', 'India'],
            'JP' => ['Japan', 'Jepang'],
            'KR' => ['Korea', 'Korea'],
            'TH' => ['Thailand', 'Thailand'],
            'VN' => ['Vietnam', 'Vietnam'],
            'MY' => ['Malaysia', 'Malaysia'],
            'SG' => ['Singapore', 'Singapura'],
        ];

        return $names[$code][$language === 'en' ? 0 : 1] ?? $code;
    }

    private function date(CarbonInterface $date, string $language): string
    {
        return $language === 'id'
            ? $date->copy()->locale('id')->translatedFormat('d F Y')
            : $date->copy()->locale('en')->translatedFormat('d F Y');
    }
}
