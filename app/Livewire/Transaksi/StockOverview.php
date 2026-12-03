<?php

namespace App\Livewire\Transaksi;

use App\Livewire\Concerns\HandlesWeightUnit;
use App\Models\Warehouse;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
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

    public const STATUSES = [
        'kritis' => ['critical', 'Kritis'],
        'waspada' => ['watch', 'Waspada'],
        'aman' => ['ok', 'Aman'],
        'riwayat_kurang' => ['neutral', 'Riwayat kurang'],
        'tidak_dihitung' => ['neutral', 'Tidak dihitung'],
    ];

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
            'rows' => $this->query()->paginate(50),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(['id', 'code']),
            'statuses' => self::STATUSES,
        ])->title('Stok');
    }

    private function query(): Builder
    {
        return DB::table('vw_stock_runway')
            ->when(ctype_digit($this->warehouse), fn (Builder $query) => $query->where('warehouse_id', (int) $this->warehouse))
            ->when(array_key_exists($this->status, self::STATUSES), fn (Builder $query) => $query->where('status', $this->status))
            ->when(! $this->showEmpty, fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('stock_good_kg', '!=', 0)->orWhere('stock_reject_kg', '!=', 0)->orWhere('open_order_kg', '>', 0)))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                foreach (preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                    $like = '%'.$token.'%';
                    $query->where(fn (Builder $inner) => $inner->where('material_code', 'ilike', $like)->orWhere('material_name', 'ilike', $like));
                }
            })
            ->orderBy('warehouse_code')->orderBy('material_code');
    }
}
