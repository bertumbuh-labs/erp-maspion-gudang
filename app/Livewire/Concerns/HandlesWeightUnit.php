<?php

namespace App\Livewire\Concerns;

use App\Enums\WeightUnit;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Untuk komponen yang menampilkan atau menerima berat. Database menyimpan kg; komponen
 * mengikuti pilihan satuan user dan ikut menyegarkan tampilan saat user pindah kg atau ton.
 *
 * Komponen berisi isian berat menyimpan isiannya di satuan pilihan user. Isian itu diubah
 * menjadi kg hanya saat disimpan, dan dipindahkan ke satuan baru lewat `convertWeightInputs`.
 */
trait HandlesWeightUnit
{
    /** Satuan yang dipakai isian di komponen ini. Terisi saat pertama dipakai, lalu ikut berubah saat user pindah satuan. */
    #[Locked]
    public string $weightUnit = '';

    #[On('weight-unit-changed')]
    public function weightUnitChanged(): void
    {
        $from = $this->unit();
        $to = WeightUnit::current();

        $this->weightUnit = $to->value;

        if ($from !== $to) {
            $this->convertWeightInputs($from, $to);
        }
    }

    protected function unit(): WeightUnit
    {
        $unit = WeightUnit::tryFrom($this->weightUnit);

        if ($unit === null) {
            $unit = WeightUnit::current();
            $this->weightUnit = $unit->value;
        }

        return $unit;
    }

    /** Pindahkan isian berat dari satuan lama ke satuan baru. Komponen tanpa isian berat tidak perlu mengisinya. */
    protected function convertWeightInputs(WeightUnit $from, WeightUnit $to): void {}
}
