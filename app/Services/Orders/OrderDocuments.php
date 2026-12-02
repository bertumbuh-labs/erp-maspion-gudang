<?php

namespace App\Services\Orders;

use App\Enums\DocumentStatus;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\ReceiptLine;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Stock\DocumentNumbers;
use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting, batal, dan tutup sisa untuk PO dan kiriman. Keduanya tidak mengubah stok dan
 * tidak dikunci periode (docs 04 bagian 2).
 */
class OrderDocuments
{
    public function __construct(private readonly DocumentNumbers $numbers) {}

    public function post(PurchaseOrder|Shipment $document, User $user): void
    {
        if (! $user->can('trx.post')) {
            throw new StockException('Anda tidak punya hak untuk memposting dokumen.');
        }

        DB::transaction(function () use ($document, $user): void {
            $doc = $this->lock($document);

            if (! $doc->isDraft()) {
                throw new StockException('Hanya dokumen draft yang bisa diposting.');
            }

            $this->assertPostable($doc);

            $docNo = $this->numbers->next($doc::documentType(), null, $doc->doc_date);

            $doc->forceFill([
                'doc_no' => $docNo,
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $user->id,
            ])->save();

            AuditLog::record('post', $doc, ['status' => 'draft'], ['status' => 'posted', 'doc_no' => $docNo]);
        });

        $document->refresh();
    }

    public function void(PurchaseOrder|Shipment $document, User $user, string $reason): void
    {
        if (! $user->can('trx.void')) {
            throw new StockException('Hanya super user dan administrator yang bisa membatalkan dokumen.');
        }

        if (blank($reason)) {
            throw new StockException('Alasan pembatalan wajib diisi.');
        }

        DB::transaction(function () use ($document, $user, $reason): void {
            $doc = $this->lock($document);

            if (! $doc->isPosted()) {
                throw new StockException('Hanya dokumen posted yang bisa dibatalkan.');
            }

            $this->assertNotReferenced($doc);

            $doc->forceFill([
                'status' => DocumentStatus::Void,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ])->save();

            AuditLog::record('void', $doc, ['status' => 'posted'], ['status' => 'void', 'reason' => $reason]);
        });

        $document->refresh();
    }

    /**
     * Tutup sisa order yang pasti tidak dikirim (docs 04 bagian 3). Mengisi 0 membuka kembali.
     * Administrator mendapat notifikasi di aplikasi.
     */
    public function closeShort(PurchaseOrderLine $line, float $closedKg, ?string $reason, User $user): void
    {
        if (! $user->can('po.close')) {
            throw new StockException('Hanya super user dan administrator yang bisa menutup sisa order.');
        }

        DB::transaction(function () use ($line, $closedKg, $reason, $user): void {
            $locked = PurchaseOrderLine::query()->with(['purchaseOrder', 'material'])->lockForUpdate()->findOrFail($line->getKey());

            if (! $locked->purchaseOrder->isPosted()) {
                throw new StockException('Sisa order hanya bisa ditutup pada PO yang sudah diposting.');
            }

            if ($closedKg < 0) {
                throw new StockException('Jumlah yang ditutup tidak boleh negatif.');
            }

            if ($closedKg > 0 && blank($reason)) {
                throw new StockException('Alasan penutupan sisa order wajib diisi.');
            }

            $maxClose = (float) $locked->ordered_kg - (float) $locked->received_before_golive_kg - $locked->receivedKg();

            if ($closedKg > $maxClose + 0.0005) {
                throw new StockException('Jumlah yang ditutup melebihi sisa order ('.number_format(max($maxClose, 0), 0, ',', '.').' kg).');
            }

            $locked->update([
                'closed_short_kg' => $closedKg,
                'closed_short_reason' => $closedKg > 0 ? $reason : null,
                'closed_short_at' => $closedKg > 0 ? now() : null,
                'closed_short_by' => $closedKg > 0 ? $user->id : null,
            ]);

            if ($closedKg > 0) {
                AppNotification::create([
                    'role' => 'administrator',
                    'type' => 'po_closed_short',
                    'message' => sprintf(
                        '%s menutup sisa order %s baris %d (%s) sebanyak %s kg. Alasan: %s',
                        $user->name, $locked->purchaseOrder->contract_no, $locked->line_no,
                        $locked->material->display_name, number_format($closedKg, 0, ',', '.'), $reason,
                    ),
                    'data' => ['po_line_id' => $locked->id, 'po_id' => $locked->po_id],
                ]);
            }
        });
    }

    private function lock(PurchaseOrder|Shipment $document): PurchaseOrder|Shipment
    {
        return $document::query()->lockForUpdate()->findOrFail($document->getKey());
    }

    private function assertPostable(PurchaseOrder|Shipment $doc): void
    {
        $lines = $doc->lines()->get();

        if ($lines->isEmpty()) {
            throw new StockException('Dokumen belum punya baris.');
        }

        $weights = $doc instanceof PurchaseOrder ? 'ordered_kg' : 'packing_list_kg';

        if ($lines->contains(fn (Model $line) => (float) $line->{$weights} <= 0)) {
            throw new StockException('Berat setiap baris harus lebih dari 0.');
        }

        if ($doc instanceof Shipment) {
            $unposted = PurchaseOrderLine::query()
                ->whereIn('id', $lines->pluck('po_line_id'))
                ->whereHas('purchaseOrder', fn ($query) => $query->where('status', '!=', DocumentStatus::Posted->value))
                ->exists();

            if ($unposted) {
                throw new StockException('Semua baris kiriman harus menunjuk ke PO yang sudah diposting.');
            }
        }
    }

    private function assertNotReferenced(PurchaseOrder|Shipment $doc): void
    {
        $lineIds = $doc->lines()->pluck('id');

        if ($doc instanceof PurchaseOrder) {
            $inShipment = DB::table('trx_shipment_lines')
                ->join('trx_shipments', 'trx_shipments.id', '=', 'trx_shipment_lines.shipment_id')
                ->whereIn('trx_shipment_lines.po_line_id', $lineIds)
                ->where('trx_shipments.status', '!=', DocumentStatus::Void->value)
                ->exists();

            if ($inShipment) {
                throw new StockException('PO tidak bisa dibatalkan karena sudah dipakai di kiriman. Batalkan kirimannya lebih dulu.');
            }
        }

        $receiptQuery = ReceiptLine::query()->whereHas('receipt', fn ($query) => $query->where('status', '!=', DocumentStatus::Void->value));

        $received = $doc instanceof PurchaseOrder
            ? $receiptQuery->whereIn('po_line_id', $lineIds)->exists()
            : $receiptQuery->whereIn('shipment_line_id', $lineIds)->exists();

        if ($received) {
            throw new StockException('Dokumen tidak bisa dibatalkan karena sudah dipakai di penerimaan. Batalkan penerimaannya lebih dulu.');
        }
    }
}
