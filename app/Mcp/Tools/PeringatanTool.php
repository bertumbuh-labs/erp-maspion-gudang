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

#[Name('reorder_alerts')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Bahan yang perlu diorder: status kritis (minus, di bawah buffer, atau lewat titik order ulang) dan waspada (mendekati titik order). Kritis ditampilkan lebih dulu. Cocok untuk "Ukuran apa yang harus segera diorder?".')]
class PeringatanTool extends GudangTool
{
    private const STATUSES = ['kritis', 'waspada'];

    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', self::STATUSES)],
            ...$warehouseRules,
        ], [
            'status.in' => "Status ':input' tidak dikenal. Pilihan: ".implode(', ', self::STATUSES).'.',
            ...$warehouseMessages,
        ]);

        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;
        $status = filled($data['status'] ?? null) ? $data['status'] : null;

        $alerts = $this->database()->table('vw_reorder_alert')
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->when($status, fn ($query, string $value) => $query->where('status', $value))
            ->orderByRaw("CASE status WHEN 'kritis' THEN 0 ELSE 1 END")
            ->orderByRaw('runway_months ASC NULLS FIRST')
            ->orderBy('warehouse_code')
            ->orderBy('material_code')
            ->get();

        $notCounted = $this->database()->table('vw_stock_runway')
            ->whereIn('status', ['tidak_dihitung', 'riwayat_kurang'])
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->count();

        $page = $this->page($alerts->map(fn (object $row): array => [
            'warehouse' => $row->warehouse_code,
            'material' => $row->material_name,
            'material_code' => $row->material_code,
            'status' => $row->status,
            'alert_reason' => $row->alert_reason,
            'stock_kg' => $this->kg($row->stock_good_kg),
            'open_order_kg' => $this->kg($row->open_order_kg),
            'buffer_kg' => $this->kg($row->buffer_kg),
            'reorder_point_kg' => $this->kg($row->reorder_point_kg),
            'avg_monthly_usage_kg' => $row->avg_monthly_kg === null ? null : $this->kg($row->avg_monthly_kg),
            'runway_months' => $this->months($row->runway_months),
        ]));

        $critical = $alerts->where('status', 'kritis')->count();
        $watch = $alerts->where('status', 'waspada')->count();
        $date = Fmt::date($this->asOf());

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $alerts->isEmpty()
                ? "Tidak ada bahan kritis atau waspada per {$date}."
                : "{$critical} bahan kritis dan {$watch} waspada per {$date}.",
            'note' => "{$notCounted} bahan belum dihitung (tidak ada pemakaian 12 bulan, bahan mati, atau riwayat kurang dari 3 bulan), jadi tidak masuk daftar ini.",
            'critical_count' => $critical,
            'watch_count' => $watch,
            'not_counted_materials' => $notCounted,
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'alerts' => $page['rows'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
            'status' => $schema->string()->enum(self::STATUSES)->description('Tampilkan hanya kritis atau hanya waspada. Kosongkan untuk keduanya.'),
        ];
    }
}
