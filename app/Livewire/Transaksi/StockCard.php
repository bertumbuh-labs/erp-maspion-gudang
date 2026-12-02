<?php

namespace App\Livewire\Transaksi;

use App\Enums\MovementType;
use App\Models\Adjustment;
use App\Models\Issue;
use App\Models\Material;
use App\Models\Receipt;
use App\Models\Transfer;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
    private const MAX_ROWS = 500;

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    #[Url(as: 'bahan')]
    public int|string|null $material = null;

    #[Url(as: 'status')]
    public string $stockStatus = 'good';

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

        $ready = ctype_digit($this->warehouse) && filled($this->material) && in_array($this->stockStatus, ['good', 'reject'], true);

        return view('livewire.transaksi.stock-card', [
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(['id', 'code', 'name']),
            'selectedMaterial' => filled($this->material) ? Material::withTrashed()->find((int) $this->material) : null,
            'card' => $ready ? $this->card() : null,
        ])->title('Kartu stok');
    }

    /**
     * @return array{opening: float, rows: Collection<int, array<string, mixed>>, closing: float, truncated: bool}
     */
    private function card(): array
    {
        $base = fn () => DB::table('trx_stock_ledger')
            ->where('warehouse_id', (int) $this->warehouse)
            ->where('material_id', (int) $this->material)
            ->where('stock_status', $this->stockStatus);

        $opening = filled($this->from) ? (float) $base()->where('txn_date', '<', $this->from)->sum('qty_kg') : 0.0;

        $entries = $base()
            ->when(filled($this->from), fn ($query) => $query->where('txn_date', '>=', $this->from))
            ->when(filled($this->to), fn ($query) => $query->where('txn_date', '<=', $this->to))
            ->orderBy('txn_date')->orderBy('id')
            ->get(['id', 'txn_date', 'ref_doc_no', 'movement_type', 'qty_kg', 'is_reversal']);

        $truncated = $entries->count() > self::MAX_ROWS;

        if ($truncated) {
            $skipped = $entries->slice(0, $entries->count() - self::MAX_ROWS);
            $opening += (float) $skipped->sum('qty_kg');
            $entries = $entries->slice(-self::MAX_ROWS);
        }

        $links = $this->documentLinks($entries->pluck('ref_doc_no')->unique()->all());
        $running = $opening;

        $rows = $entries->values()->map(function (object $entry) use (&$running, $links): array {
            $qty = (float) $entry->qty_kg;
            $running += $qty;

            return [
                'date' => $entry->txn_date,
                'doc_no' => $entry->ref_doc_no,
                'url' => $links[$entry->ref_doc_no] ?? null,
                'type' => MovementType::from($entry->movement_type)->label(),
                'reversal' => (bool) $entry->is_reversal,
                'in' => $qty > 0 ? $qty : null,
                'out' => $qty < 0 ? -$qty : null,
                'balance' => $running,
            ];
        });

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $running, 'truncated' => $truncated];
    }

    /**
     * @param  list<string>  $docNos
     * @return array<string, string>
     */
    private function documentLinks(array $docNos): array
    {
        $sources = [
            'GR-' => [Receipt::class, 'trx.receipts.edit'],
            'IS-' => [Issue::class, 'trx.issues.edit'],
            'TRF-' => [Transfer::class, 'trx.transfers.edit'],
            'ADJ-' => [Adjustment::class, 'trx.adjustments.edit'],
        ];

        $links = [];

        foreach ($sources as $prefix => [$model, $route]) {
            $numbers = array_values(array_filter($docNos, fn (string $number) => str_starts_with($number, $prefix)));

            if ($numbers === []) {
                continue;
            }

            foreach ($model::query()->whereIn('doc_no', $numbers)->get(['id', 'doc_no']) as $document) {
                $links[$document->doc_no] = route($route, $document->id);
            }
        }

        return $links;
    }
}
