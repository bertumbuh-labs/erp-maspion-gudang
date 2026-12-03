<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use Carbon\CarbonInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('usage')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Pemakaian bahan (barang keluar untuk produksi) per bulan, bisa difilter per gudang, divisi, atau satu bahan. Bulan berjalan ikut tampil tapi belum penuh. Cocok untuk "Pemakaian AA LOCAL 6 bulan terakhir?".')]
class PemakaianTool extends GudangTool
{
    private const KG_PER_TON = 1000;

    private const MAX_MONTHS = 24;

    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'division' => ['nullable', 'string', 'max:40'],
            'months' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_MONTHS],
            'material' => ['nullable', 'string', 'max:60'],
            ...$warehouseRules,
        ], [
            'months.max' => 'Pemakaian bisa dilihat maksimal '.self::MAX_MONTHS.' bulan.',
            'months.min' => 'Jumlah bulan minimal 1.',
            'months.integer' => 'Jumlah bulan harus berupa angka.',
            ...$warehouseMessages,
        ]);

        $months = (int) ($data['months'] ?? 12);
        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;
        $division = filled($data['division'] ?? null) ? $this->resolveCode('vw_divisions', 'division', 'Divisi', $data['division']) : null;
        $material = null;

        if (filled($data['material'] ?? null)) {
            $material = $this->resolveMaterial($data['material']);

            if ($this->isAnswer($material)) {
                return $material;
            }
        }

        $asOf = $this->asOf();
        $currentPeriod = $asOf->format('Y-m');
        $fromPeriod = $asOf->startOfMonth()->subMonths($months - 1)->format('Y-m');

        $perMonth = $this->database()->table('vw_monthly_usage')
            ->where('period', '>=', $fromPeriod)
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->when($division, fn ($query, string $code) => $query->where('division_code', $code))
            ->when($material, fn ($query, object $found) => $query->where('material_id', $found->id))
            ->selectRaw('period, SUM(used_kg) AS used_kg')
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        $completeMonths = $perMonth->where('period', '<', $currentPeriod);
        $totalKg = (float) $perMonth->sum('used_kg');

        return Response::structured([
            'as_of' => $asOf->toDateString(),
            'summary' => $this->summary($perMonth->isEmpty(), $totalKg, $months, $warehouse, $division, $material, $asOf),
            'note' => "Bulan {$currentPeriod} adalah bulan berjalan dan belum penuh. Hanya pengeluaran barang yang tercatat di ERP; riwayat pemakaian sebelum ERP dipakai tidak ikut dihitung.",
            'from_period' => $fromPeriod,
            'total_used_ton' => $this->kg($totalKg / self::KG_PER_TON),
            'average_monthly_ton' => $completeMonths->isEmpty() ? null : $this->kg($completeMonths->avg('used_kg') / self::KG_PER_TON),
            'per_month' => $perMonth->map(fn (object $row): array => [
                'period' => $row->period,
                'used_kg' => $this->kg($row->used_kg),
                'used_ton' => $this->kg($row->used_kg / self::KG_PER_TON),
                'is_partial_month' => $row->period === $currentPeriod,
            ])->values()->all(),
        ]);
    }

    private function summary(bool $isEmpty, float $totalKg, int $months, ?string $warehouse, ?string $division, ?object $material, CarbonInterface $asOf): string
    {
        $scope = collect([$warehouse, $division, $material?->display_name])->filter()->implode(', ');
        $scope = $scope === '' ? '' : " ({$scope})";
        $date = Fmt::date($asOf);

        if ($isEmpty) {
            return "Belum ada pemakaian tercatat{$scope} dalam {$months} bulan terakhir per {$date}.";
        }

        return "Pemakaian{$scope} {$months} bulan terakhir: ".Fmt::tons($totalKg / self::KG_PER_TON)." per {$date}.";
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
            'division' => $schema->string()->description('Divisi: AA-LOCAL, AA-YAPAN, AIII, A3-MIKADO, BLG, atau OTHER.'),
            'months' => $schema->integer()->min(1)->max(self::MAX_MONTHS)->description('Berapa bulan ke belakang, termasuk bulan berjalan (1 sampai 24). Bawaan 12.'),
            'material' => $schema->string()->description('Ukuran atau kode satu bahan, contoh "0,50 x 460".'),
        ];
    }
}
