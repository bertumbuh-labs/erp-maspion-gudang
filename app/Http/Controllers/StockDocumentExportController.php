<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Orders\StockDocumentExport;
use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Unduh dokumen stok final (pemakaian, transfer, retur produksi, konversi, opname dan koreksi) sebagai
 * PDF atau Excel. Jenis dokumen ditentukan rute lewat nilai bawaan `model`. Setiap unduhan dicatat di log audit.
 */
class StockDocumentExportController extends Controller
{
    public function __construct(private readonly StockDocumentExport $export) {}

    public function pdf(Request $request, string $document): Response
    {
        $record = $this->find($request, $document);
        $content = $this->render(fn () => $this->export->pdf($record));

        return $this->download($record, 'pdf', $content, 'application/pdf');
    }

    public function excel(Request $request, string $document): Response
    {
        $record = $this->find($request, $document);
        $content = $this->render(fn () => $this->export->xlsx($record));

        return $this->download($record, 'xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** Jenis dokumen datang dari nilai bawaan rute (`model`), bukan dari input pengguna. */
    private function find(Request $request, string $document): Model
    {
        /** @var class-string<Model> $model */
        $model = $request->route('model');

        return $model::query()->findOrFail($document);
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

    private function download(Model $record, string $format, string $content, string $mime): Response
    {
        AuditLog::record('export', $record, null, ['format' => $format]);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$this->export->filename($record).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
