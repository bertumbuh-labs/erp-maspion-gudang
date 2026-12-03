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

#[Name('warehouse_summary')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Ringkasan per gudang: total stok bagus (ton), sisa order di jalan (ton), rata-rata pemakaian per bulan (ton), daya tahan stok (bulan), dan status aman/waspada/kritis. Cocok untuk "stok gudang cukup sampai kapan?". Kosongkan gudang untuk melihat semua gudang.')]
class RingkasanGudangTool extends GudangTool
{
    private const KG_PER_TON = 1000;

    public function handle(Request $request): Response|ResponseFactory
    {
        [$rules, $messages] = $this->warehouseValidation();
        $data = $request->validate($rules, $messages);
        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;

        $summaries = $this->database()->table('vw_stock_runway_warehouse')
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->get()
            ->keyBy('warehouse_code');

        $statusCounts = $this->database()->table('vw_stock_runway')
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->selectRaw('warehouse_code, status, count(*) as materials')
            ->groupBy('warehouse_code', 'status')
            ->get()
            ->groupBy('warehouse_code');

        $rows = $this->database()->table('vw_warehouses')
            ->when($warehouse, fn ($query, string $code) => $query->where('code', $code))
            ->orderBy('code')
            ->get()
            ->map(function (object $row) use ($summaries, $statusCounts): array {
                $summary = $summaries->get($row->code);

                return [
                    'warehouse' => $row->code,
                    'name' => $row->name,
                    'stock_ton' => $summary ? $this->kg($summary->stock_good_kg / self::KG_PER_TON) : null,
                    'open_order_ton' => $summary ? $this->kg($summary->open_order_kg / self::KG_PER_TON) : null,
                    'avg_monthly_usage_ton' => $summary ? $this->kg($summary->avg_monthly_kg / self::KG_PER_TON) : null,
                    'runway_months' => $summary ? $this->months($summary->runway_months) : null,
                    'status' => $summary->status ?? 'belum_dihitung',
                    'counted_materials' => $summary ? (int) $summary->material_count : 0,
                    'materials_by_status' => ($statusCounts->get($row->code) ?? collect())
                        ->mapWithKeys(fn (object $count) => [$count->status => (int) $count->materials])
                        ->all(),
                ];
            })
            ->values();

        $asOf = now();

        return Response::structured([
            'as_of' => $asOf->toDateString(),
            'summary' => $this->summary($rows->all(), $asOf),
            'note' => 'Daya tahan = (stok + sisa order di jalan) / rata-rata pemakaian per bulan. Hanya bahan dengan riwayat pemakaian minimal 3 bulan yang dihitung; sisanya tercatat di materials_by_status.',
            'warehouses' => $rows->all(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function summary(array $rows, CarbonInterface $asOf): string
    {
        $date = Fmt::date($asOf);

        if ($rows === []) {
            return "Tidak ada gudang yang cocok per {$date}.";
        }

        $parts = array_map(fn (array $row): string => $row['runway_months'] === null
            ? "{$row['warehouse']}: belum bisa dihitung (belum ada riwayat pemakaian yang cukup)"
            : "{$row['warehouse']}: stok ".Fmt::tons($row['stock_ton']).', daya tahan '.Fmt::months($row['runway_months'])." ({$row['status']})", $rows);

        return implode('; ', $parts)." per {$date}.";
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
        ];
    }
}
