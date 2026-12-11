<?php

namespace App\Services\Orders;

use App\Support\CompanyProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * PDF dan Excel untuk dokumen stok internal (pemakaian, transfer, retur produksi, konversi, penyesuaian),
 * dengan kop perusahaan dan gaya yang sama seperti ekspor order. Isi tiap dokumen disusun `StockDocumentData`.
 */
class StockDocumentExport
{
    private const LABELS = [
        'total' => 'TOTAL',
        'notes' => 'Catatan',
        'issued' => 'Diterbitkan secara elektronik oleh %s. Dokumen sah dengan tanda tangan pihak berwenang.',
        'page' => 'Halaman',
        'of' => 'dari',
        'tel' => 'Telp',
        'details' => 'RINCIAN DOKUMEN',
    ];

    public function __construct(private readonly StockDocumentData $data) {}

    /**
     * Data siap tampil, ditambah kop perusahaan.
     *
     * @return array<string, mixed>
     */
    public function document(Model $document): array
    {
        return $this->withChrome($this->data->build($document));
    }

    /**
     * Menambah label dan kop perusahaan pada data tampil yang sudah disusun, termasuk laporan stok.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function withChrome(array $data): array
    {
        return [
            ...$data,
            'labels' => self::LABELS,
            'company' => [
                'name' => CompanyProfile::name(),
                'address' => CompanyProfile::address(),
                'phone' => CompanyProfile::phone(),
                'email' => CompanyProfile::email(),
                'colors' => CompanyProfile::colors(),
                'logo' => CompanyProfile::logoDataUri(),
                'logo_ratio' => CompanyProfile::logoRatio(),
            ],
        ];
    }

    public function filename(Model $document): string
    {
        return $this->data->build($document)['filename'];
    }

    public function pdf(Model $document): string
    {
        return $this->pdfFromData($this->document($document));
    }

    /**
     * @param  array<string, mixed>  $doc  Hasil `document()` atau `withChrome()`. Kunci `orientation` boleh `landscape`.
     */
    public function pdfFromData(array $doc): string
    {
        return Pdf::loadView('exports.stock-document', ['doc' => $doc, 'format' => $this])
            ->setPaper('a4', $doc['orientation'] ?? 'portrait')
            ->setOption('defaultFont', 'Helvetica')
            ->setOption('dpi', 110)
            ->output();
    }

    /** Teks sel tabel di PDF. Nilai kosong tampil sebagai tanda hubung. */
    public function cell(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return match ($format) {
            'int' => $this->data->number((float) $value, 'id', 0),
            'kg' => $this->data->number((float) $value, 'id', 3),
            'pct' => $this->data->number((float) $value, 'id', 2).'%',
            'dec1' => $this->data->number((float) $value, 'id', 1),
            default => (string) $value,
        };
    }

    public function xlsx(Model $document): string
    {
        return $this->xlsxFromData($this->document($document));
    }

    /**
     * @param  array<string, mixed>  $doc  Hasil `document()` atau `withChrome()`.
     */
    public function xlsxFromData(array $doc): string
    {
        $labels = $doc['labels'];
        $columns = $doc['columns'];
        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $letters = array_map(fn (int $index): string => Coordinate::stringFromColumnIndex($index + 1), array_keys($columns));

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($doc['company']['name'])->setTitle($doc['title'].' '.$doc['reference']);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $doc['reference']), 0, 28));
        $sheet->setShowGridlines(false);

        foreach ($columns as $index => $column) {
            $sheet->getColumnDimension($letters[$index])->setWidth($column['xl']);
        }

        // Kop: teks biasa, tanpa logo atau warna.
        $sheet->setCellValue('A1', $doc['company']['name']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $doc['company']['address']);
        $sheet->setCellValue('A3', $labels['tel'].' '.$doc['company']['phone'].'  |  '.$doc['company']['email']);
        $sheet->getStyle('A2:A3')->getFont()->setColor(new Color('59636A'));

        $sheet->setCellValue('A5', $doc['title']);
        $sheet->getStyle('A5')->getFont()->setBold(true)->setSize(14);

        $row = 7;

        // Kotak kiri (gudang, bahan asal, dan sebagainya), lalu rincian dokumen. Dibuat menurun supaya muat di semua jumlah kolom.
        foreach ($doc['blocks'] as $block) {
            $row = $this->sectionHeader($sheet, $row, $block['heading'], $lastColumn);

            foreach ($block['lines'] as $index => $text) {
                $sheet->setCellValueExplicit('A'.$row, (string) $text, DataType::TYPE_STRING);

                if ($index === 0) {
                    $sheet->getStyle('A'.$row)->getFont()->setBold(true);
                }

                $row++;
            }

            $row++;
        }

        $row = $this->sectionHeader($sheet, $row, $labels['details'], $lastColumn);

        foreach ($doc['details'] as [$label, $value]) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValueExplicit('C'.$row, $value, DataType::TYPE_STRING);
            $row++;
        }

        // Tabel baris.
        $headerRow = $row + 1;

        foreach ($columns as $index => $column) {
            $sheet->setCellValue($letters[$index].$headerRow, $column['label']);
        }

        $sheet->getRowDimension($headerRow)->setRowHeight(28);
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $first = $headerRow + 1;

        foreach ($doc['rows'] as $rowIndex => $line) {
            $current = $first + $rowIndex;
            $sheet->getRowDimension($current)->setRowHeight(28);

            foreach ($columns as $index => $column) {
                $this->writeCell($sheet, $letters[$index].$current, $line[$column['key']] ?? null, $column['format']);
            }
        }

        $last = $first + max(count($doc['rows']), 1) - 1;
        $sheet->getStyle("A{$first}:{$lastColumn}{$last}")->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'B8BFC4']]],
        ]);

        foreach ($columns as $index => $column) {
            $range = "{$letters[$index]}{$first}:{$letters[$index]}{$last}";
            $sheet->getStyle($range)->getAlignment()->setHorizontal(match ($column['align']) {
                'right' => Alignment::HORIZONTAL_RIGHT,
                'center' => Alignment::HORIZONTAL_CENTER,
                default => Alignment::HORIZONTAL_LEFT,
            })->setWrapText(true);
            $sheet->getStyle($range)->getNumberFormat()->setFormatCode($this->numberFormat($column['format']));
        }

        // Total: rumus SUM untuk kolom yang dijumlahkan.
        $totalRow = $last + 1;
        $sheet->setCellValue("A{$totalRow}", $labels['total']);

        foreach ($columns as $index => $column) {
            if ($column['sum'] ?? false) {
                $sheet->setCellValue($letters[$index].$totalRow, "=SUM({$letters[$index]}{$first}:{$letters[$index]}{$last})");
                $sheet->getStyle($letters[$index].$totalRow)->getNumberFormat()->setFormatCode($this->numberFormat($column['format']));
                $sheet->getStyle($letters[$index].$totalRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        $sheet->getStyle("A{$totalRow}:{$lastColumn}{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);

        $next = $totalRow + 2;

        // Ringkasan tambahan (misalnya afalan dan rendemen pada konversi).
        $valueColumn = $letters[count($letters) - 1];

        foreach ($doc['summary'] as [$label, $value, $format]) {
            $sheet->setCellValue("A{$next}", $label);
            $sheet->setCellValue("{$valueColumn}{$next}", $value);
            $sheet->getStyle("{$valueColumn}{$next}")->getNumberFormat()->setFormatCode($this->numberFormat($format));
            $sheet->getStyle("{$valueColumn}{$next}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $next++;
        }

        if ($doc['summary'] !== []) {
            $next++;
        }

        if (filled($doc['notes'])) {
            $sheet->setCellValue("A{$next}", $labels['notes']);
            $sheet->getStyle("A{$next}")->getFont()->setBold(true);
            $next++;
            $sheet->mergeCells("A{$next}:{$lastColumn}{$next}");
            $sheet->setCellValueExplicit("A{$next}", (string) $doc['notes'], DataType::TYPE_STRING);
            $sheet->getStyle("A{$next}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($next)->setRowHeight(max(16, 14 * (substr_count((string) $doc['notes'], "\n") + 1 + intdiv(mb_strlen((string) $doc['notes']), 110))));
            $next += 2;
        }

        // Tanda tangan: lebar tabel dibagi rata menurut lebar kolom, dengan satu kolom kosong di antara tiap tanda tangan.
        $signatures = $doc['signatures'];
        $totalWidth = array_sum(array_column($columns, 'xl'));
        $segments = array_fill(0, max(count($signatures), 1), []);
        $offset = 0;

        foreach ($columns as $index => $column) {
            $middle = $offset + $column['xl'] / 2;
            $segments[min((int) floor($middle / $totalWidth * count($signatures)), max(count($signatures) - 1, 0))][] = $index;
            $offset += $column['xl'];
        }

        $signatureLine = $next + 4;

        foreach ($signatures as $position => $label) {
            $members = $segments[$position];

            if ($members === []) {
                continue;
            }

            $startColumn = $letters[$members[0]];
            $endColumn = $letters[count($members) > 1 && $position < count($signatures) - 1 ? $members[count($members) - 2] : $members[count($members) - 1]];

            $sheet->setCellValue("{$startColumn}{$next}", $label);
            $sheet->getStyle("{$startColumn}{$next}")->getFont()->setBold(true);
            $sheet->getStyle("{$startColumn}{$signatureLine}:{$endColumn}{$signatureLine}")->applyFromArray([
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '59636A']]],
            ]);
        }

        $footer = $signatures === [] ? $next : $signatureLine + 2;
        $sheet->setCellValue("A{$footer}", sprintf($labels['issued'], $doc['company']['name']));
        $sheet->getStyle("A{$footer}")->getFont()->setSize(8)->setItalic(true)->setColor(new Color('59636A'));

        // Cetak: A4 tegak, selebar satu halaman, nomor halaman di bawah.
        $orientation = ($doc['orientation'] ?? 'portrait') === 'landscape' ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT;
        $sheet->getPageSetup()->setOrientation($orientation)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:{$lastColumn}{$footer}");
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.5)->setRight(0.5);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getHeaderFooter()->setOddFooter('&C&8'.$labels['page'].' &P '.$labels['of'].' &N');

        $path = (string) tempnam(sys_get_temp_dir(), 'stockdoc');
        (new Xlsx($spreadsheet))->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function sectionHeader(Worksheet $sheet, int $row, string $heading, string $lastColumn): int
    {
        $sheet->setCellValue('A'.$row, $heading);
        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9AA3A9']]],
        ]);

        return $row + 1;
    }

    private function writeCell(Worksheet $sheet, string $coordinate, mixed $value, string $format): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($format === 'material') {
            $sheet->setCellValueExplicit($coordinate, $value[0]."\n".$value[1], DataType::TYPE_STRING);

            return;
        }

        if (in_array($format, ['int', 'kg', 'pct', 'dec1'], true)) {
            $sheet->setCellValue($coordinate, $value);

            return;
        }

        $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
    }

    private function numberFormat(string $format): string
    {
        return match ($format) {
            'int' => '#,##0',
            'kg' => '#,##0.000',
            'pct' => '0.00',
            'dec1' => '#,##0.0',
            default => 'General',
        };
    }
}
