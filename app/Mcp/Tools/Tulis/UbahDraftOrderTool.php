<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Concerns\ResolvesPurchaseOrderLines;
use App\Mcp\Tools\GudangTool;
use App\Models\PurchaseOrderLine;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Support\Fmt;
use App\Support\StockException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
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

#[Name('update_purchase_order_draft')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[Description('Mengubah DRAFT order (PO) yang dibuat lewat create_purchase_order_draft, untuk memperbaiki hasil baca dokumen. Hanya super user dan administrator. Hanya untuk draft yang belum pernah disimpan manusia di ERP; dokumen final atau draft yang sudah diubah manusia ditolak. Kirim hanya isian yang berubah: header (kosongkan dengan string kosong), update_lines (ubah baris tertentu lewat line_no), add_lines (tambah baris), remove_line_nos (hapus baris). Total baris draft maksimal 200 (dihitung setelah tambah dan hapus); add_lines, update_lines, dan remove_line_nos masing-masing maksimal 200 per panggilan. Tidak bisa mengganti supplier; untuk itu minta pengguna menghapus draft lalu buat ulang. Tidak bisa memfinalkan.')]
class UbahDraftOrderTool extends GudangTool
{
    use ResolvesPurchaseOrderLines;

    public const PERMISSION = 'mcp.write';

    private const MAX_LINES = 200;

    private const MAX_PER_HOUR = 200;

    private const HEADER_REQUIRED = ['contract_no', 'doc_date', 'currency'];

    private const HEADER_FIELDS = ['contract_no', 'order_seq', 'doc_date', 'etd_date', 'currency', 'payment_terms', 'lc_no', 'notes'];

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, PurchaseOrderDrafts $drafts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->can(self::PERMISSION) !== true) {
            return Response::error('update_purchase_order_draft hanya untuk super user dan administrator.');
        }

        $input = $this->validated($request);
        $limitKey = 'mcp-update-po:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' perubahan draft order per jam lewat Claude sudah tercapai. Ubah langsung di menu Order.');
        }

        try {
            $order = $drafts->findEditable($input['doc_no']);
            $header = $this->header($input);
            $lines = $this->finalLines($order->lines()->get(), $input);

            if ($header === [] && ! $this->touchesLines($input)) {
                return Response::error('Tidak ada perubahan yang diminta. Kirim isian header atau update_lines, add_lines, remove_line_nos.');
            }

            RateLimiter::hit($limitKey, 3600);

            $result = $drafts->update($order, $header, $lines);
        } catch (StockException $exception) {
            return Response::error($exception->getMessage());
        }

        $order = $result['order']->load('lines.division', 'lines.material');
        $totalKg = (float) $order->lines->sum('ordered_kg');

        return Response::structured([
            'summary' => "Draft order {$order->doc_no} diubah: ".count($result['changes']).' perubahan. Sekarang '.$order->lines->count().' baris, '.Fmt::tons($totalKg / 1000).'. Belum difinalkan.',
            'status' => 'draft',
            'doc_no' => $order->doc_no,
            'url' => route('trx.orders.edit', ['document' => $order->id]),
            'contract_no' => $order->contract_no,
            'currency' => $order->currency,
            'changes' => $result['changes'],
            'total_ordered_kg' => round($totalKg, 3),
            'next_step' => 'Minta pengguna membuka draft di ERP (menu Order), mencocokkannya dengan dokumen sumber, lalu memfinalkan sendiri.',
            'warnings' => $result['warnings'],
            'lines' => $order->lines->map(fn ($line): array => [
                'line_no' => $line->line_no,
                'division' => $line->division->code,
                'material' => $line->material->display_name,
                'ordered_kg' => round((float) $line->ordered_kg, 3),
                'unit_price_per_ton' => $line->unit_price_per_ton === null ? null : (float) $line->unit_price_per_ton,
            ])->values()->all(),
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
                $value = $this->trimmed($all[$field]);
                $input[$field] = $field === 'currency' && $value !== null ? (mb_strtoupper($value) === 'RMB' ? 'CNY' : mb_strtoupper($value)) : $value;
            }
        }

        foreach (['update_lines', 'add_lines', 'remove_line_nos'] as $operation) {
            $input[$operation] = collect($all[$operation] ?? [])->values()->all();
        }

        $date = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];
        $line = [
            'division' => ['nullable', 'string', 'max:40'],
            'material' => ['nullable', 'string', 'max:60'],
            'ordered_kg' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'unit_price_per_ton' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];

        return Validator::make($input, [
            'doc_no' => ['required', 'string', 'max:30'],
            'contract_no' => ['sometimes', 'required', 'string', 'max:40'],
            'order_seq' => ['sometimes', 'nullable', 'string', 'max:10'],
            'doc_date' => ['sometimes', 'required', ...array_slice($date, 1)],
            'etd_date' => ['sometimes', ...$date],
            'currency' => ['sometimes', 'required', 'in:USD,CNY,IDR'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:80'],
            'lc_no' => ['sometimes', 'nullable', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:800'],
            'update_lines' => ['array', 'max:'.self::MAX_LINES],
            'update_lines.*' => ['array'],
            'update_lines.*.line_no' => ['required', 'integer', 'min:1'],
            'add_lines' => ['array', 'max:'.self::MAX_LINES],
            'add_lines.*' => ['array'],
            'add_lines.*.division' => ['required', 'string', 'max:40'],
            'add_lines.*.material' => ['required', 'string', 'max:60'],
            'add_lines.*.ordered_kg' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'add_lines.*.unit_price_per_ton' => $line['unit_price_per_ton'],
            'remove_line_nos' => ['array', 'max:'.self::MAX_LINES],
            'remove_line_nos.*' => ['integer', 'min:1'],
            ...collect($line)->mapWithKeys(fn (array $rules, string $name): array => ["update_lines.*.{$name}" => $rules])->all(),
        ], [
            'add_lines.max' => 'add_lines maksimal '.self::MAX_LINES.' baris per panggilan. Bagi menjadi beberapa panggilan update_purchase_order_draft.',
            'update_lines.max' => 'update_lines maksimal '.self::MAX_LINES.' baris per panggilan. Bagi menjadi beberapa panggilan update_purchase_order_draft.',
            'remove_line_nos.max' => 'remove_line_nos maksimal '.self::MAX_LINES.' nomor baris per panggilan.',
            'doc_no.required' => 'Nomor draft wajib diisi (dari hasil create_purchase_order_draft).',
            'contract_no.required' => 'Nomor kontrak tidak boleh dikosongkan.',
            'doc_date.required' => 'Tanggal order tidak boleh dikosongkan.',
            'currency.required' => 'Mata uang tidak boleh dikosongkan.',
            'currency.in' => 'Mata uang harus USD, CNY (RMB), atau IDR.',
            'update_lines.*.line_no.required' => 'Setiap update_lines wajib menyebut line_no.',
            'add_lines.*.division.required' => 'Setiap baris baru wajib punya divisi pemesan.',
            'add_lines.*.material.required' => 'Setiap baris baru wajib punya bahan.',
            'add_lines.*.ordered_kg.required' => 'Setiap baris baru wajib punya jumlah dipesan (kg).',
            'update_lines.*.ordered_kg.gt' => 'Jumlah dipesan harus lebih dari 0 kg.',
            'add_lines.*.ordered_kg.gt' => 'Jumlah dipesan harus lebih dari 0 kg.',
            'update_lines.*.unit_price_per_ton.min' => 'Harga per ton tidak boleh negatif.',
            'add_lines.*.unit_price_per_ton.min' => 'Harga per ton tidak boleh negatif.',
            'doc_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
            'etd_date.date_format' => 'Tanggal harus berformat YYYY-MM-DD.',
        ])->validate();
    }

    /**
     * Kolom header yang berubah, dengan catatan Claude dipertahankan.
     *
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
     * @param  array<string, mixed>  $input
     */
    private function touchesLines(array $input): bool
    {
        return $input['update_lines'] !== [] || $input['add_lines'] !== [] || $input['remove_line_nos'] !== [];
    }

    /**
     * Keadaan akhir semua baris: baris lama (dengan perubahan), tanpa yang dihapus, ditambah baris baru.
     *
     * @param  Collection<int, PurchaseOrderLine>  $current
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function finalLines($current, array $input): array
    {
        $byNumber = $current->keyBy('line_no');
        $removed = array_map('intval', $input['remove_line_nos']);

        foreach ($removed as $number) {
            $this->requireLine($byNumber, $number);
        }

        $patches = [];

        foreach ($input['update_lines'] as $patch) {
            $number = (int) $patch['line_no'];
            $this->requireLine($byNumber, $number);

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

        foreach ($current as $line) {
            if (in_array($line->line_no, $removed, true)) {
                continue;
            }

            $lines[] = $this->patched($line, $patches[$line->line_no] ?? []);
        }

        foreach ($this->resolveLines($input['add_lines']) as $added) {
            $lines[] = $added;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Order perlu minimal satu baris. Untuk membatalkan seluruh draft, minta pengguna menghapusnya di ERP.']);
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
            throw ValidationException::withMessages(['lines' => "Draft ini sudah punya {$existing} baris; dengan {$added} baris ditambah dan {$removed} dihapus jadi {$result}, melebihi batas ".self::MAX_LINES.' baris per order. Kurangi add_lines, hapus baris lewat remove_line_nos, atau pecah kontrak menjadi beberapa draft.']);
        }
    }

    /**
     * @param  Collection<int, PurchaseOrderLine>  $byNumber
     *
     * @throws ValidationException
     */
    private function requireLine($byNumber, int $number): void
    {
        if (! $byNumber->has($number)) {
            throw ValidationException::withMessages(['lines' => "Draft tidak punya baris dengan line_no {$number}. Nomor yang ada: ".$byNumber->keys()->implode(', ').'.']);
        }
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    private function patched(PurchaseOrderLine $line, array $patch): array
    {
        $number = $line->line_no;
        $division = filled($patch['division'] ?? null) ? $this->resolveDivision((string) $patch['division'], $number - 1)['id'] : $line->division_id;
        $material = filled($patch['material'] ?? null) ? $this->resolveMaterialLine((string) $patch['material'], $number)['id'] : $line->material_id;

        $price = $line->unit_price_per_ton === null ? null : (float) $line->unit_price_per_ton;

        if (array_key_exists('unit_price_per_ton', $patch)) {
            $price = filled($patch['unit_price_per_ton']) ? (float) $patch['unit_price_per_ton'] : null;
        }

        return [
            'id' => $line->id,
            'line_no' => $line->line_no,
            'division_id' => $division,
            'material_id' => $material,
            'ordered_kg' => filled($patch['ordered_kg'] ?? null) ? (float) $patch['ordered_kg'] : (float) $line->ordered_kg,
            'unit_price_per_ton' => $price,
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $lineFields = fn (): array => [
            'division' => $schema->string()->description('Divisi pemesan: AA-LOCAL, AA-YAPAN, AIII, A3-MKD, dan seterusnya.'),
            'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460 soft".'),
            'ordered_kg' => $schema->number()->description('Jumlah dipesan dalam kg.'),
            'unit_price_per_ton' => $schema->number()->description('Harga per ton dalam mata uang PO.')->nullable(),
        ];

        return [
            'doc_no' => $schema->string()->description('Nomor draft order, contoh "DRAFT-AB12CD34", dari hasil create_purchase_order_draft.')->required(),
            'contract_no' => $schema->string()->description('Nomor kontrak baru. Hanya bila berubah.'),
            'order_seq' => $schema->string()->description('Urutan order, hanya label header (tidak membedakan kontrak). String kosong untuk mengosongkan.'),
            'doc_date' => $schema->string()->description('Tanggal order YYYY-MM-DD. Hanya bila berubah.'),
            'etd_date' => $schema->string()->description('ETD YYYY-MM-DD. String kosong untuk mengosongkan.'),
            'currency' => $schema->string()->description('USD, CNY (atau RMB), atau IDR. Hanya bila berubah.'),
            'payment_terms' => $schema->string()->description('Termin pembayaran. String kosong untuk mengosongkan.'),
            'lc_no' => $schema->string()->description('Nomor L/C. String kosong untuk mengosongkan.'),
            'notes' => $schema->string()->description('Catatan baru (menggantikan yang lama). Penanda "Draft dibuat lewat Claude" tetap dipertahankan.'),
            'update_lines' => $schema->array()->items($schema->object([
                'line_no' => $schema->integer()->description('Nomor baris di draft yang diubah.')->required(),
                ...$lineFields(),
            ]))->description('Ubah baris yang sudah ada. Isi hanya kolom yang berubah. Untuk mengosongkan harga, kirim unit_price_per_ton null.'),
            'add_lines' => $schema->array()->items($schema->object([
                'division' => $schema->string()->description('Divisi pemesan.')->required(),
                'material' => $schema->string()->description('Ukuran atau kode bahan.')->required(),
                'ordered_kg' => $schema->number()->description('Jumlah dipesan dalam kg.')->required(),
                'unit_price_per_ton' => $schema->number()->description('Harga per ton, opsional.'),
            ]))->description('Tambah baris baru di akhir. Total baris draft setelah ditambah maksimal 200.'),
            'remove_line_nos' => $schema->array()->items($schema->integer())->description('Nomor baris yang dihapus.'),
        ];
    }
}
