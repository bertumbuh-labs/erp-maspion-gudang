<?php

namespace App\Livewire\Transaksi;

use App\Enums\DocumentStatus;
use App\Models\Adjustment;
use App\Models\Conversion;
use App\Models\Issue;
use App\Models\PeriodClosing;
use App\Models\ProductionReturn;
use App\Models\Receipt;
use App\Models\Transfer;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Kunci periode per gudang (docs 04 bagian 11). Super user mengunci, administrator membuka kembali
 * dengan alasan. Hanya dokumen yang mengubah stok yang terkunci.
 */
#[Layout('layouts.app')]
class PeriodClosings extends Component
{
    public bool $showReopen = false;

    public ?int $reopenWarehouseId = null;

    public string $reopenPeriod = '';

    public string $reopenReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('period.close'), 403);
    }

    public function lock(int $warehouseId, string $period): void
    {
        abort_unless(auth()->user()->can('period.close'), 403);

        $warehouse = Warehouse::query()->active()->findOrFail($warehouseId);

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1 || $period > now()->format('Y-m')) {
            $this->dispatch('toast', message: 'Periode tidak valid atau belum berjalan.', kind: 'error');

            return;
        }

        if ($this->isLocked($warehouse->id, $period)) {
            $this->dispatch('toast', message: "Periode {$period} di gudang {$warehouse->code} sudah terkunci.", kind: 'error');

            return;
        }

        $drafts = $this->draftCount($warehouse->id, $period);

        if ($drafts > 0) {
            $this->dispatch('toast', message: "Masih ada {$drafts} dokumen draft di {$warehouse->code} pada {$period}. Finalkan atau hapus dulu sebelum mengunci.", kind: 'error');

            return;
        }

        PeriodClosing::create([
            'warehouse_id' => $warehouse->id,
            'period' => $period,
            'closed_at' => now(),
            'closed_by' => auth()->id(),
        ]);

        $this->dispatch('toast', message: "Periode {$period} di gudang {$warehouse->code} dikunci.");
    }

    public function openReopen(int $warehouseId, string $period): void
    {
        abort_unless(auth()->user()->can('period.reopen'), 403);

        $this->reopenWarehouseId = $warehouseId;
        $this->reopenPeriod = $period;
        $this->reopenReason = '';
        $this->showReopen = true;
    }

    public function closeDialog(): void
    {
        $this->showReopen = false;
        $this->resetValidation();
    }

    public function reopen(): void
    {
        abort_unless(auth()->user()->can('period.reopen'), 403);

        $this->validate(['reopenReason' => ['required', 'string', 'max:160']], [], ['reopenReason' => 'alasan']);

        $closing = PeriodClosing::query()
            ->where('warehouse_id', $this->reopenWarehouseId)
            ->where('period', $this->reopenPeriod)
            ->whereNull('reopened_at')
            ->first();

        if ($closing === null) {
            $this->closeDialog();
            $this->dispatch('toast', message: 'Periode ini tidak sedang terkunci.', kind: 'error');

            return;
        }

        $closing->update([
            'reopened_at' => now(),
            'reopened_by' => auth()->id(),
            'reopen_reason' => trim($this->reopenReason),
        ]);

        $this->closeDialog();
        $this->dispatch('toast', message: "Periode {$closing->period} dibuka kembali.");
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('period.close'), 403);

        $months = collect(range(0, 11))->map(fn (int $back) => now()->startOfMonth()->subMonths($back)->format('Y-m'))->all();

        $locked = PeriodClosing::query()->with('closer')->whereNull('reopened_at')->whereIn('period', $months)->get()
            ->keyBy(fn (PeriodClosing $closing) => $closing->warehouse_id.':'.$closing->period);

        return view('livewire.transaksi.period-closings', [
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(['id', 'code', 'name']),
            'months' => $months,
            'locked' => $locked,
            'canReopen' => auth()->user()->can('period.reopen'),
        ])->title('Kunci periode');
    }

    private function isLocked(int $warehouseId, string $period): bool
    {
        return PeriodClosing::query()->where('warehouse_id', $warehouseId)->where('period', $period)->whereNull('reopened_at')->exists();
    }

    private function draftCount(int $warehouseId, string $period): int
    {
        $start = $period.'-01';
        $end = date('Y-m-t', strtotime($start));

        $drafts = fn (string $model, string $column = 'warehouse_id') => $model::query()
            ->where('status', DocumentStatus::Draft->value)
            ->whereBetween('doc_date', [$start, $end])
            ->where($column, $warehouseId)
            ->count();

        return $drafts(Receipt::class) + $drafts(Issue::class) + $drafts(Adjustment::class) + $drafts(Conversion::class) + $drafts(ProductionReturn::class)
            + Transfer::query()->where('status', DocumentStatus::Draft->value)->whereBetween('doc_date', [$start, $end])
                ->where(fn (Builder $query) => $query->where('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId))
                ->count();
    }
}
