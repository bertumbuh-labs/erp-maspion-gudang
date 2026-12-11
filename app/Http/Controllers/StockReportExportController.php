<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\Warehouse;
use App\Services\Orders\StockDocumentExport;
use App\Services\Orders\StockReportData;
use App\Services\Stock\StockOverviewReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Unduh laporan stok (stok per gudang dan kartu stok) sebagai PDF atau Excel, dengan filter yang sama
 * seperti halamannya. Tidak mengubah data, jadi cukup izin lihat transaksi.
 */
class StockReportExportController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private readonly StockReportData $reports,
        private readonly StockDocumentExport $export,
    ) {}

    public function overviewPdf(Request $request): Response
    {
        $doc = $this->overviewDocument($request);

        return $this->download($doc, 'pdf', $this->export->pdfFromData($doc), 'application/pdf');
    }

    public function overviewExcel(Request $request): Response
    {
        $doc = $this->overviewDocument($request);

        return $this->download($doc, 'xlsx', $this->export->xlsxFromData($doc), self::XLSX);
    }

    public function cardPdf(Request $request): Response
    {
        $doc = $this->cardDocument($request);

        return $this->download($doc, 'pdf', $this->export->pdfFromData($doc), 'application/pdf');
    }

    public function cardExcel(Request $request): Response
    {
        $doc = $this->cardDocument($request);

        return $this->download($doc, 'xlsx', $this->export->xlsxFromData($doc), self::XLSX);
    }

    /** @return array<string, mixed> */
    private function overviewDocument(Request $request): array
    {
        $this->authorizeView($request);

        $filters = $request->validate([
            'gudang' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(StockOverviewReport::STATUSES))],
            'cari' => ['nullable', 'string', 'max:100'],
            'kosong' => ['nullable', 'boolean'],
        ]);

        return $this->export->withChrome($this->reports->overview(
            (string) ($filters['gudang'] ?? ''),
            (string) ($filters['status'] ?? ''),
            (bool) ($filters['kosong'] ?? false),
            (string) ($filters['cari'] ?? ''),
        ));
    }

    /** @return array<string, mixed> */
    private function cardDocument(Request $request): array
    {
        $this->authorizeView($request);

        $filters = $request->validate([
            'gudang' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')],
            'bahan' => ['required', 'integer', Rule::exists(Material::class, 'id')],
            'status' => ['nullable', Rule::in(['all', 'good', 'reject'])],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->export->withChrome($this->reports->stockCard(
            (int) $filters['gudang'],
            (int) $filters['bahan'],
            $filters['status'] ?? 'all',
            $filters['dari'] ?? '',
            $filters['sampai'] ?? '',
        ));
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()?->can('trx.view'), 403);
    }

    /** @param  array<string, mixed>  $doc */
    private function download(array $doc, string $format, string $content, string $mime): Response
    {
        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$doc['filename'].'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
