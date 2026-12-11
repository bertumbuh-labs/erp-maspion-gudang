<?php

namespace App\Livewire\Transaksi;

use App\Livewire\Concerns\HandlesWeightUnit;
use App\Models\Warehouse;
use App\Services\Stock\StockOverviewReport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Stok per gudang dan bahan dari view `vw_stock_runway` (docs 04 bagian 12): stok good dan reject,
 * order berjalan, ketahanan, dan status. Setiap baris menuju kartu stoknya.
 */
#[Layout('layouts.app')]
class StockOverview extends Component
{
    use HandlesWeightUnit;
    use WithPagination;

    public const STATUSES = StockOverviewReport::STATUSES;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'kosong')]
    public bool $showEmpty = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        if ($this->warehouse === '' && auth()->user()->warehouse_id !== null) {
            $this->warehouse = (string) auth()->user()->warehouse_id;
        }
    }

    public function updating(string $name): void
    {
        $this->resetPage();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        return view('livewire.transaksi.stock-overview', [
            'rows' => app(StockOverviewReport::class)->query($this->warehouse, $this->status, $this->showEmpty, $this->search)->paginate(50),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(['id', 'code']),
            'statuses' => self::STATUSES,
            'exportUrls' => $this->exportUrls(),
        ])->title('Stok');
    }

    /**
     * Tautan unduhan PDF dan Excel dengan filter yang sedang tampil.
     *
     * @return list<array{label: string, url: string, icon: string}>
     */
    private function exportUrls(): array
    {
        $filters = array_filter([
            'gudang' => $this->warehouse,
            'status' => $this->status,
            'cari' => trim($this->search),
            'kosong' => $this->showEmpty ? '1' : '',
        ], filled(...));

        return [
            ['label' => 'PDF', 'url' => route('trx.stock.pdf', $filters), 'icon' => 'file-text'],
            ['label' => 'Excel', 'url' => route('trx.stock.excel', $filters), 'icon' => 'file-spreadsheet'],
        ];
    }
}
