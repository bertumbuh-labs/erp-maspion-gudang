<?php

namespace App\Livewire;

use App\Models\Warehouse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public string $warehouse = 'all';

    public function updatedWarehouse(string $value): void
    {
        $codes = Warehouse::where('is_active', true)->pluck('code')->all();

        if ($value !== 'all' && ! in_array($value, $codes, true)) {
            $this->warehouse = 'all';
        }
    }

    public function render()
    {
        return view('livewire.dashboard', [
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['code', 'name']),
        ]);
    }
}
