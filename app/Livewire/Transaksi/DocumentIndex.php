<?php

namespace App\Livewire\Transaksi;

use App\Enums\DocumentStatus;
use App\Livewire\Concerns\HandlesWeightUnit;
use App\Models\Warehouse;
use App\Services\EditLocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar dokumen transaksi: cari nomor, saring status, bulan, dan gudang. Aksi dilakukan di halaman dokumen.
 */
#[Layout('layouts.app')]
abstract class DocumentIndex extends Component
{
    use HandlesWeightUnit;
    use WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'bulan')]
    public string $month = '';

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    /** Kolom pengurut; bawaannya waktu input dokumen, terbaru di atas. */
    #[Url(as: 'urut')]
    public string $sortBy = 'created_at';

    #[Url(as: 'arah')]
    public string $sortDir = 'desc';

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function pageTitle(): string;

    /** Awalan nama route, misalnya `trx.receipts` (dengan `.create` dan `.edit`). */
    abstract protected function routePrefix(): string;

    /**
     * `sortKey` (opsional) adalah kolom tabel dokumen yang boleh dipakai untuk mengurutkan lewat header kolom.
     *
     * @return list<array{label: string, value: \Closure(Model): mixed, numeric?: bool, sortKey?: string}>
     */
    abstract protected function columns(): array;

    /** @return list<string> */
    protected function relations(): array
    {
        return [];
    }

    /** Kolom gudang untuk filter, null bila dokumen tidak terikat gudang. */
    protected function warehouseColumn(): ?string
    {
        return 'warehouse_id';
    }

    /**
     * @param  Builder<Model>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $query->where('doc_no', 'ilike', $term);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);
    }

    public function updating(string $name): void
    {
        $this->resetPage();
    }

    /**
     * Kolom yang boleh dipakai mengurutkan: kolom dasar dokumen ditambah `sortKey` dari tiap kolom.
     *
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        $own = array_values(array_filter(array_column($this->columns(), 'sortKey')));

        return ['doc_no', 'doc_date', 'created_at', 'status', ...$own];
    }

    /**
     * Klik header: kolom baru diurutkan naik (angka, tanggal, dan waktu turun), klik lagi membalik arah.
     */
    public function sort(string $column): void
    {
        if (! in_array($column, $this->sortableColumns(), true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDir = in_array($column, ['doc_no', 'status'], true) || $this->isTextColumn($column) ? 'asc' : 'desc';
        }

        $this->resetPage();
    }

    private function isTextColumn(string $column): bool
    {
        return in_array($column, ['contract_no', 'shipment_ref', 'container_no', 'vessel_name', 'delivery_note_no', 'source', 'type'], true);
    }

    protected function canCreate(): bool
    {
        return (bool) auth()->user()?->can('trx.create');
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        $documents = $this->query()->paginate(25);

        return view('livewire.transaksi.document-index', [
            'title' => $this->pageTitle(),
            'columns' => $this->columns(),
            'documents' => $documents,
            'editLocks' => app(EditLocks::class)->activeFor((new ($this->modelClass()))->getTable(), $documents->pluck('id')->map(fn ($id): int => (int) $id)->all()),
            'canCreate' => $this->canCreate(),
            'prefix' => $this->routePrefix(),
            'statuses' => DocumentStatus::cases(),
            'sortBy' => $this->activeSortBy(),
            'sortDir' => $this->activeSortDir(),
            'warehouses' => $this->warehouseColumn() ? Warehouse::query()->active()->orderBy('code')->get(['id', 'code']) : collect(),
        ])->title($this->pageTitle());
    }

    /**
     * @return Builder<Model>
     */
    private function query(): Builder
    {
        $class = $this->modelClass();

        return $class::query()
            ->with($this->relations())
            ->when(in_array($this->status, array_column(DocumentStatus::cases(), 'value'), true), fn (Builder $query) => $query->where('status', $this->status))
            ->when(preg_match('/^\d{4}-\d{2}$/', $this->month) === 1, function (Builder $query): void {
                $start = $this->month.'-01';
                $query->whereBetween('doc_date', [$start, date('Y-m-t', strtotime($start))]);
            })
            ->when($this->warehouseColumn() && ctype_digit($this->warehouse), fn (Builder $query) => $query->where($this->warehouseColumn(), (int) $this->warehouse))
            ->when(trim($this->search) !== '', fn (Builder $query) => $this->applySearch($query, '%'.trim($this->search).'%'))
            ->orderBy($this->activeSortBy(), $this->activeSortDir())
            ->orderBy('id', $this->activeSortDir());
    }

    /** Nilai dari URL bisa diubah pengguna, jadi hanya kolom yang diizinkan yang dipakai. */
    private function activeSortBy(): string
    {
        return in_array($this->sortBy, $this->sortableColumns(), true) ? $this->sortBy : 'created_at';
    }

    private function activeSortDir(): string
    {
        return $this->sortDir === 'asc' ? 'asc' : 'desc';
    }
}
