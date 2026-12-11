<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardData;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class Arrivals extends Component
{
    #[Reactive]
    public string $warehouse = 'all';

    public function placeholder(): string
    {
        return view('livewire.dashboard.placeholder', ['rows' => 5, 'title' => 'Kedatangan 30 hari'])->render();
    }

    public function render(DashboardData $data)
    {
        $rows = collect($data->arrivals($this->warehouse));

        return view('livewire.dashboard.arrivals', [
            'overdue' => $rows->where('overdue', true)->values(),
            'groups' => $rows->where('overdue', false)->groupBy(fn (array $row) => $row['date']->toDateString()),
        ]);
    }
}
