<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Services\Orders\ShipmentExport;
use App\Support\StockException;
use Illuminate\Http\Response;

/**
 * Unduh kiriman final sebagai PDF atau Excel (packing list). Setiap unduhan dicatat di log audit.
 */
class ShipmentExportController extends Controller
{
    public function __construct(private readonly ShipmentExport $export) {}

    public function pdf(Shipment $document): Response
    {
        $content = $this->render(fn () => $this->export->pdf($document));

        return $this->download($document, 'pdf', $content, 'application/pdf');
    }

    public function excel(Shipment $document): Response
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

    private function download(Shipment $shipment, string $format, string $content, string $mime): Response
    {
        AuditLog::record('export', $shipment, null, ['format' => $format]);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$this->export->filename($shipment).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
