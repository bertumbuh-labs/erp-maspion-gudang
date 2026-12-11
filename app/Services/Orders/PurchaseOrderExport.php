<?php

namespace App\Services\Orders;

use App\Models\PurchaseOrder;
use App\Support\CompanyProfile;
use App\Support\MaterialSpec;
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
 * PDF dan Excel order (PO) untuk dikirim ke supplier, lengkap dengan kop perusahaan. Hanya order yang
 * sudah final. Bahasa dokumen mengikuti negara supplier: Indonesia untuk supplier lokal, Inggris untuk
 * supplier luar negeri. Berat memakai MT (ton metrik) karena harga kontrak per ton.
 */
class PurchaseOrderExport
{
    use FormatsExportDocuments;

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
            'division' => 'PO DIVISION',
            'type' => 'TYPE',
            'size' => 'SIZE (MM)',
            'alloy' => 'ALLOY',
            'temper' => 'TEMP',
            'quantity' => 'ORDER QTY (MT)',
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
            'division' => 'PO DIVISI',
            'type' => 'TYPE',
            'size' => 'SIZE (MM)',
            'alloy' => 'ALLOY',
            'temper' => 'TEMP',
            'quantity' => 'ORDER QTY (MT)',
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

        $order->loadMissing(['supplier', 'lines.division', 'lines.material.alloy', 'lines.material.temper']);

        $supplier = $order->supplier;
        $language = $supplier->country === 'ID' ? 'id' : 'en';
        $currency = $order->currency === 'CNY' ? 'RMB' : $order->currency;

        $lines = $order->lines->values()->map(function ($line, int $index) use ($language): array {
            $quantity = round((float) $line->ordered_kg / 1000, 3);
            $price = $line->unit_price_per_ton === null ? null : (float) $line->unit_price_per_ton;

            $material = $line->material;

            return [
                'no' => $index + 1,
                'division' => mb_strtoupper((string) $line->division?->name),
                'type' => $material->cast_type?->value ?? '-',
                'size' => MaterialSpec::size(
                    $material->form,
                    (float) $material->thickness_mm,
                    $material->diameter_mm === null ? null : (float) $material->diameter_mm,
                    $material->width_mm === null ? null : (float) $material->width_mm,
                    $material->length_mm === null ? null : (float) $material->length_mm,
                    $language === 'id' ? ',' : '.',
                ),
                'alloy' => (string) $material->alloy?->code,
                'temper' => (string) $material->temper?->code,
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

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($data['company']['name'])->setTitle($labels['title'].' '.$data['header']['po_no']);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(Str::limit(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $data['header']['po_no']), 28, ''));
        $sheet->setShowGridlines(false);

        foreach (['A' => 6, 'B' => 18, 'C' => 8, 'D' => 15, 'E' => 9, 'F' => 8, 'G' => 16, 'H' => 17, 'I' => 17] as $column => $width) {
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

        // Supplier (kiri) dan rincian order (kanan).
        $sheet->setCellValue('A7', $labels['supplier']);
        $sheet->setCellValue('G7', $labels['details']);
        $sheet->getStyle('A7:I7')->applyFromArray([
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

        $details = array_values(array_filter([
            [$labels['po_no'], $data['header']['po_no']],
            [$labels['contract_no'], $data['header']['contract_no']],
            [$labels['date'], $data['header']['date']],
            $data['header']['etd'] ? [$labels['etd'], $data['header']['etd']] : null,
            [$labels['currency'], $data['header']['currency']],
            $data['header']['payment_terms'] ? [$labels['payment'], $data['header']['payment_terms']] : null,
            $data['header']['lc_no'] ? [$labels['lc_no'], $data['header']['lc_no']] : null,
        ]));

        $row = 8;
        $blockEnd = $row + max(count($supplierLines), count($details)) - 1;

        foreach ($supplierLines as $index => $text) {
            $sheet->setCellValueExplicit('A'.($row + $index), (string) $text, DataType::TYPE_STRING);
        }

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);

        foreach ($details as $index => [$label, $value]) {
            $sheet->setCellValue('G'.($row + $index), $label);
            $sheet->setCellValueExplicit('H'.($row + $index), (string) $value, DataType::TYPE_STRING);
        }

        $sheet->getStyle("H{$row}:H{$blockEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Tabel baris.
        $headerRow = $blockEnd + 2;

        foreach ([
            'A' => $labels['no'],
            'B' => $labels['division'],
            'C' => $labels['type'],
            'D' => $labels['size'],
            'E' => $labels['alloy'],
            'F' => $labels['temper'],
            'G' => $labels['quantity'],
            'H' => sprintf($labels['unit_price'], $data['currency']),
            'I' => sprintf($labels['amount'], $data['currency']),
        ] as $column => $text) {
            $sheet->setCellValue($column.$headerRow, $text);
        }

        $sheet->getRowDimension($headerRow)->setRowHeight(28);
        $sheet->getStyle("A{$headerRow}:I{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $first = $headerRow + 1;

        foreach ($data['lines'] as $index => $line) {
            $current = $first + $index;
            $sheet->getRowDimension($current)->setRowHeight(20);
            $sheet->setCellValue("A{$current}", $line['no']);
            $sheet->setCellValueExplicit("B{$current}", $line['division'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$current}", $line['type'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$current}", $line['size'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$current}", $line['alloy'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$current}", $line['temper'], DataType::TYPE_STRING);
            $sheet->setCellValue("G{$current}", $line['quantity']);

            if ($line['price'] !== null) {
                $sheet->setCellValue("H{$current}", $line['price']);
                $sheet->setCellValue("I{$current}", "=ROUND(G{$current}*H{$current},2)");
            } else {
                $sheet->setCellValue("H{$current}", '-');
                $sheet->setCellValue("I{$current}", '-');
            }
        }

        $last = $first + count($data['lines']) - 1;
        $sheet->getStyle("A{$first}:I{$last}")->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'B8BFC4']]],
        ]);
        $sheet->getStyle("A{$first}:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$first}:F{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("G{$first}:G{$last}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("H{$first}:I{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("G{$first}:I{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Total.
        $totalRow = $last + 1;
        $sheet->setCellValue("A{$totalRow}", $labels['total']);
        $sheet->setCellValue("G{$totalRow}", "=SUM(G{$first}:G{$last})");
        $sheet->setCellValue("I{$totalRow}", $data['total_amount'] === null ? '-' : "=SUM(I{$first}:I{$last})");
        $sheet->getStyle("A{$totalRow}:I{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);
        $sheet->getStyle("G{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.000');
        $sheet->getStyle("I{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("G{$totalRow}:I{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $next = $totalRow + 2;

        if (filled($data['notes'])) {
            $sheet->setCellValue("A{$next}", $labels['notes']);
            $sheet->getStyle("A{$next}")->getFont()->setBold(true);
            $next++;
            $sheet->mergeCells("A{$next}:I{$next}");
            $sheet->setCellValueExplicit("A{$next}", (string) $data['notes'], DataType::TYPE_STRING);
            $sheet->getStyle("A{$next}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($next)->setRowHeight(max(16, 14 * (substr_count((string) $data['notes'], "\n") + 1 + intdiv(mb_strlen((string) $data['notes']), 110))));
            $next += 2;
        }

        // Tanda tangan.
        $sheet->setCellValue("G{$next}", $data['company']['name']);
        $sheet->getStyle("G{$next}")->getFont()->setBold(true);
        $signatureLine = $next + 4;
        $sheet->setCellValue("G{$signatureLine}", $labels['signature']);
        $sheet->getStyle("G{$signatureLine}:I{$signatureLine}")->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '59636A']],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '59636A']]],
        ]);

        $footer = $signatureLine + 2;
        $sheet->setCellValue("A{$footer}", sprintf($labels['issued'], $data['company']['name']));
        $sheet->getStyle("A{$footer}")->getFont()->setSize(8)->setItalic(true)->setColor(new Color('59636A'));

        // Cetak: A4 tegak, selebar satu halaman, nomor halaman di bawah.
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:I{$footer}");
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.5)->setRight(0.5);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getHeaderFooter()->setOddFooter('&C&8'.$labels['page'].' &P '.$labels['of'].' &N');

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
}
