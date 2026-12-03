<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Concerns\ResolvesPurchaseOrderLines;
use App\Mcp\Tools\GudangTool;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Support\Fmt;
use App\Support\StockException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('create_purchase_order_draft')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[Description('Membuat DRAFT order (PO / kontrak ke supplier) dari dokumen sumber seperti kontrak, proforma invoice, atau PO yang sudah Anda baca. Hanya super user dan administrator. Selalu draft: tidak difinalkan; pengguna memeriksa dan memperbaikinya di ERP lalu memfinalkan sendiri. Satu PO = satu nomor kontrak ke satu supplier (nomor kontrak tidak boleh kembar untuk supplier yang sama), berisi baris per divisi pemesan dan bahan, maksimal 200 baris per draft. Jumlah dalam kg (ubah dari ton bila perlu) dan harga per ton. Jangan menebak: bila supplier, divisi, bahan, atau jumlah tidak terbaca jelas, tanyakan dulu ke pengguna. Setelah PO difinalkan manusia, draft kiriman bisa dibuat dengan create_shipment_draft.')]
class BuatDraftOrderTool extends GudangTool
{
    use ResolvesPurchaseOrderLines;

    public const PERMISSION = 'mcp.write';

    private const MAX_LINES = 200;

    private const MAX_PER_HOUR = 200;

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, PurchaseOrderDrafts $drafts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->can(self::PERMISSION) !== true) {
            return Response::error('create_purchase_order_draft hanya untuk super user dan administrator.');
        }

        $input = $this->validated($request);

        $limitKey = 'mcp-create-po:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' draft order per jam lewat Claude sudah tercapai. Coba lagi nanti atau buat dari menu Order.');
        }

        $supplier = $this->supplier($input['supplier']);
        $lines = $this->resolveLines($input['lines']);
        $currency = $input['currency'] ?? $supplier->currency;

        try {
            RateLimiter::hit($limitKey, 3600);

            $result = $drafts->create([
                'supplier_id' => $supplier->id,
                'contract_no' => $input['contract_no'],
                'order_seq' => $input['order_seq'],
                'doc_date' => $input['doc_date'],
                'etd_date' => $input['etd_date'],
                'currency' => $currency,
                'payment_terms' => $input['payment_terms'] ?? $supplier->payment_terms,
                'lc_no' => $input['lc_no'],
                'notes' => $this->notes($input['notes']),
                'lines' => array_map(fn (array $line): array => [
                    'division_id' => $line['division_id'],
                    'material_id' => $line['material_id'],
                    'ordered_kg' => $line['ordered_kg'],
                    'unit_price_per_ton' => $line['unit_price_per_ton'],
                ], $lines),
            ]);
        } catch (StockException $exception) {
            return Response::error($exception->getMessage());
        }

        $order = $result['order'];
        $totalKg = array_sum(array_column($lines, 'ordered_kg'));

        return Response::structured([
            'summary' => "Draft order {$order->doc_no} dibuat untuk {$supplier->code} (kontrak {$order->contract_no}): ".count($lines).' baris, '.Fmt::tons($totalKg / 1000).'. Belum difinalkan.',
            'status' => 'draft',
            'doc_no' => $order->doc_no,
            'url' => route('trx.orders.edit', ['document' => $order->id]),
            'supplier' => $supplier->code,
            'contract_no' => $order->contract_no,
            'doc_date' => $order->doc_date->toDateString(),
            'etd_date' => $order->etd_date?->toDateString(),
            'currency' => $order->currency,
            'payment_terms' => $order->payment_terms,
            'lc_no' => $order->lc_no,
            'total_ordered_kg' => round($totalKg, 3),
            'next_step' => 'Minta pengguna membuka draft di ERP (menu Order), mencocokkannya dengan dokumen sumber, memperbaiki bila perlu, lalu memfinalkan sendiri.',
            'warnings' => $result['warnings'],
            'lines' => array_map(fn (array $line, int $index): array => [
                'line_no' => $index + 1,
                'division' => $line['division'],
                'material' => $line['material'],
                'ordered_kg' => round($line['ordered_kg'], 3),
                'unit_price_per_ton' => $line['unit_price_per_ton'],
            ], $lines, array_keys($lines)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $trim = $this->trimmed(...);

        $currency = $trim($request->get('currency'));
        $lines = collect($request->get('lines') ?? [])->filter(fn (mixed $line): bool => is_array($line))->values()->all();

        $input = [
            'supplier' => $trim($request->get('supplier')),
            'contract_no' => $trim($request->get('contract_no')),
            'order_seq' => $trim($request->get('order_seq')),
            'doc_date' => $trim($request->get('doc_date')) ?? $this->asOf()->toDateString(),
            'etd_date' => $trim($request->get('etd_date')),
            'currency' => $currency === null ? null : (mb_strtoupper($currency) === 'RMB' ? 'CNY' : mb_strtoupper($currency)),
            'payment_terms' => $trim($request->get('payment_terms')),
            'lc_no' => $trim($request->get('lc_no')),
            'notes' => $trim($request->get('notes')),
            'lines' => $lines,
        ];

        $date = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

        return Validator::make($input, [
            'supplier' => ['required', 'string', 'max:60'],
            'contract_no' => ['required', 'string', 'max:40'],
            'order_seq' => ['nullable', 'string', 'max:10'],
            'doc_date' => ['required', ...array_slice($date, 1)],
            'etd_date' => $date,
            'currency' => ['nullable', 'in:USD,CNY,IDR'],
            'payment_terms' => ['nullable', 'string', 'max:80'],
            'lc_no' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:800'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.division' => ['required', 'string', 'max:40'],
            'lines.*.material' => ['required', 'string', 'max:60'],
            'lines.*.ordered_kg' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price_per_ton' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'supplier.required' => 'Supplier wajib diisi.',
            'contract_no.required' => 'Nomor kontrak wajib diisi.',
            'currency.in' => 'Mata uang harus USD, CNY (RMB), atau IDR.',
            'lines.required' => 'Order perlu minimal satu baris.',
            'lines.min' => 'Order perlu minimal satu baris.',
            'lines.max' => 'Maksimal '.self::MAX_LINES.' baris per draft. Pecah menjadi beberapa draft.',
            'lines.*.division.required' => 'Setiap baris wajib punya divisi pemesan. Tanyakan ke pengguna bila tidak tertulis di dokumen.',
            'lines.*.material.required' => 'Setiap baris wajib punya bahan (ukuran atau kode).',
            'lines.*.ordered_kg.required' => 'Setiap baris wajib punya jumlah dipesan (kg).',
            'lines.*.ordered_kg.gt' => 'Jumlah dipesan harus lebih dari 0 kg.',
            'lines.*.unit_price_per_ton.min' => 'Harga per ton tidak boleh negatif.',
            '*.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
        ])->validate();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('Supplier, contoh "YOTO", "SHENMA", "Ningbo Jinyi".')->required(),
            'contract_no' => $schema->string()->description('Nomor kontrak dari supplier, contoh "SLPT260915". Unik per supplier.')->required(),
            'order_seq' => $schema->string()->description('Urutan order, hanya catatan/label di header. Tidak membedakan kontrak: kombinasi supplier + contract_no tetap harus unik. Opsional.'),
            'doc_date' => $schema->string()->description('Tanggal order YYYY-MM-DD. Kosongkan untuk hari ini.'),
            'etd_date' => $schema->string()->description('ETD (jadwal berangkat) YYYY-MM-DD, opsional.'),
            'currency' => $schema->string()->description('USD, CNY (atau RMB), atau IDR. Kosongkan untuk mata uang default supplier.'),
            'payment_terms' => $schema->string()->description('Termin pembayaran, contoh "L/C at sight". Kosongkan untuk default supplier.'),
            'lc_no' => $schema->string()->description('Nomor L/C, opsional.'),
            'notes' => $schema->string()->description('Catatan, opsional. Misalnya nama file sumber.'),
            'lines' => $schema->array()->items($schema->object([
                'division' => $schema->string()->description('Divisi pemesan: AA-LOCAL, AA-YAPAN, AIII, A3-MKD, dan seterusnya.')->required(),
                'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460 soft".')->required(),
                'ordered_kg' => $schema->number()->description('Jumlah dipesan dalam kg (ubah dari ton bila perlu).')->required(),
                'unit_price_per_ton' => $schema->number()->description('Harga per ton dalam mata uang PO, opsional.'),
            ]))->min(1)->max(self::MAX_LINES)->description('Baris order, satu per divisi dan bahan. Maksimal 200 baris; lebih dari itu pecah ke beberapa kontrak/draft.')->required(),
        ];
    }
}
