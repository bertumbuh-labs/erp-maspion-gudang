<?php

namespace App\Livewire\Transaksi;

use App\Livewire\Concerns\HandlesWeightUnit;
use App\Models\Material;
use App\Models\Warehouse;
use App\Services\Stock\StockCardReport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Kartu stok satu bahan di satu gudang (docs 04 bagian 13): tanggal, dokumen, masuk, keluar,
 * dan saldo berjalan. Cara tercepat menelusuri selisih stok.
 */
#[Layout('layouts.app')]
class StockCard extends Component
{
    use HandlesWeightUnit;

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    #[Url(as: 'bahan')]
    public int|string|null $material = null;

    /** `all` menampilkan stok good dan reject sekaligus, supaya semua mutasi terlihat. */
    #[Url(as: 'status')]
    public string $stockStatus = 'all';

    #[Url(as: 'dari')]
    public string $from = '';

    #[Url(as: 'sampai')]
    public string $to = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        if ($this->warehouse === '' && auth()->user()->warehouse_id !== null) {
            $this->warehouse = (string) auth()->user()->warehouse_id;
        }
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('trx.view'), 403);

        $ready = ctype_digit($this->warehouse) && filled($this->material) && in_array($this->stockStatus, ['all', 'good', 'reject'], true);

        return view('livewire.transaksi.stock-card', [
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(['id', 'code', 'name']),
            'selectedMaterial' => filled($this->material) ? Material::withTrashed()->find((int) $this->material) : null,
            'card' => $ready ? app(StockCardReport::class)->build((int) $this->warehouse, (int) $this->material, $this->stockStatus, $this->from, $this->to) : null,
            'exportUrls' => $ready ? $this->exportUrls() : [],
        ])->title('Kartu stok');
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
            'bahan' => $this->material,
            'status' => $this->stockStatus,
            'dari' => $this->from,
            'sampai' => $this->to,
        ], filled(...));

        return [
            ['label' => 'PDF', 'url' => route('trx.stock-card.pdf', $filters), 'icon' => 'file-text'],
            ['label' => 'Excel', 'url' => route('trx.stock-card.excel', $filters), 'icon' => 'file-spreadsheet'],
        ];
    }
}
