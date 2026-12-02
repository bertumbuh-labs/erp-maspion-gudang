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
        $groups = collect($data->arrivals($this->warehouse))
            ->groupBy(fn (array $row) => $row['date']->toDateString());

        return view('livewire.dashboard.arrivals', ['groups' => $groups]);
    }
}
