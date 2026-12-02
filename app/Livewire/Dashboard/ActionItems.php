<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardData;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class ActionItems extends Component
{
    public const LIMIT = 8;

    #[Reactive]
    public string $warehouse = 'all';

    public function placeholder(): string
    {
        return view('livewire.dashboard.placeholder', ['rows' => 5, 'title' => 'Perlu tindakan'])->render();
    }

    public function render(DashboardData $data)
    {
        $items = $data->actionItems($this->warehouse);

        return view('livewire.dashboard.action-items', [
            'items' => array_slice($items, 0, self::LIMIT),
            'total' => count($items),
        ]);
    }
}
