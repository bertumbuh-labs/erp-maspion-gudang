<?php

namespace App\Livewire;

use App\Enums\WeightUnit;
use Livewire\Component;

/**
 * Pilihan satuan berat di menu samping. Pilihan disimpan per user dan berlaku di semua halaman;
 * halaman yang terbuka disegarkan lewat event `weight-unit-changed`.
 */
class WeightUnitSwitch extends Component
{
    public function choose(string $unit): void
    {
        $user = auth()->user();
        $choice = WeightUnit::tryFrom($unit);

        abort_unless($user !== null && $choice !== null, 403);

        if ($user->weight_unit !== $choice) {
            $user->weight_unit = $choice;
            $user->save();
        }

        $this->dispatch('weight-unit-changed');
    }

    public function render()
    {
        return view('livewire.weight-unit-switch', [
            'current' => WeightUnit::current(),
            'units' => WeightUnit::cases(),
        ]);
    }
}
