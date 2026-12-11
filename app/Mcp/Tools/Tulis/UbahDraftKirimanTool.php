<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Concerns\ResolvesShipmentLines;
use App\Mcp\Tools\GudangTool;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Orders\ShipmentDrafts;
use App\Support\Fmt;
use App\Support\StockException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('update_shipment_draft')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[Description('Mengubah DRAFT kiriman yang dibuat lewat create_shipment_draft, untuk memperbaiki hasil baca dokumen. Hanya super user dan administrator. Hanya untuk draft yang belum pernah disimpan manusia di ERP; kiriman final atau draft yang sudah diubah manusia ditolak. Total baris draft maksimal 200 (setelah tambah dan hapus). Kirim hanya isian yang berubah: header (kosongkan dengan string kosong), update_lines (ubah baris tertentu lewat line_no, yaitu nomor urut baris di draft), add_lines (tambah baris), remove_line_nos (hapus baris). Tidak bisa mengganti supplier; untuk itu minta pengguna menghapus draft lalu buat ulang. Tidak bisa memfinalkan.')]
class UbahDraftKirimanTool extends GudangTool
{
    use ResolvesShipmentLines;

    public const PERMISSION = 'mcp.write';

    private const MAX_LINES = 200;

    private const MAX_PER_HOUR = 200;

    private const HEADER_FIELDS = ['shipment_ref', 'container_no', 'vessel_name', 'bl_no', 'customs_aju_no', 'doc_date', 'etd_date', 'eta_date', 'arrival_date', 'notes'];

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, ShipmentDrafts $drafts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->can(self::PERMISSION) !== true) {
            return Response::error('update_shipment_draft hanya untuk super user dan administrator.');
        }

        $input = $this->validated($request);
        $limitKey = 'mcp-update-shipment:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' perubahan draft kiriman per jam lewat Claude sudah tercapai. Ubah langsung di menu Kiriman.');
        }

        try {
            $shipment = $drafts->findEditable($input['doc_no']);
            $header = $this->header($input);

            if ($header === [] && $input['update_lines'] === [] && $input['add_lines'] === [] && $input['remove_line_nos'] === []) {
                return Response::error('Tidak ada perubahan yang diminta. Kirim isian header atau update_lines, add_lines, remove_line_nos.');
            }

            $lines = $this->finalLines($shipment, $input);

            RateLimiter::hit($limitKey, 3600);

            $result = $drafts->update($shipment, $header, $lines);
        } catch (StockException $exception) {
            return Response::error($exception->getMessage());
        }

        $shipment = $result['shipment'];
        $totalKg = array_sum(array_column($result['lines'], 'packing_list_kg'));
        $warehouses = Warehouse::whereIn('id', array_column($result['lines'], 'warehouse_id'))->pluck('code', 'id');

        return Response::structured([
            'summary' => "Draft kiriman {$shipment->doc_no} diubah: ".count($result['changes']).' perubahan. Sekarang '.count($result['lines']).' baris, '.Fmt::tons($totalKg / 1000).'. Belum difinalkan.',
            'status' => 'draft',
            'doc_no' => $shipment->doc_no,
            'url' => route('trx.shipments.edit', ['document' => $shipment->id]),
            'shipment_ref' => $shipment->shipment_ref,
            'container_no' => $shipment->container_no,
            'vessel_name' => $shipment->vessel_name,
            'etd_date' => $shipment->etd_date?->toDateString(),
            'eta_date' => $shipment->eta_date?->toDateString(),
            'arrival_date' => $shipment->arrival_date?->toDateString(),
            'changes' => $result['changes'],
            'total_packing_list_kg' => round($totalKg, 3),
            'next_step' => 'Minta pengguna membuka draft di ERP (menu Kiriman), mencocokkannya dengan dokumen sumber, lalu memfinalkan sendiri. Kolom Baris PO di halaman ERP terisi otomatis dari baris PO yang tersimpan di tiap baris (sudah ditampilkan di daftar lines). Bila pengguna melihatnya kosong (tampil Pilih...), minta muat ulang halaman dengan Ctrl+Shift+R; jangan menyuruh mengisi manual dan jangan menyimpan ulang dari ERP sebelum kolom terisi.',
            'warnings' => $result['warnings'],
            'lines' => array_map(fn (array $line): array => [...array_diff_key($line, ['warehouse_id' => 0]), 'warehouse' => $warehouses[$line['warehouse_id']] ?? null], $result['lines']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $all = $request->all();
        $input = ['doc_no' => $this->trimmed($all['doc_no'] ?? null)];

        foreach (self::HEADER_FIELDS as $field) {
            if (array_key_exists($field, $all)) {
                $input[$field] = $this->trimmed($all[$field]);
            }
        }

        foreach (['update_lines', 'add_lines', 'remove_line_nos'] as $operation) {
            $input[$operation] = collect($all[$operation] ?? [])->values()->all();
        }

        $date = ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

        return Validator::make($input, [
            'doc_no' => ['required', 'string', 'max:30'],
            'shipment_ref' => ['sometimes', 'required', 'string', 'max:40'],
            'container_no' => ['sometimes', 'nullable', 'string', 'max:20'],
            'vessel_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'bl_no' => ['sometimes', 'nullable', 'string', 'max:40'],
            'customs_aju_no' => ['sometimes', 'nullable', 'string', 'max:40'],
            'doc_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'etd_date' => $date,
            'eta_date' => $date,
            'arrival_date' => $date,
            'notes' => ['sometimes', 'nullable', 'string', 'max:800'],
            'update_lines' => ['array', 'max:'.self::MAX_LINES],
            'update_lines.*' => ['array'],
            'update_lines.*.line_no' => ['required', 'integer', 'min:1'],
            'update_lines.*.contract_no' => ['nullable', 'string', 'max:40'],
            'update_lines.*.po_line_no' => ['nullable', 'integer', 'min:1'],
            'update_lines.*.material' => ['nullable', 'string', 'max:60'],
            'update_lines.*.division' => ['nullable', 'string', 'max:40'],
            'update_lines.*.warehouse' => ['nullable', 'string', 'max:20'],
            'update_lines.*.packing_list_kg' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'update_lines.*.pieces' => ['nullable', 'integer', 'min:1'],
            'add_lines' => ['array', 'max:'.self::MAX_LINES],
            'add_lines.*' => ['array'],
            'add_lines.*.contract_no' => ['required', 'string', 'max:40'],
            'add_lines.*.material' => ['nullable', 'string', 'max:60'],
            'add_lines.*.line_no' => ['nullable', 'integer', 'min:1'],
            'add_lines.*.division' => ['nullable', 'string', 'max:40'],
            'add_lines.*.warehouse' => ['nullable', 'string', 'max:20'],
            'add_lines.*.packing_list_kg' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'add_lines.*.pieces' => ['nullable', 'integer', 'min:1'],
            'remove_line_nos' => ['array', 'max:'.self::MAX_LINES],
            'remove_line_nos.*' => ['integer', 'min:1'],
        ], [
            'add_lines.max' => 'add_lines maksimal '.self::MAX_LINES.' baris per panggilan. Bagi menjadi beberapa panggilan update_shipment_draft.',
            'update_lines.max' => 'update_lines maksimal '.self::MAX_LINES.' baris per panggilan. Bagi menjadi beberapa panggilan update_shipment_draft.',
            'remove_line_nos.max' => 'remove_line_nos maksimal '.self::MAX_LINES.' nomor baris per panggilan.',
            'doc_no.required' => 'Nomor draft wajib diisi (dari hasil create_shipment_draft).',
            'shipment_ref.required' => 'Referensi kiriman tidak boleh dikosongkan.',
            'doc_date.required' => 'Tanggal dokumen tidak boleh dikosongkan.',
            'update_lines.*.line_no.required' => 'Setiap update_lines wajib menyebut line_no (nomor urut baris di draft).',
            'add_lines.*.contract_no.required' => 'Setiap baris baru wajib punya nomor kontrak.',
            'add_lines.*.packing_list_kg.required' => 'Setiap baris baru wajib punya berat packing list (kg).',
            'update_lines.*.packing_list_kg.gt' => 'Berat packing list harus lebih dari 0 kg.',
            'add_lines.*.packing_list_kg.gt' => 'Berat packing list harus lebih dari 0 kg.',
            'doc_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
            'etd_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
            'eta_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
            'arrival_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function header(array $input): array
    {
        $header = array_intersect_key($input, array_flip(self::HEADER_FIELDS));

        if (array_key_exists('notes', $header)) {
            $header['notes'] = $this->notes($header['notes']);
        }

        return $header;
    }

    /**
     * Keadaan akhir semua baris: baris lama (dengan perubahan), tanpa yang dihapus, ditambah baris baru.
     *
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function finalLines(Shipment $shipment, array $input): array
    {
        $supplier = $shipment->supplier;
        $current = $shipment->lines()->orderBy('id')->get()->values();
        $orders = DB::table('vw_open_orders')->whereIn('po_line_id', $current->pluck('po_line_id'))->get()->keyBy('po_line_id');
        $removed = array_map('intval', $input['remove_line_nos']);

        foreach ($removed as $number) {
            $this->requirePosition($current->count(), $number);
        }

        $patches = [];

        foreach ($input['update_lines'] as $patch) {
            $number = (int) $patch['line_no'];
            $this->requirePosition($current->count(), $number);

            if (in_array($number, $removed, true)) {
                $this->reject($number, 'baris ini diminta diubah sekaligus dihapus. Pilih salah satu.');
            }

            if (isset($patches[$number])) {
                $this->reject($number, 'baris ini muncul dua kali di update_lines. Gabungkan perubahannya.');
            }

            $patches[$number] = $patch;
        }

        $this->assertWithinLineLimit($current->count(), count(array_unique($removed)), count($input['add_lines']));

        $lines = [];

        foreach ($current as $index => $line) {
            $number = $index + 1;

            if (in_array($number, $removed, true)) {
                continue;
            }

            $lines[] = ['id' => $line->id, ...$this->patched($supplier, $line, $orders->get($line->po_line_id), $patches[$number] ?? [], $index)];
        }

        foreach ($this->resolveLines($supplier, $input['add_lines']) as $added) {
            $lines[] = $added;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Kiriman perlu minimal satu baris. Untuk membatalkan seluruh draft, minta pengguna menghapusnya di ERP.']);
        }

        return $lines;
    }

    /**
     * Memeriksa batas total baris sebelum baris baru diurai atau ditulis.
     *
     * @throws ValidationException
     */
    private function assertWithinLineLimit(int $existing, int $removed, int $added): void
    {
        $result = $existing - $removed + $added;

        if ($result > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => "Draft ini sudah punya {$existing} baris; dengan {$added} baris ditambah dan {$removed} dihapus jadi {$result}, melebihi batas ".self::MAX_LINES.' baris per kiriman. Kurangi add_lines, hapus baris lewat remove_line_nos, atau pecah menjadi beberapa draft kiriman.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function requirePosition(int $count, int $number): void
    {
        if ($number < 1 || $number > $count) {
            throw ValidationException::withMessages(['lines' => "Draft tidak punya baris nomor {$number}. Jumlah baris sekarang {$count} (nomor 1 sampai {$count})."]);
        }
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array{po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}
     */
    private function patched(mixed $supplier, mixed $line, object $order, array $patch, int $index): array
    {
        $kg = filled($patch['packing_list_kg'] ?? null) ? (float) $patch['packing_list_kg'] : (float) $line->packing_list_kg;
        $pieces = array_key_exists('pieces', $patch) ? (filled($patch['pieces']) ? (int) $patch['pieces'] : null) : $line->pieces;
        $changesOrderLine = filled($patch['contract_no'] ?? null) || filled($patch['po_line_no'] ?? null) || filled($patch['division'] ?? null) || filled($patch['material'] ?? null);

        if ($changesOrderLine) {
            $resolved = $this->resolveLine($supplier, [
                'contract_no' => $patch['contract_no'] ?? $order->contract_no,
                'line_no' => $patch['po_line_no'] ?? null,
                'division' => $patch['division'] ?? null,
                'material' => $patch['material'] ?? null,
                'warehouse' => $patch['warehouse'] ?? null,
                'packing_list_kg' => $kg,
                'pieces' => $pieces,
            ], $index);

            return $resolved;
        }

        return [
            'po_line_id' => (int) $line->po_line_id,
            'warehouse_id' => $this->warehouseId($patch['warehouse'] ?? null, (int) $line->warehouse_id, $index + 1),
            'packing_list_kg' => $kg,
            'pieces' => $pieces,
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'doc_no' => $schema->string()->description('Nomor draft kiriman, contoh "DRAFT-AB12CD34", dari hasil create_shipment_draft.')->required(),
            'shipment_ref' => $schema->string()->description('Referensi kiriman baru. Hanya bila berubah.'),
            'container_no' => $schema->string()->description('Nomor kontainer. String kosong untuk mengosongkan.'),
            'vessel_name' => $schema->string()->description('Nama kapal (vessel). String kosong untuk mengosongkan.'),
            'bl_no' => $schema->string()->description('Nomor B/L. String kosong untuk mengosongkan.'),
            'customs_aju_no' => $schema->string()->description('Nomor aju bea cukai. String kosong untuk mengosongkan.'),
            'doc_date' => $schema->string()->description('Tanggal dokumen YYYY-MM-DD. Hanya bila berubah.'),
            'etd_date' => $schema->string()->description('ETD YYYY-MM-DD. String kosong untuk mengosongkan.'),
            'eta_date' => $schema->string()->description('ETA YYYY-MM-DD. String kosong untuk mengosongkan.'),
            'arrival_date' => $schema->string()->description('Tanggal tiba sebenarnya YYYY-MM-DD. String kosong untuk mengosongkan.'),
            'notes' => $schema->string()->description('Catatan baru (menggantikan yang lama). Penanda "Draft dibuat lewat Claude" tetap dipertahankan.'),
            'update_lines' => $schema->array()->items($schema->object([
                'line_no' => $schema->integer()->description('Nomor urut baris di draft (1, 2, ...) yang diubah.')->required(),
                'contract_no' => $schema->string()->description('Pindahkan baris ke kontrak PO lain.'),
                'po_line_no' => $schema->integer()->description('Nomor baris PO bila perlu membedakan.'),
                'division' => $schema->string()->description('Divisi PO bila perlu membedakan.'),
                'material' => $schema->string()->description('Ukuran atau kode bahan PO yang dipilih, contoh "0,50 x 460 soft".'),
                'warehouse' => $schema->string()->description('Gudang tujuan: AA, A3, A3-MKD, BLG.'),
                'packing_list_kg' => $schema->number()->description('Berat packing list dalam kg.'),
                'pieces' => $schema->integer()->description('Jumlah lembar. Kirim null untuk mengosongkan.')->nullable(),
            ]))->description('Ubah baris yang sudah ada. Isi hanya kolom yang berubah.'),
            'add_lines' => $schema->array()->items($schema->object([
                'contract_no' => $schema->string()->description('Nomor kontrak PO.')->required(),
                'material' => $schema->string()->description('Ukuran atau kode bahan. Wajib bila kontrak punya beberapa bahan.'),
                'line_no' => $schema->integer()->description('Nomor baris PO bila perlu membedakan.'),
                'division' => $schema->string()->description('Divisi PO bila perlu membedakan.'),
                'warehouse' => $schema->string()->description('Gudang tujuan bila berbeda dari gudang divisi PO.'),
                'packing_list_kg' => $schema->number()->description('Berat packing list dalam kg.')->required(),
                'pieces' => $schema->integer()->description('Jumlah lembar, opsional.'),
            ]))->description('Tambah baris baru di akhir.'),
            'remove_line_nos' => $schema->array()->items($schema->integer())->description('Nomor urut baris yang dihapus.'),
        ];
    }
}
