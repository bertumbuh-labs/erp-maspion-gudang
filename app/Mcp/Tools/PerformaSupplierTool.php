<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('supplier_performance')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Ketepatan kiriman per supplier: ETA dibanding tanggal tiba, jumlah kiriman tepat waktu dan telat, rata-rata hari telat, lama transit, dan selisih berat terima. Cocok untuk "Supplier mana yang paling sering telat?" atau "YOTO biasanya telat berapa hari?".')]
class PerformaSupplierTool extends GudangTool
{
    private const DEFAULT_MONTHS = 12;

    private const MAX_MONTHS = 36;

    /** Tiba lebih dari ini setelah ETA dihitung telat. */
    private const LATE_TOLERANCE_DAYS = 3;

    private const KG_PER_TON = 1000;

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'supplier' => ['nullable', 'string', 'max:60'],
            'months' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_MONTHS],
        ], [
            'months.max' => 'Performa supplier bisa dilihat maksimal '.self::MAX_MONTHS.' bulan.',
            'months.min' => 'Jumlah bulan minimal 1.',
            'months.integer' => 'Jumlah bulan harus berupa angka.',
        ]);

        $supplier = filled($data['supplier'] ?? null) ? $this->resolveCode('vw_suppliers', 'supplier', 'Supplier', $data['supplier']) : null;
        $months = (int) ($data['months'] ?? self::DEFAULT_MONTHS);
        $asOf = $this->asOf();
        $from = $asOf->startOfMonth()->subMonths($months - 1)->toDateString();
        $tolerance = self::LATE_TOLERANCE_DAYS;

        $shipments = $this->database()->table('vw_supplier_performance')
            ->whereNotNull('eta_date')
            ->where('eta_date', '>=', $from)
            ->when($supplier, fn ($query, string $code) => $query->where('supplier_code', $code))
            ->get();

        $suppliers = $shipments->groupBy('supplier_code')->map(function ($rows, string $code) use ($tolerance, $asOf): array {
            $arrived = $rows->where('has_arrived', true);
            $overdue = $rows->where('has_arrived', false)->filter(fn (object $row): bool => $row->eta_date < $asOf->subDays($tolerance)->toDateString());
            $late = $arrived->filter(fn (object $row): bool => (int) $row->days_late > $tolerance);
            $packingKg = (float) $arrived->sum('packing_list_kg');

            return [
                'supplier' => $code,
                'shipments' => $rows->count(),
                'arrived' => $arrived->count(),
                'on_time' => $arrived->count() - $late->count(),
                'late' => $late->count(),
                'on_time_pct' => $arrived->isEmpty() ? null : round(($arrived->count() - $late->count()) / $arrived->count() * 100, 1),
                'avg_days_late' => $arrived->isEmpty() ? null : round((float) $arrived->avg('days_late'), 1),
                'max_days_late' => $arrived->isEmpty() ? null : (int) $arrived->max('days_late'),
                'avg_transit_days' => $arrived->whereNotNull('transit_days')->isEmpty() ? null : round((float) $arrived->whereNotNull('transit_days')->avg('transit_days'), 1),
                'not_arrived_overdue' => $overdue->count(),
                'packing_list_ton' => $this->kg($packingKg / self::KG_PER_TON),
                'received_ton' => $this->kg((float) $arrived->sum('received_kg') / self::KG_PER_TON),
                'weight_diff_pct' => $packingKg > 0 ? round((float) $arrived->sum('diff_kg') / $packingKg * 100, 2) : null,
            ];
        })->sortByDesc(fn (array $row): float => (float) ($row['avg_days_late'] ?? -INF))->values();

        $worst = $shipments->where('has_arrived', true)
            ->filter(fn (object $row): bool => (int) $row->days_late > $tolerance)
            ->sortByDesc('days_late')
            ->map(fn (object $row): array => [
                'supplier' => $row->supplier_code,
                'shipment' => $row->shipment_ref,
                'eta_date' => $row->eta_date,
                'arrival_date' => $row->actual_arrival_date,
                'days_late' => (int) $row->days_late,
                'packing_list_kg' => $this->kg($row->packing_list_kg),
            ]);

        $date = Fmt::date($asOf);
        $page = $this->page($suppliers);

        return Response::structured([
            'as_of' => $asOf->toDateString(),
            'summary' => $suppliers->isEmpty()
                ? 'Belum ada kiriman'.($supplier === null ? '' : " {$supplier}")." dengan ETA dalam {$months} bulan terakhir per {$date}."
                : "Ketepatan kiriman {$months} bulan terakhir per {$date}: {$suppliers->sum('late')} telat dari {$suppliers->sum('arrived')} kiriman yang sudah tiba.",
            'note' => "Telat = tiba lebih dari {$tolerance} hari setelah ETA. Tanggal tiba diambil dari data kiriman, atau tanggal penerimaan pertama bila kosong. Kiriman tanpa ETA tidak dihitung.",
            'late_tolerance_days' => $tolerance,
            'months' => $months,
            'total_suppliers' => $page['total_rows'],
            'suppliers' => $page['rows'],
            'latest_late_shipments' => $worst->take(10)->values()->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('Supplier, contoh "YOTO", "SHENMA", "Ningbo Jinyi". Kosongkan untuk semua supplier.'),
            'months' => $schema->integer()->description('Jumlah bulan ke belakang berdasarkan ETA. Default '.self::DEFAULT_MONTHS.', maksimal '.self::MAX_MONTHS.'.'),
        ];
    }
}
