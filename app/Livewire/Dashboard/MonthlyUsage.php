<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardData;
use App\Support\Fmt;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class MonthlyUsage extends Component
{
    #[Reactive]
    public string $warehouse = 'all';

    public function placeholder(): string
    {
        return view('livewire.dashboard.placeholder', ['rows' => 4, 'title' => 'Pemakaian bulan ini'])->render();
    }

    public function render(DashboardData $data)
    {
        $rows = $data->usage($this->warehouse);

        return view('livewire.dashboard.monthly-usage', [
            'rows' => $rows,
            'summary' => $this->summary($rows),
            'period' => Fmt::monthYear($data->now()),
        ]);
    }

    /**
     * Satu kalimat tentang gudang dengan selisih terbesar dari rata-rata 12 bulan.
     *
     * @param  list<array{code: string, current: float, average: float}>  $rows
     */
    private function summary(array $rows): ?string
    {
        $rows = array_filter($rows, fn (array $row) => $row['average'] > 0);

        if ($rows === []) {
            return null;
        }

        usort($rows, fn (array $a, array $b) => abs($this->deviation($b)) <=> abs($this->deviation($a)));
        $row = $rows[0];

        $deviation = (int) round($this->deviation($row));
        $comparison = match (true) {
            $deviation < 0 => Fmt::percent(abs($deviation)).' di bawah rata-rata',
            $deviation > 0 => Fmt::percent($deviation).' di atas rata-rata',
            default => 'sama dengan rata-rata',
        };

        return "{$row['code']} memakai ".Fmt::tons($row['current']).' bulan ini, '.$comparison.'.';
    }

    /**
     * @param  array{current: float, average: float}  $row
     */
    private function deviation(array $row): float
    {
        return ($row['current'] - $row['average']) / $row['average'] * 100;
    }
}
