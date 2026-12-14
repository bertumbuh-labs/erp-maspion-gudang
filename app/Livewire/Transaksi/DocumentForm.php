<?php

namespace App\Livewire\Transaksi;

use App\Enums\DocumentStatus;
use App\Enums\WeightUnit;
use App\Livewire\Concerns\HandlesPieceWeights;
use App\Livewire\Concerns\HandlesWeightUnit;
use App\Livewire\Concerns\HoldsEditLock;
use App\Models\Division;
use App\Models\EditLock;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\EditLocks;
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
    use HandlesPieceWeights;
    use HandlesWeightUnit;
    use HoldsEditLock;

    #[Locked]
    public ?int $documentId = null;

    /**
     * Id baris tersimpan yang dihapus user di layar ini. Hanya baris ini yang dihapus saat simpan,
     * jadi baris yang ditambah user lain sesudah halaman dimuat tidak ikut terhapus.
     *
     * @var list<int>
     */
    #[Locked]
    public array $removedLineIds = [];

    #[Locked]
    public string $status = 'draft';

    /** @var array<string, mixed> */
    public array $header = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /**
     * True bila halaman ini tadinya memegang kunci edit tetapi kini sudah lepas (diambil alih atau
     * halaman lama tidak aktif). Halaman tidak merebut kunci kembali sendiri supaya dua tab milik
     * user yang sama tidak saling merebut. Muat ulang halaman untuk mengedit lagi.
     */
    #[Locked]
    public bool $lockLost = false;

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

    /** Peringatan per baris yang tidak menghalangi penyimpanan (misalnya bahan di luar BOM), atau null. */
    protected function lineWarning(array $line, int $index): ?string
    {
        return null;
    }

    protected function hasLineInfo(): bool
    {
        return false;
    }

    /** Header hanya bisa diubah bila true. Dokumen yang header-nya terkunci tetap bisa disimpan barisnya. */
    protected function canEditHeader(): bool
    {
        return true;
    }

    /**
     * Id baris tersimpan yang terkunci untuk user ini (misalnya baris milik gudang lain).
     * Baris terkunci tidak diubah dan tidak dihapus oleh penyimpanan, apa pun yang dikirim browser.
     *
     * @return list<int>
     */
    protected function lockedLineIds(): array
    {
        return [];
    }

    /**
     * Keterangan (tooltip) tiap baris terkunci, kunci = id baris.
     *
     * @return array<int, string>
     */
    protected function lockedLineNotes(): array
    {
        return array_fill_keys($this->lockedLineIds(), 'Baris gudang lain, terkunci. Hanya bisa diubah user gudangnya');
    }

    /** Kalimat penjelasan di bawah tabel baris bila ada baris terkunci, atau null. */
    protected function lockedLinesFootnote(): ?string
    {
        return 'Baris bergembok milik gudang lain. Hanya user gudang itu, user tanpa gudang, atau Super User yang bisa mengubahnya.';
    }

    /** Tombol kunci atau buka kunci per baris tampil bila true. */
    protected function canToggleLineLock(): bool
    {
        return false;
    }

    /** Pemeriksaan sebelum draft dihapus, dilempar sebagai StockException. */
    protected function assertDiscardable(Model $document): void {}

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

        if ($this->hasEditPermission()) {
            $this->acquireEditLock($this->existing());
        }
    }

    /**
     * Denyut kunci edit (wire:poll). Pemegang kunci memperpanjangnya. Halaman yang menunggu karena
     * dokumen sedang diedit orang lain mengambil kunci begitu bebas, lalu memuat ulang isi dokumen
     * karena isinya mungkin sudah diubah pemegang sebelumnya.
     */
    public function keepEditLock(): void
    {
        if ($this->documentId === null || ! $this->hasEditPermission()) {
            $this->skipRender();

            return;
        }

        $document = $this->modelClass()::find($this->documentId);

        if ($document === null) {
            $this->skipRender();

            return;
        }

        if ($this->editLockTable !== null) {
            if ($this->editLocks()->renew($document, $this->editLockToken)) {
                $this->skipRender();

                return;
            }

            $this->editLockTable = null;
            $this->editLockId = null;
            $this->lockLost = true;
            $this->dispatch('toast', message: 'Kunci edit Anda sudah lepas. Muat ulang halaman untuk mengedit lagi.', kind: 'error');

            return;
        }

        if ($this->lockLost) {
            return;
        }

        if ($this->acquireEditLock($document) === null) {
            $this->loadDocument();
            $this->dispatch('toast', message: 'Dokumen selesai diedit orang lain dan kini bisa Anda edit. Isinya sudah dimuat ulang.');
        }
    }

    /**
     * Administrator dan Super User mengambil alih kunci dari pemegangnya. Perubahan yang belum
     * disimpan pemegang sebelumnya tidak ikut, jadi isi dokumen dimuat ulang dari database.
     */
    public function takeOverEditLock(): void
    {
        $this->guard(function (): void {
            abort_unless($this->documentId !== null && $this->hasEditPermission(), 403);

            $document = $this->existing();

            if ($this->editLockToken === '') {
                $this->editLockToken = Str::random(40);
            }

            $this->editLocks()->takeOver($document, auth()->user(), $this->editLockToken);

            $this->editLockTable = $document->getTable();
            $this->editLockId = (int) $document->getKey();
            $this->lockLost = false;
            $this->loadDocument();
            $this->dispatch('toast', message: 'Anda mengambil alih dokumen ini. Isinya dimuat ulang dari yang tersimpan.');
        });
    }

    public function updatedHeader(mixed $value, string $key): void
    {
        $this->headerChanged($key);

        $this->refreshHeaderWeightsAfterMaterialChange();
    }

    /**
     * Livewire mengirim $key kosong bila seluruh daftar baris (atau satu baris utuh) yang diganti,
     * bukan satu kolom. Dalam kasus itu tidak ada kolom yang bisa dipicu, jadi struktur barisnya
     * saja dirapikan supaya tabel tetap bisa ditampilkan dan disimpan.
     */
    public function updatedLines(mixed $value, ?string $key = null): void
    {
        [$index, $field] = array_pad(explode('.', (string) $key, 2), 2, null);

        if ($key === null || $field === null) {
            $this->normalizeLines();

            return;
        }

        if (! ctype_digit((string) $index) || ! isset($this->lines[(int) $index])) {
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

        $this->syncPiecesFromWeight($index, $field);

        $this->lineChanged($index, $field);

        $this->refreshWeightsAfterMaterialChange($index);
    }

    /**
     * Saat user memilih lembar, kolom berat sudah berisi jumlah lembar. Kolom "Lembar" terpisah
     * disembunyikan supaya tidak ada dua isian lembar. Nilainya tetap ikut tersimpan lewat syncPiecesFromWeight().
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function withoutDuplicatePiecesField(array $fields): array
    {
        if (! $this->unit()->isPieces() || ! collect($fields)->contains(fn (array $field) => $this->isWeightField($field))) {
            return $fields;
        }

        return array_values(array_filter($fields, fn (array $field) => $field['name'] !== 'pieces'));
    }

    /**
     * Saat berat diisi dalam lembar, kolom Lembar (bila form punya) ikut terisi dengan jumlah yang sama.
     */
    private function syncPiecesFromWeight(int $index, string $changed): void
    {
        $line = $this->lines[$index];
        $field = collect($this->lineFields())->firstWhere('name', $changed);

        if (
            $field === null
            || ! $this->isWeightField($field)
            || ! array_key_exists('pieces', $line)
            || ! $this->effectiveUnit($this->unit(), $field, $line, true)->isPieces()
            || ! ctype_digit(trim((string) $line[$changed]))
        ) {
            return;
        }

        $this->lines[$index]['pieces'] = (string) (int) trim((string) $line[$changed]);
    }

    public function addLine(): void
    {
        abort_unless($this->canEdit(), 403);

        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        abort_unless($this->canEdit(), 403);
        abort_if($this->isLineLocked($this->lines[$index] ?? []), 403);

        if (filled($this->lines[$index]['id'] ?? null)) {
            $this->removedLineIds[] = (int) $this->lines[$index]['id'];
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);

        // Pesan galat tersimpan per nomor urut baris, jadi ikut bergeser kalau tidak dibersihkan.
        $this->resetValidation();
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

            $this->assertNotLockedByOthers($document);

            if ($document::documentType()->isStockDocument()) {
                app(StockPoster::class)->void($document, $user, trim($this->reason), trim($this->negativeReason) !== '');
            } else {
                app(OrderDocuments::class)->void($document, $user, trim($this->reason));
            }

            $this->reason = '';
            $this->releaseEditLock();
            $this->finish($document, 'Dokumen dibatalkan.');
        });
    }

    public function discard(): void
    {
        $this->guard(function (): void {
            $document = $this->existing();

            abort_unless($this->hasEditPermission(), 403);
            $this->assertHoldsEditLock();

            if (! $document->isDraft()) {
                throw new StockException('Hanya draft yang bisa dihapus. Dokumen final dibatalkan, bukan dihapus.');
            }

            $this->assertWriteAccess($document);
            $this->assertDiscardable($document);

            DB::transaction(fn () => $document->delete());
            $this->releaseEditLock();

            session()->flash('status', 'Draft dihapus.');
            $this->redirectRoute($this->routePrefix().'.index');
        });
    }

    public function render()
    {
        $headerFields = $this->visibleFields($this->headerFields(), $this->header);
        $lineFields = $this->withoutDuplicatePiecesField($this->visibleFields($this->lineFields(), $this->header));
        $lineFields = array_values(array_filter($lineFields, fn (array $field): bool => ! ($field['hideInForm'] ?? false)));

        $info = [];
        $warnings = [];

        if ($this->hasLineInfo()) {
            foreach ($this->lines as $index => $line) {
                $info[$index] = $this->lineInfo($line, $index);
                $warnings[$index] = $this->lineWarning($line, $index);
            }
        }

        return view('livewire.transaksi.document-form', [
            'title' => $this->title(),
            'prefix' => $this->routePrefix(),
            'headerFields' => $this->withOptions($headerFields, false),
            'lineFields' => $this->withOptions($lineFields, true),
            'lineInfos' => $info,
            'lineWarnings' => $warnings,
            'headerEditable' => $this->canEditHeader(),
            'lockedLineIds' => $this->lockedLineIds(),
            'lockedLineNotes' => $this->lockedLineNotes(),
            'lockedLinesFootnote' => $this->lockedLinesFootnote(),
            'canToggleLineLock' => $this->canToggleLineLock(),
            'showLineInfo' => $this->hasLineInfo(),
            'document' => $this->documentId ? $this->modelClass()::with('poster', 'voider')->find($this->documentId) : null,
            'canEdit' => $this->canEdit(),
            'canPost' => $this->canPost(),
            'canVoid' => auth()->user()->can('trx.void'),
            'isStockDocument' => $this->isStockDocument(),
            'extraView' => $this->extraView(),
            'extra' => $this->extraData(),
            'exportLinks' => $this->exportLinks(),
            'editLockBlocker' => $this->currentEditLockBlocker(),
            'editLockPollSeconds' => $this->documentId !== null && $this->hasEditPermission() ? ($this->editLockTable !== null ? 30 : 10) : null,
            'canTakeOverEditLock' => EditLocks::canManage(auth()->user()),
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

    /**
     * Boleh mengubah dokumen ini menurut hak akses, status, dan gudangnya (belum memperhitungkan
     * apakah orang lain sedang mengedit).
     */
    protected function hasEditPermission(): bool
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

    /**
     * Boleh mengubah dokumen ini: punya hak akses dan memegang kunci edit. Dokumen yang sedang
     * diedit orang lain hanya bisa dilihat.
     */
    protected function canEdit(): bool
    {
        return $this->hasEditPermission() && ($this->documentId === null || $this->holdsEditLock());
    }

    /**
     * Pemegang kunci lain yang membuat halaman ini hanya-baca, atau null.
     */
    protected function currentEditLockBlocker(): ?EditLock
    {
        if ($this->documentId === null || $this->editLockTable !== null || ! $this->hasEditPermission()) {
            return null;
        }

        $document = $this->modelClass()::find($this->documentId);

        return $document === null ? null : $this->editLocks()->blockerFor($document, $this->editLockToken);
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
        abort_unless($this->hasEditPermission(), 403);

        if ($this->documentId !== null) {
            $this->assertHoldsEditLock();
        }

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

        if (! $document->exists || $this->canEditHeader()) {
            $document->fill($this->headerAttributes())->save();
        }

        $this->syncLines($document);

        return $document;
    }

    /** @param  array<string, mixed>  $line */
    protected function isLineLocked(array $line): bool
    {
        return filled($line['id'] ?? null) && in_array((int) $line['id'], $this->lockedLineIds(), true);
    }

    private function syncLines(Model $document): void
    {
        $existing = $document->lines()->get()->keyBy('id');
        $locked = $this->lockedLineIds();
        $keep = $locked;

        foreach ($this->lines as $line) {
            if ($this->isLineLocked($line)) {
                continue;
            }

            $attributes = $this->lineAttributes($line);
            $id = $line['id'] ?? null;

            if ($id !== null && $existing->has($id)) {
                $existing[$id]->fill($attributes)->save();
                $keep[] = $id;

                continue;
            }

            $keep[] = $document->lines()->create($attributes)->getKey();
        }

        $existing->only($this->removedLineIds)->except($keep)->each(fn (Model $line) => $line->delete());
    }

    /** @return array<string, mixed> */
    private function headerAttributes(): array
    {
        $attributes = [];

        foreach ($this->headerFields() as $field) {
            $visible = $this->isVisible($field, $this->header);
            $attributes[$field['name']] = $visible ? $this->databaseValue($this->header[$field['name']] ?? null, $field, $this->header, false) : null;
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
            $attributes[$field['name']] = $visible ? $this->databaseValue($line[$field['name']] ?? null, $field, $line, true) : null;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values  Header atau baris tempat isian ini berada.
     */
    private function databaseValue(mixed $value, array $field, array $values, bool $inLine): mixed
    {
        $value = is_string($value) ? trim($value) : $value;

        if ($value === '' || $value === null) {
            return $field['default'] ?? null;
        }

        return $this->isWeightField($field) ? $this->inputToKgFor((string) $value, $this->unit(), $field, $values, $inLine) : $value;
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

        if ($this->unit()->isPieces()) {
            $this->header = $this->convertWeightValues($this->header, $this->headerFields(), false, WeightUnit::Kg, WeightUnit::Pieces);
        }

        $this->lines = $document->lines()->orderBy('id')->get()->map(fn (Model $line): array => $this->lineRow($line))->all();
        $this->removedLineIds = [];
    }

    /**
     * Isian satu baris tersimpan untuk form, dalam satuan berat yang sedang dipilih.
     *
     * @return array<string, mixed>
     */
    protected function lineRow(Model $line): array
    {
        $row = ['id' => $line->getKey(), '_key' => (string) Str::uuid(), '_suggested' => false];

        foreach ($this->lineFields() as $field) {
            $row[$field['name']] = $this->inputValue($line->{$field['name']}, $field);
        }

        return $this->unit()->isPieces()
            ? $this->convertWeightValues($row, $this->lineFields(), true, WeightUnit::Kg, WeightUnit::Pieces)
            : $row;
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

    /**
     * Buang isi yang bukan baris, lengkapi kolom yang hilang, dan pastikan setiap baris punya _key.
     * Sisa baris tidak diubah isinya, supaya yang sudah diketik pengguna tidak hilang.
     */
    private function normalizeLines(): void
    {
        $rows = collect(is_array($this->lines) ? $this->lines : [])
            ->filter(fn (mixed $line) => is_array($line))
            ->map(function (array $line): array {
                $blank = $this->blankLine();

                return [...$blank, ...$line, '_key' => filled($line['_key'] ?? null) ? (string) $line['_key'] : $blank['_key']];
            })
            ->values()
            ->all();

        $this->lines = $rows === [] ? [$this->blankLine()] : $rows;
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

        if ($perPiece <= 0) {
            return;
        }

        if ($this->unit()->isPieces()) {
            $this->lines[$index][$weight] = (string) $pieces;

            return;
        }

        $this->lines[$index][$weight] = $this->unit()->inputFromKg((string) round($pieces * $perPiece, 3));
        $this->lines[$index]['_suggested'] = true;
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
    private function withOptions(array $fields, bool $inLine): array
    {
        return array_map(function (array $field) use ($inLine): array {
            if (isset($field['options']) && $field['options'] instanceof Closure) {
                $field['options'] = ($field['options'])($this);
            }

            $field['label'] = $this->fieldLabel($field);
            $field['required'] = FieldRules::isRequired($this->fieldRules($field));

            if ($this->unit()->isPieces() && $this->isWeightField($field)) {
                $field = $inLine ? $this->withPieceRowField($field) : $this->withPieceHeaderField($field);
            }

            return $field;
        }, $fields);
    }

    /**
     * Setiap baris menampilkan satuan isian beratnya sendiri: lembar bila bahannya punya rumus, kg bila tidak.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function withPieceRowField(array $field): array
    {
        $existing = $field['rowField'] ?? null;

        $field['rowField'] = fn (array $line): array => [
            ...($existing instanceof Closure ? $existing($line) : []),
            ...$this->pieceRowAttributes($field, $line, true),
        ];

        return $field;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function withPieceHeaderField(array $field): array
    {
        $unit = $this->effectiveUnit($this->unit(), $field, $this->header, false);
        $field['label'] = $unit->relabelForRows(str_replace('(lembar)', '(kg)', $field['label']));

        return [...$field, ...($unit->isPieces() ? ['step' => '1'] : [])];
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

        if (! $this->isWeightField($field)) {
            return $rules;
        }

        $rules = $this->scaleWeightRules($rules);

        return $this->unit()->isPieces() ? [...$rules, $this->wholePiecesRule($field)] : $rules;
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
        return $this->isWeightField($field) ? $this->unit()->relabelForRows($field['label']) : $field['label'];
    }

    /** Isi kolom berat di satuan layar menjadi kg untuk perhitungan di server. */
    protected function kgFromInput(mixed $value): float
    {
        return $this->unit()->toKg((float) $value);
    }

    protected function convertWeightInputs(WeightUnit $from, WeightUnit $to): void
    {
        $this->header = $this->convertWeightValues($this->header, $this->headerFields(), false, $from, $to);
        $this->lines = array_map(fn (array $line) => $this->convertWeightValues($line, $this->lineFields(), true, $from, $to), $this->lines);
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
     * Gudang yang boleh ditulis user, ditambah gudang yang sedang terpilih (walau sudah nonaktif).
     *
     * @param  int|list<int>|null  $alsoInclude
     * @return array<int, string>
     */
    public function warehouseOptions(int|array|null $alsoInclude = null, bool $writableOnly = true): array
    {
        $user = auth()->user();
        $selected = $this->selectedIds($alsoInclude);

        return Warehouse::query()->where(fn ($query) => $query->active()->orWhereIn('id', $selected))->orderBy('code')->get(['id', 'code', 'name'])
            ->filter(fn (Warehouse $warehouse) => ! $writableOnly
                || in_array($warehouse->id, $selected, true)
                || WarehouseAccess::canWrite($user, $warehouse->id))
            ->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => $warehouse->code.' · '.$warehouse->name])
            ->all();
    }

    /**
     * Nilai yang sudah tersimpan di sebuah isian, supaya pilihannya tidak hilang dari daftar.
     *
     * @param  int|string|list<int|string>|null  $values
     * @return list<int>
     */
    protected function selectedIds(int|string|array|null $values): array
    {
        return collect(is_array($values) ? $values : [$values])->filter(fn ($id) => filled($id) && (int) $id > 0)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Nilai satu kolom di semua baris dokumen.
     *
     * @return list<int>
     */
    public function lineIds(string $field): array
    {
        return $this->selectedIds(collect($this->lines)->pluck($field)->all());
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
    public function supplierOptions(): array
    {
        return Supplier::query()->where(fn ($query) => $query->active()->orWhereIn('id', $this->selectedIds($this->header['supplier_id'] ?? null)))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Supplier $supplier) => [$supplier->id => $supplier->code.' · '.$supplier->name])
            ->all();
    }

    /**
     * @param  list<int>  $alsoInclude  Divisi yang sudah tersimpan, ikut tampil walau nonaktif atau di luar gudang.
     * @return array<int, string>
     */
    protected function divisionOptions(?int $warehouseId = null, array $alsoInclude = []): array
    {
        return Division::query()
            ->where(fn ($query) => $query->active()
                ->when($warehouseId !== null, fn ($inner) => $inner->whereHas('warehouses', fn ($warehouses) => $warehouses->whereKey($warehouseId)))
                ->orWhereIn('id', $this->selectedIds($alsoInclude)))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Division $division) => [$division->id => $division->code.' · '.$division->name])
            ->all();
    }

    protected function kg(float $value): string
    {
        return $this->unit()->formatWithSymbol($value, 3);
    }
}
