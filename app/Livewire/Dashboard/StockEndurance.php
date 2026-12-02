<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardData;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class StockEndurance extends Component
{
    #[Reactive]
    public string $warehouse = 'all';

    public function placeholder(): string
    {
        return view('livewire.dashboard.placeholder', ['rows' => 4, 'title' => 'Daya tahan stok'])->render();
    }

    public function render(DashboardData $data)
    {
        $rows = $data->stockEndurance($this->warehouse, auth()->user()?->warehouse?->code);

        // Skala batang: bulan terpanjang di antara gudang, termasuk titik order ulang.
        $scale = collect($rows)
            ->map(fn ($row) => max($row->months() ?? 0.0, $row->reorderMonths))
            ->max() ?: 1.0;

        return view('livewire.dashboard.stock-endurance', [
            'rows' => $rows,
            'scale' => $scale * 1.1,
            'now' => $data->now(),
        ]);
    }
}
