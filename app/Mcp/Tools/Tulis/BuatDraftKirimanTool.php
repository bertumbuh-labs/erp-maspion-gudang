<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Concerns\ResolvesShipmentLines;
use App\Mcp\Tools\GudangTool;
use App\Models\Warehouse;
use App\Services\Orders\ShipmentDrafts;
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

#[Name('create_shipment_draft')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[Description('Membuat DRAFT kiriman (kontainer) dari dokumen sumber seperti packing list, invoice, atau B/L yang sudah Anda baca. Hanya super user dan administrator. Maksimal 200 baris per draft. Selalu draft: tidak difinalkan dan tidak mengubah stok; pengguna memeriksa dan memperbaikinya di ERP lalu memfinalkan sendiri. Setiap baris menunjuk baris PO lewat nomor kontrak (plus ukuran bahan bila kontrak punya beberapa baris). Berat dalam kg. Jangan menebak: bila ada data yang tidak terbaca jelas, tanyakan dulu ke pengguna atau kosongkan.')]
class BuatDraftKirimanTool extends GudangTool
{
    use ResolvesShipmentLines;

    public const PERMISSION = 'mcp.write';

    private const MAX_LINES = 200;

    private const MAX_PER_HOUR = 200;

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, ShipmentDrafts $drafts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->can(self::PERMISSION) !== true) {
            return Response::error('create_shipment_draft hanya untuk super user dan administrator.');
        }

        $input = $this->validated($request);

        $limitKey = 'mcp-create-shipment:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' draft kiriman per jam lewat Claude sudah tercapai. Coba lagi nanti atau buat dari menu Kiriman.');
        }

        $supplier = $this->supplier($input['supplier']);
        $lines = $this->resolveLines($supplier, $input['lines']);

        try {
            RateLimiter::hit($limitKey, 3600);

            $result = $drafts->create([
                'supplier_id' => $supplier->id,
                'shipment_ref' => $input['shipment_ref'],
                'container_no' => $input['container_no'],
                'vessel_name' => $input['vessel_name'],
                'bl_no' => $input['bl_no'],
                'customs_aju_no' => $input['customs_aju_no'],
                'doc_date' => $input['doc_date'],
                'etd_date' => $input['etd_date'],
                'eta_date' => $input['eta_date'],
                'arrival_date' => $input['arrival_date'],
                'notes' => $this->notes($input['notes']),
                'lines' => $lines,
            ]);
        } catch (StockException $exception) {
            return Response::error($exception->getMessage());
        }

        $shipment = $result['shipment'];
        $totalKg = array_sum(array_column($result['lines'], 'packing_list_kg'));
        $warehouses = Warehouse::whereIn('id', array_column($result['lines'], 'warehouse_id'))->pluck('code', 'id');

        return Response::structured([
            'summary' => "Draft kiriman {$shipment->doc_no} dibuat untuk {$supplier->code} (ref {$shipment->shipment_ref}): ".count($lines).' baris, '.Fmt::tons($totalKg / 1000).'. Belum difinalkan.',
            'status' => 'draft',
            'doc_no' => $shipment->doc_no,
            'url' => route('trx.shipments.edit', ['document' => $shipment->id]),
            'supplier' => $supplier->code,
            'shipment_ref' => $shipment->shipment_ref,
            'container_no' => $shipment->container_no,
            'vessel_name' => $shipment->vessel_name,
            'etd_date' => $shipment->etd_date?->toDateString(),
            'eta_date' => $shipment->eta_date?->toDateString(),
            'arrival_date' => $shipment->arrival_date?->toDateString(),
            'total_packing_list_kg' => round($totalKg, 3),
            'next_step' => 'Minta pengguna membuka draft di ERP (menu Kiriman), mencocokkannya dengan dokumen sumber, memperbaiki bila perlu, lalu memfinalkan sendiri. Kolom Baris PO di halaman ERP terisi otomatis dari baris PO yang tersimpan di tiap baris (sudah ditampilkan di daftar lines). Bila pengguna melihatnya kosong (tampil Pilih...), minta muat ulang halaman dengan Ctrl+Shift+R; jangan menyuruh mengisi manual dan jangan menyimpan ulang dari ERP sebelum kolom terisi.',
            'warnings' => $result['warnings'],
            'lines' => array_map(fn (array $line): array => [...array_diff_key($line, ['warehouse_id' => 0]), 'warehouse' => $warehouses[$line['warehouse_id']] ?? null], $result['lines']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $trim = $this->trimmed(...);

        $lines = collect($request->get('lines') ?? [])->filter(fn (mixed $line): bool => is_array($line))->values()->all();

        $input = [
            'supplier' => $trim($request->get('supplier')),
            'shipment_ref' => $trim($request->get('shipment_ref')),
            'container_no' => $trim($request->get('container_no')),
            'vessel_name' => $trim($request->get('vessel_name')),
            'bl_no' => $trim($request->get('bl_no')),
            'customs_aju_no' => $trim($request->get('customs_aju_no')),
            'doc_date' => $trim($request->get('doc_date')) ?? $this->asOf()->toDateString(),
            'etd_date' => $trim($request->get('etd_date')),
            'eta_date' => $trim($request->get('eta_date')),
            'arrival_date' => $trim($request->get('arrival_date')),
            'notes' => $trim($request->get('notes')),
            'lines' => $lines,
        ];

        $date = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

        return Validator::make($input, [
            'supplier' => ['required', 'string', 'max:60'],
            'shipment_ref' => ['required', 'string', 'max:40'],
            'container_no' => ['nullable', 'string', 'max:20'],
            'vessel_name' => ['nullable', 'string', 'max:60'],
            'bl_no' => ['nullable', 'string', 'max:40'],
            'customs_aju_no' => ['nullable', 'string', 'max:40'],
            'doc_date' => ['required', ...array_slice($date, 1)],
            'etd_date' => $date,
            'eta_date' => $date,
            'arrival_date' => $date,
            'notes' => ['nullable', 'string', 'max:800'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.contract_no' => ['required', 'string', 'max:40'],
            'lines.*.material' => ['nullable', 'string', 'max:60'],
            'lines.*.line_no' => ['nullable', 'integer', 'min:1'],
            'lines.*.division' => ['nullable', 'string', 'max:40'],
            'lines.*.warehouse' => ['nullable', 'string', 'max:20'],
            'lines.*.packing_list_kg' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.pieces' => ['nullable', 'integer', 'min:1'],
        ], [
            'supplier.required' => 'Supplier wajib diisi.',
            'shipment_ref.required' => 'Referensi kiriman wajib diisi (nomor invoice, packing list, atau B/L).',
            'lines.required' => 'Kiriman perlu minimal satu baris.',
            'lines.min' => 'Kiriman perlu minimal satu baris.',
            'lines.max' => 'Maksimal '.self::MAX_LINES.' baris per draft. Pecah menjadi beberapa draft.',
            'lines.*.contract_no.required' => 'Setiap baris wajib punya nomor kontrak.',
            'lines.*.packing_list_kg.required' => 'Setiap baris wajib punya berat packing list (kg).',
            'lines.*.packing_list_kg.gt' => 'Berat packing list harus lebih dari 0 kg.',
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
            'shipment_ref' => $schema->string()->description('Referensi kiriman yang unik per supplier: nomor invoice, packing list, atau B/L.')->required(),
            'container_no' => $schema->string()->description('Nomor kontainer, contoh "TCLU1234567". Kosongkan bila tidak ada.'),
            'vessel_name' => $schema->string()->description('Nama kapal (vessel), contoh "EVER GIVEN", opsional. Kosongkan bila tidak tertulis di dokumen.'),
            'bl_no' => $schema->string()->description('Nomor B/L, opsional.'),
            'customs_aju_no' => $schema->string()->description('Nomor aju bea cukai, opsional.'),
            'doc_date' => $schema->string()->description('Tanggal dokumen YYYY-MM-DD. Kosongkan untuk hari ini.'),
            'etd_date' => $schema->string()->description('ETD (berangkat) YYYY-MM-DD, opsional.'),
            'eta_date' => $schema->string()->description('ETA (perkiraan tiba) YYYY-MM-DD, opsional.'),
            'arrival_date' => $schema->string()->description('Tanggal tiba sebenarnya YYYY-MM-DD, hanya bila sudah tiba.'),
            'notes' => $schema->string()->description('Catatan, opsional. Misalnya nama file sumber.'),
            'lines' => $schema->array()->items($schema->object([
                'contract_no' => $schema->string()->description('Nomor kontrak PO, contoh "SLPT260915".')->required(),
                'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460 soft". Wajib bila kontrak punya beberapa bahan.'),
                'line_no' => $schema->integer()->description('Nomor baris PO bila perlu membedakan.'),
                'division' => $schema->string()->description('Divisi PO (AA-LOCAL, AIII, dan seterusnya) bila perlu membedakan.'),
                'warehouse' => $schema->string()->description('Gudang tujuan bila berbeda dari gudang divisi PO: AA, A3, A3-MKD, BLG.'),
                'packing_list_kg' => $schema->number()->description('Berat packing list dalam kg (ubah dari ton bila perlu).')->required(),
                'pieces' => $schema->integer()->description('Jumlah lembar, opsional.'),
            ]))->min(1)->max(self::MAX_LINES)->description('Baris kiriman, satu per kontrak dan bahan.')->required(),
        ];
    }
}
