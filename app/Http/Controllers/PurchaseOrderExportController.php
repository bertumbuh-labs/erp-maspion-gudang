<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Services\Orders\PurchaseOrderExport;
use App\Support\StockException;
use Illuminate\Http\Response;

/**
 * Unduh order final sebagai PDF atau Excel untuk dikirim ke supplier. Setiap unduhan dicatat di log audit.
 */
class PurchaseOrderExportController extends Controller
{
    public function __construct(private readonly PurchaseOrderExport $export) {}

    public function pdf(PurchaseOrder $document): Response
    {
        $content = $this->render(fn () => $this->export->pdf($document));

        return $this->download($document, 'pdf', $content, 'application/pdf');
    }

    public function excel(PurchaseOrder $document): Response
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

    private function download(PurchaseOrder $order, string $format, string $content, string $mime): Response
    {
        AuditLog::record('export', $order, null, ['format' => $format]);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$this->export->filename($order).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
