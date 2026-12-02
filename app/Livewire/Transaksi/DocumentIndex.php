<?php

namespace App\Livewire\Transaksi;

use App\Enums\DocumentStatus;
use App\Models\Warehouse;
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
    use WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'bulan')]
    public string $month = '';

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function pageTitle(): string;

    /** Awalan nama route, misalnya `trx.receipts` (dengan `.create` dan `.edit`). */
    abstract protected function routePrefix(): string;

    /**
     * @return list<array{label: string, value: \Closure(Model): mixed, numeric?: bool}>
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

    public function render()
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        $documents = $this->query()->paginate(25);

        return view('livewire.transaksi.document-index', [
            'title' => $this->pageTitle(),
            'columns' => $this->columns(),
            'documents' => $documents,
            'prefix' => $this->routePrefix(),
            'statuses' => DocumentStatus::cases(),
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
            ->orderByDesc('doc_date')
            ->orderByDesc('id');
    }
}
