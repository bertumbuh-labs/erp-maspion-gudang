<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardData;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class ContractBalances extends Component
{
    private const COLUMNS = ['contract', 'supplier', 'warehouse', 'ordered_on', 'ordered_t', 'received_t', 'remaining_t', 'percent'];

    #[Reactive]
    public string $warehouse = 'all';

    public string $sortBy = 'remaining_t';

    public string $sortDir = 'desc';

    public function placeholder(): string
    {
        return view('livewire.dashboard.placeholder', ['rows' => 4, 'title' => 'Sisa order per kontrak'])->render();
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::COLUMNS, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';

            return;
        }

        $this->sortBy = $column;
        $this->sortDir = in_array($column, ['contract', 'supplier', 'warehouse'], true) ? 'asc' : 'desc';
    }

    public function render(DashboardData $data)
    {
        $rows = collect($data->contractBalances($this->warehouse))
            ->map(fn (array $row) => $row + [
                'remaining_t' => max(0.0, $row['ordered_t'] - $row['received_t']),
                'percent' => $row['ordered_t'] > 0 ? min(100.0, $row['received_t'] / $row['ordered_t'] * 100) : 0.0,
            ])
            ->sortBy($this->sortBy, SORT_NATURAL | SORT_FLAG_CASE, $this->sortDir === 'desc')
            ->values();

        $suppliers = $rows->groupBy('supplier')
            ->map(fn ($group) => $group->sum('remaining_t'))
            ->sortDesc();

        return view('livewire.dashboard.contract-balances', ['rows' => $rows, 'suppliers' => $suppliers]);
    }
}
