<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Receipt;
use App\Services\Orders\ReceiptExport;
use App\Support\StockException;
use Illuminate\Http\Response;

/**
 * Unduh penerimaan final sebagai PDF atau Excel (bukti penerimaan). Setiap unduhan dicatat di log audit.
 */
class ReceiptExportController extends Controller
{
    public function __construct(private readonly ReceiptExport $export) {}

    public function pdf(Receipt $document): Response
    {
        $content = $this->render(fn () => $this->export->pdf($document));

        return $this->download($document, 'pdf', $content, 'application/pdf');
    }

    public function excel(Receipt $document): Response
    {
        $content = $this->render(fn () => $this->export->xlsx($document));

        return $this->download($document, 'xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** @param  \Closure(): string  $build */
    private function render(\Closure $build): string
    {
        try {
            return $build();
        } catch (StockException $exception) {
            abort(403, $exception->getMessage());
        }
    }

    private function download(Receipt $receipt, string $format, string $content, string $mime): Response
    {
        AuditLog::record('export', $receipt, null, ['format' => $format]);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$this->export->filename($receipt).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
