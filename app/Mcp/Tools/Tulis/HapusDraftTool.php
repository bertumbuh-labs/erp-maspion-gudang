<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Tools\GudangTool;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Services\Orders\ShipmentDrafts;
use App\Support\StockException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('delete_draft')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent(false)]
#[Description('Menghapus satu draft order (PO) atau draft kiriman buatan Claude beserta barisnya, misalnya karena salah supplier atau terbuat dobel. Hanya super user dan administrator, dan hanya draft yang belum pernah disimpan manusia di ERP; dokumen final atau draft yang sudah diubah manusia ditolak. Tidak bisa dibatalkan, jadi pastikan nomor draftnya benar (cek lewat list_my_drafts) dan pengguna memang meminta penghapusan.')]
class HapusDraftTool extends GudangTool
{
    public const PERMISSION = 'mcp.write';

    private const MAX_PER_HOUR = 20;

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, PurchaseOrderDrafts $orderDrafts, ShipmentDrafts $shipmentDrafts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->can(self::PERMISSION) !== true) {
            return Response::error('delete_draft hanya untuk super user dan administrator.');
        }

        $data = $request->validate([
            'doc_no' => ['required', 'string', 'max:30'],
        ], [
            'doc_no.required' => 'Nomor draft wajib diisi (lihat list_my_drafts).',
        ]);

        $docNo = trim($data['doc_no']);
        $limitKey = 'mcp-delete-draft:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' penghapusan draft per jam lewat Claude sudah tercapai. Hapus langsung di ERP.');
        }

        try {
            $order = PurchaseOrder::where('doc_no', $docNo)->first();
            $shipment = $order === null ? Shipment::where('doc_no', $docNo)->first() : null;

            if ($order === null && $shipment === null) {
                return Response::error("Dokumen {$docNo} tidak ditemukan. Panggil list_my_drafts untuk melihat draft yang ada.");
            }

            $drafts = $order === null ? $shipmentDrafts : $orderDrafts;
            $document = $order ?? $shipment;
            $problem = $drafts->editabilityProblem($document);

            if ($problem !== null) {
                throw new StockException($problem);
            }

            RateLimiter::hit($limitKey, 3600);

            $deleted = $drafts->delete($document);
        } catch (StockException $exception) {
            return Response::error($exception->getMessage());
        }

        $kind = $order === null ? 'kiriman' : 'order';

        return Response::structured([
            'summary' => "Draft {$kind} {$deleted['doc_no']} ({$deleted['reference']}, {$deleted['line_count']} baris) dihapus. Tidak ada stok atau dokumen lain yang terpengaruh.",
            'type' => $order === null ? 'shipment' : 'purchase_order',
            'doc_no' => $deleted['doc_no'],
            'reference' => $deleted['reference'],
            'deleted_lines' => $deleted['line_count'],
            'next_step' => 'Bila ini untuk memperbaiki data yang salah, buat draft baru dengan isian yang benar.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'doc_no' => $schema->string()->description('Nomor draft yang dihapus, contoh "DRAFT-AB12CD34".')->required(),
        ];
    }
}
