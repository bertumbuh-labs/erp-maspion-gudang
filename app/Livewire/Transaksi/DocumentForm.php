<?php

namespace App\Livewire\Transaksi;

use App\Enums\DocumentStatus;
use App\Enums\WeightUnit;
use App\Livewire\Concerns\HandlesWeightUnit;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Stock\PeriodLock;
use App\Services\Stock\StockPoster;
use App\Support\FieldRules;
use App\Support\StockException;
use App\Support\WarehouseAccess;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Dasar halaman dokumen transaksi (docs 04 bagian 13): header, baris, simpan draft, finalisasi,
 * edit dokumen final, batal, dan hapus draft. Setiap jenis dokumen hanya mendeklarasikan
 * kolom header dan barisnya; aturan bisnis ada di StockPoster dan OrderDocuments.
 *
 * Spesifikasi kolom: name, label, type (text, number, date, select, textarea, material),
 * rules (array atau Closure menerima header), options (array atau Closure), step, hint,
 * default (nilai simpan bila kosong), visible (Closure menerima header), lockedWhenSaved, live.
 * Tanda wajib diisi (bintang merah) dibaca otomatis dari `rules`.
 *
 * Kolom berat (type number, nama berakhiran `_kg`) disimpan di database dalam kg, tetapi isiannya
 * di layar mengikuti satuan pilihan user (kg atau ton). Label "(kg)" ikut berganti, batas `max`
 * ikut diskalakan, dan nilai diubah ke kg hanya saat disimpan.
 *
 * @phpstan-type Field array{name: string, label: string, type?: string, rules?: list<mixed>, options?: array<int|string, string>|Closure, step?: string, hint?: string, visible?: Closure, lockedWhenSaved?: bool}
 */
#[Layout('layouts.app')]
abstract class DocumentForm extends Component
{
    use HandlesWeightUnit;

    #[Locked]
    public ?int $documentId = null;

    #[Locked]
    public string $status = 'draft';

    /** @var array<string, mixed> */
    public array $header = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /** Alasan membatalkan dokumen final. */
    public string $reason = '';

    /** Alasan finalisasi yang membuat stok minus (hanya super user). */
    public string $negativeReason = '';

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function title(): string;

    /** Awalan nama route, misalnya `trx.receipts`. */
    abstract protected function routePrefix(): string;

    /** @return list<array<string, mixed>> */
    abstract protected function headerFields(): array;

    /** @return list<array<string, mixed>> */
    abstract protected function lineFields(): array;

    /** @return array<string, mixed> */
    abstract protected function defaultHeader(): array;

    /** @return array<string, mixed> */
    protected function defaultLine(): array
    {
        return [];
    }

    /** Nama kolom berat bila berat bisa diusulkan dari jumlah lembar. */
    protected function weightField(): ?string
    {
        return null;
    }

    /** Teks keterangan per baris (stok tersedia, selisih packing list, dan sebagainya). */
    protected function lineInfo(array $line, int $index): ?string
    {
        return null;
    }

    protected function hasLineInfo(): bool
    {
        return false;
    }

    /** Nama view tambahan di bawah baris (misalnya tutup sisa order), atau null. */
    protected function extraView(): ?string
    {
        return null;
    }

    /** @return array<string, mixed> */
    protected function extraData(): array
    {
        return [];
    }

    protected function headerChanged(string $field): void {}

    protected function lineChanged(int $index, string $field): void {}

    /** Pemeriksaan tambahan sebelum menyimpan, dilempar sebagai StockException. */
    protected function assertSavable(): void {}

    protected function accessWarehouseIdFromHeader(): ?int
    {
        $id = $this->header['warehouse_id'] ?? null;

        return blank($id) ? null : (int) $id;
    }

    /** @return list<int> */
    protected function warehouseIdsFromHeader(): array
    {
        $id = $this->accessWarehouseIdFromHeader();

        return $id === null ? [] : [$id];
    }

    protected function canPostPermission(): string
    {
        return 'trx.post';
    }

    public function mount(?int $document = null): void
    {
        $user = auth()->user();

        abort_unless($user?->can('trx.view'), 403);

        if ($document === null) {
            abort_unless($user->can('trx.create'), 403);

            $this->header = [...$this->emptyHeader(), ...$this->defaultHeader()];
            $this->lines = [$this->blankLine()];

            return;
        }

        $this->documentId = $document;
        $this->loadDocument();
    }

    public function updatedHeader(mixed $value, string $key): void
    {
        $this->headerChanged($key);
    }

    public function updatedLines(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key, 2), 2, null);

        if (! ctype_digit((string) $index) || $field === null || ! isset($this->lines[(int) $index])) {
            return;
        }

        $index = (int) $index;
        $weight = $this->weightField();

        if ($weight !== null && $field === $weight) {
            $this->lines[$index]['_suggested'] = false;
        }

        if ($weight !== null && $field === 'pieces') {
            $this->suggestWeight($index, $weight);
        }

        $this->lineChanged($index, $field);
    }

    public function addLine(): void
    {
        abort_unless($this->canEdit(), 403);

        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        abort_unless($this->canEdit(), 403);

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function save(): void
    {
        $this->guard(function (): void {
            $document = $this->persist();

            $this->finish($document, 'Dokumen disimpan.');
        });
    }

    public function post(): void
    {
        $this->guard(function (): void {
            if ($this->documentId !== null && $this->status !== 'draft') {
                throw new StockException('Hanya dokumen draft yang bisa difinalkan.');
            }

            abort_unless($this->canPost(), 403);

            $document = $this->persist();
            $user = auth()->user();

            try {
                if ($document::documentType()->isStockDocument()) {
                    app(StockPoster::class)->post($document, $user, trim($this->negativeReason) ?: null);
                } else {
                    app(OrderDocuments::class)->post($document, $user);
                }
            } catch (StockException $exception) {
                if ($this->documentId === null) {
                    session()->flash('status', 'Draft tersimpan, tetapi belum final: '.$exception->getMessage());
                    $this->redirectRoute($this->routePrefix().'.edit', ['document' => $document->getKey()]);

                    return;
                }

                throw $exception;
            }

            $this->finish($document, 'Dokumen difinalkan dengan nomor '.$document->doc_no.'.');
        });
    }

    public function void(): void
    {
        $this->guard(function (): void {
            $document = $this->existing();
            $user = auth()->user();

            abort_unless($user->can('trx.void'), 403);

            if ($document::documentType()->isStockDocument()) {
                app(StockPoster::class)->void($document, $user, trim($this->reason), trim($this->negativeReason) !== '');
            } else {
                app(OrderDocuments::class)->void($document, $user, trim($this->reason));
            }

            $this->reason = '';
            $this->finish($document, 'Dokumen dibatalkan.');
        });
    }

    public function discard(): void
    {
        $this->guard(function (): void {
            $document = $this->existing();

            abort_unless($this->canEdit(), 403);

            if (! $document->isDraft()) {
                throw new StockException('Hanya draft yang bisa dihapus. Dokumen final dibatalkan, bukan dihapus.');
            }

            $this->assertWriteAccess($document);

            DB::transaction(fn () => $document->delete());

            session()->flash('status', 'Draft dihapus.');
            $this->redirectRoute($this->routePrefix().'.index');
        });
    }

    public function render()
    {
        $headerFields = $this->visibleFields($this->headerFields(), $this->header);
        $lineFields = $this->visibleFields($this->lineFields(), $this->header);

        $info = [];

        if ($this->hasLineInfo()) {
            foreach ($this->lines as $index => $line) {
                $info[$index] = $this->lineInfo($line, $index);
            }
        }

        return view('livewire.transaksi.document-form', [
            'title' => $this->title(),
            'prefix' => $this->routePrefix(),
            'headerFields' => $this->withOptions($headerFields),
            'lineFields' => $this->withOptions($lineFields),
            'lineInfos' => $info,
            'showLineInfo' => $this->hasLineInfo(),
            'document' => $this->documentId ? $this->modelClass()::with('poster', 'voider')->find($this->documentId) : null,
            'canEdit' => $this->canEdit(),
            'canPost' => $this->canPost(),
            'canVoid' => auth()->user()->can('trx.void'),
            'isStockDocument' => $this->isStockDocument(),
            'extraView' => $this->extraView(),
            'extra' => $this->extraData(),
            'exportLinks' => $this->exportLinks(),
        ])->title($this->title());
    }

    /**
     * Tautan unduh untuk dokumen final, misalnya PDF dan Excel order untuk supplier.
     *
     * @return list<array{label: string, url: string, icon: string}>
     */
    protected function exportLinks(): array
    {
        return [];
    }

    protected function isStockDocument(): bool
    {
        return $this->modelClass()::documentType()->isStockDocument();
    }

    protected function canEdit(): bool
    {
        $user = auth()->user();

        if ($this->documentId === null) {
            return $user->can('trx.create');
        }

        $status = DocumentStatus::from($this->status);

        if ($status === DocumentStatus::Void || ! $user->can('trx.update')) {
            return false;
        }

        if ($status === DocumentStatus::Posted && ! $user->can($this->canPostPermission())) {
            return false;
        }

        $document = $this->modelClass()::find($this->documentId);

        return $document !== null && WarehouseAccess::canWrite($user, $document->accessWarehouseId());
    }

    protected function canPost(): bool
    {
        $user = auth()->user();

        return $user->can($this->canPostPermission()) && ($this->documentId === null || $this->status === 'draft');
    }

    /**
     * Simpan header dan baris. Dokumen final yang mengubah stok dibuat ulang lewat jurnal pembalik.
     */
    protected function persist(): Model
    {
        abort_unless($this->canEdit(), 403);

        $this->validate($this->validationRules(), $this->validationMessages(), $this->validationAttributes());
        $this->assertSavable();

        $user = auth()->user();
        $class = $this->modelClass();
        $document = $this->documentId ? $class::findOrFail($this->documentId) : null;

        if ($document !== null) {
            $this->assertWriteAccess($document);
        }

        if ($this->isStockDocument()) {
            WarehouseAccess::assertCanWrite($user, $this->accessWarehouseIdFromHeader());

            if ($document === null || $document->isDraft()) {
                app(PeriodLock::class)->assertOpen($this->warehouseIdsFromHeader(), $this->headerDate());
            }
        }

        if ($document?->isPosted() && $this->isStockDocument()) {
            app(StockPoster::class)->repost($document, $user, fn (Model $locked) => $this->write($locked), trim($this->negativeReason) ?: null);

            return $document;
        }

        return DB::transaction(fn () => $this->write($document ?? new $class));
    }

    protected function write(Model $document): Model
    {
        // Draft buatan Claude yang disimpan manusia tidak lagi boleh diubah lewat tool MCP.
        if ($document->exists && $document->getAttribute('mcp_draft') === true) {
            $document->setAttribute('mcp_draft', false);
        }

        $document->fill($this->headerAttributes())->save();
        $this->syncLines($document);

        return $document;
    }

    private function syncLines(Model $document): void
    {
        $existing = $document->lines()->get()->keyBy('id');
        $keep = [];

        foreach ($this->lines as $line) {
            $attributes = $this->lineAttributes($line);
            $id = $line['id'] ?? null;

            if ($id !== null && $existing->has($id)) {
                $existing[$id]->fill($attributes)->save();
                $keep[] = $id;

                continue;
            }

            $keep[] = $document->lines()->create($attributes)->getKey();
        }

        $existing->except($keep)->each(fn (Model $line) => $line->delete());
    }

    /** @return array<string, mixed> */
    private function headerAttributes(): array
    {
        $attributes = [];

        foreach ($this->headerFields() as $field) {
            $visible = $this->isVisible($field, $this->header);
            $attributes[$field['name']] = $visible ? $this->databaseValue($this->header[$field['name']] ?? null, $field) : null;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function lineAttributes(array $line): array
    {
        $attributes = [];

        foreach ($this->lineFields() as $field) {
            $visible = $this->isVisible($field, $this->header);
            $attributes[$field['name']] = $visible ? $this->databaseValue($line[$field['name']] ?? null, $field) : null;
        }

        return $attributes;
    }

    /** @param  array<string, mixed>  $field */
    private function databaseValue(mixed $value, array $field): mixed
    {
        $value = is_string($value) ? trim($value) : $value;

        if ($value === '' || $value === null) {
            return $field['default'] ?? null;
        }

        return $this->isWeightField($field) ? $this->unit()->inputToKg((string) $value) : $value;
    }

    private function finish(Model $document, string $message): void
    {
        if ($this->documentId === null) {
            session()->flash('status', $message);
            $this->redirectRoute($this->routePrefix().'.edit', ['document' => $document->getKey()]);

            return;
        }

        $this->loadDocument();
        $this->dispatch('toast', message: $message);
    }

    protected function loadDocument(): void
    {
        $document = $this->existing();

        $this->status = $document->status->value;
        $this->header = [];

        foreach ($this->headerFields() as $field) {
            $this->header[$field['name']] = $this->inputValue($document->{$field['name']}, $field);
        }

        $this->lines = $document->lines()->orderBy('id')->get()->map(function (Model $line): array {
            $row = ['id' => $line->getKey(), '_key' => (string) Str::uuid(), '_suggested' => false];

            foreach ($this->lineFields() as $field) {
                $row[$field['name']] = $this->inputValue($line->{$field['name']}, $field);
            }

            return $row;
        })->all();
    }

    private function existing(): Model
    {
        return $this->modelClass()::findOrFail($this->documentId);
    }

    private function assertWriteAccess(Model $document): void
    {
        if ($this->isStockDocument()) {
            WarehouseAccess::assertCanWrite(auth()->user(), $document->accessWarehouseId());
        }
    }

    /** @param  array<string, mixed>  $field */
    private function inputValue(mixed $value, array $field): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        $text = (string) $value;

        if ($this->isWeightField($field)) {
            return $this->unit()->inputFromKg($text);
        }

        if (($field['type'] ?? 'text') === 'number' && str_contains($text, '.')) {
            return rtrim(rtrim($text, '0'), '.');
        }

        return $text;
    }

    /** @return array<string, mixed> */
    private function emptyHeader(): array
    {
        return array_fill_keys(array_column($this->headerFields(), 'name'), '');
    }

    /** @return array<string, mixed> */
    protected function blankLine(): array
    {
        return [
            ...array_fill_keys(array_column($this->lineFields(), 'name'), ''),
            ...$this->defaultLine(),
            'id' => null,
            '_key' => (string) Str::uuid(),
            '_suggested' => false,
        ];
    }

    private function suggestWeight(int $index, string $weight): void
    {
        $line = $this->lines[$index];
        $pieces = (int) ($line['pieces'] ?? 0);

        if ($pieces <= 0 || filled($line[$weight] ?? null) || blank($line['material_id'] ?? null)) {
            return;
        }

        $perPiece = (float) Material::query()->whereKey((int) $line['material_id'])->value('weight_per_piece_kg');

        if ($perPiece > 0) {
            $this->lines[$index][$weight] = $this->unit()->inputFromKg((string) round($pieces * $perPiece, 3));
            $this->lines[$index]['_suggested'] = true;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $header
     * @return list<array<string, mixed>>
     */
    private function visibleFields(array $fields, array $header): array
    {
        return array_values(array_filter($fields, fn (array $field) => $this->isVisible($field, $header)));
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $header
     */
    private function isVisible(array $field, array $header): bool
    {
        return ! isset($field['visible']) || (bool) $field['visible']($header);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function withOptions(array $fields): array
    {
        return array_map(function (array $field): array {
            if (isset($field['options']) && $field['options'] instanceof Closure) {
                $field['options'] = ($field['options'])($this);
            }

            $field['label'] = $this->fieldLabel($field);
            $field['required'] = FieldRules::isRequired($this->fieldRules($field));

            return $field;
        }, $fields);
    }

    /** @return array<string, list<mixed>> */
    protected function validationRules(): array
    {
        $rules = [];

        foreach ($this->headerFields() as $field) {
            $rules['header.'.$field['name']] = $this->fieldRules($field);
        }

        $rules['lines'] = ['required', 'array', 'min:1'];

        foreach ($this->lineFields() as $field) {
            $rules['lines.*.'.$field['name']] = $this->fieldRules($field);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<mixed>
     */
    private function fieldRules(array $field): array
    {
        if (! $this->isVisible($field, $this->header)) {
            return ['nullable'];
        }

        $rules = $field['rules'] ?? ['nullable'];
        $rules = $rules instanceof Closure ? $rules($this->header) : $rules;

        return $this->isWeightField($field) ? $this->scaleWeightRules($rules) : $rules;
    }

    /**
     * Batas `max` dan `min` ditulis dalam kg. Bila isian memakai ton, batasnya ikut dibagi 1.000.
     *
     * @param  list<mixed>  $rules
     * @return list<mixed>
     */
    private function scaleWeightRules(array $rules): array
    {
        if (! $this->unit()->isTon()) {
            return $rules;
        }

        return array_map(function (mixed $rule): mixed {
            if (is_string($rule) && preg_match('/^(max|min):(\d+(?:\.\d+)?)$/', $rule, $match) === 1) {
                return $match[1].':'.$this->unit()->fromKg((float) $match[2]);
            }

            return $rule;
        }, $rules);
    }

    /** @param  array<string, mixed>  $field */
    protected function isWeightField(array $field): bool
    {
        return ($field['type'] ?? 'text') === 'number' && str_ends_with((string) $field['name'], '_kg');
    }

    /** @param  array<string, mixed>  $field */
    private function fieldLabel(array $field): string
    {
        return $this->isWeightField($field) ? $this->unit()->relabel($field['label']) : $field['label'];
    }

    /** Isi kolom berat di satuan layar menjadi kg untuk perhitungan di server. */
    protected function kgFromInput(mixed $value): float
    {
        return $this->unit()->toKg((float) $value);
    }

    protected function convertWeightInputs(WeightUnit $from, WeightUnit $to): void
    {
        $convert = function (array $fields, array $values) use ($from, $to): array {
            foreach ($fields as $field) {
                $name = $field['name'];

                if ($this->isWeightField($field) && is_string($values[$name] ?? null)) {
                    $values[$name] = $from->convertInputTo($to, $values[$name]);
                }
            }

            return $values;
        };

        $this->header = $convert($this->headerFields(), $this->header);
        $this->lines = array_map(fn (array $line) => $convert($this->lineFields(), $line), $this->lines);
    }

    /** @return array<string, string> */
    protected function validationMessages(): array
    {
        return [
            'lines.required' => 'Tambahkan minimal satu baris.',
            'lines.min' => 'Tambahkan minimal satu baris.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        $attributes = [];

        foreach ($this->headerFields() as $field) {
            $attributes['header.'.$field['name']] = Str::lower($this->fieldLabel($field));
        }

        foreach ($this->lineFields() as $field) {
            $attributes['lines.*.'.$field['name']] = Str::lower($this->fieldLabel($field));
        }

        return $attributes;
    }

    protected function headerDate(): Carbon
    {
        return Carbon::parse($this->header['doc_date']);
    }

    /**
     * Jalankan aksi dan ubah pelanggaran aturan menjadi toast, bukan halaman galat.
     */
    protected function guard(Closure $callback): void
    {
        try {
            $callback();
        } catch (StockException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), kind: 'error');
        } catch (QueryException $exception) {
            $state = $exception->errorInfo[0] ?? null;

            if ($state === '23503') {
                $this->dispatch('toast', message: 'Data ini dipakai dokumen lain, sehingga tidak bisa dihapus atau diubah.', kind: 'error');

                return;
            }

            if ($state === '23505') {
                $this->dispatch('toast', message: 'Data yang sama sudah ada. Periksa nomor atau referensinya.', kind: 'error');

                return;
            }

            throw $exception;
        }
    }

    /**
     * Gudang yang boleh ditulis user, ditambah gudang yang sedang terpilih.
     *
     * @return array<int, string>
     */
    protected function warehouseOptions(?int $alsoInclude = null, bool $writableOnly = true): array
    {
        $user = auth()->user();

        return Warehouse::query()->active()->orderBy('code')->get(['id', 'code', 'name'])
            ->filter(fn (Warehouse $warehouse) => ! $writableOnly
                || $warehouse->id === $alsoInclude
                || WarehouseAccess::canWrite($user, $warehouse->id))
            ->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => $warehouse->code.' · '.$warehouse->name])
            ->all();
    }

    /** Gudang bawaan: gudang user bila ia terikat satu gudang. */
    protected function defaultWarehouseId(): string
    {
        return (string) (auth()->user()->warehouse_id ?? '');
    }

    protected function isPurchaseOrder(): bool
    {
        return $this->modelClass() === PurchaseOrder::class;
    }

    protected function isShipment(): bool
    {
        return $this->modelClass() === Shipment::class;
    }

    /** @return array<int, string> */
    protected function supplierOptions(): array
    {
        return Supplier::query()->active()->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Supplier $supplier) => [$supplier->id => $supplier->code.' · '.$supplier->name])
            ->all();
    }

    /** @return array<int, string> */
    protected function divisionOptions(?int $warehouseId = null): array
    {
        return Division::query()->active()
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Division $division) => [$division->id => $division->code.' · '.$division->name])
            ->all();
    }

    protected function kg(float $value): string
    {
        return $this->unit()->formatWithSymbol($value, 3);
    }
}
