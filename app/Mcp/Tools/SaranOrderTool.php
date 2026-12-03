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

#[Name('reorder_suggestion')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Saran jumlah order per bahan untuk bahan yang kritis atau waspada. Dihitung dari stok bagus, sisa order yang masih di jalan, buffer, rata-rata pemakaian 12 bulan, dan lead time supplier: target = titik order ulang + pemakaian selama cover_months bulan, saran = target dikurangi (stok + sisa order), dibulatkan ke atas. Hanya saran untuk dibahas manusia, bukan order. Cocok untuk "Apa yang perlu diorder dan berapa?".')]
class SaranOrderTool extends GudangTool
{
    private const STATUSES = ['kritis', 'waspada'];

    private const KG_PER_TON = 1000;

    private const DEFAULT_COVER_MONTHS = 3;

    private const DEFAULT_ROUND_KG = 500;

    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', self::STATUSES)],
            'cover_months' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'round_to_kg' => ['nullable', 'integer', 'min:1', 'max:5000'],
            ...$warehouseRules,
        ], [
            'status.in' => "Status ':input' tidak dikenal. Pilihan: ".implode(', ', self::STATUSES).'.',
            'cover_months.max' => 'cover_months maksimal 12 bulan.',
            'cover_months.min' => 'cover_months tidak boleh negatif.',
            'round_to_kg.max' => 'round_to_kg maksimal 5.000 kg.',
            'round_to_kg.min' => 'round_to_kg minimal 1 kg.',
            ...$warehouseMessages,
        ]);

        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;
        $status = filled($data['status'] ?? null) ? $data['status'] : null;
        $coverMonths = (float) ($data['cover_months'] ?? self::DEFAULT_COVER_MONTHS);
        $roundKg = (int) ($data['round_to_kg'] ?? self::DEFAULT_ROUND_KG);

        $suggestions = $this->database()->table('vw_reorder_alert')
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->when($status, fn ($query, string $value) => $query->where('status', $value))
            ->orderByRaw("CASE status WHEN 'kritis' THEN 0 ELSE 1 END")
            ->orderByRaw('runway_months ASC NULLS FIRST')
            ->orderBy('warehouse_code')
            ->orderBy('material_code')
            ->get()
            ->map(fn (object $row): array => $this->suggest($row, $coverMonths, $roundKg));

        $page = $this->page($suggestions);
        $totalKg = (float) $suggestions->sum('suggested_order_kg');
        $perWarehouse = $suggestions->groupBy('warehouse')->map(fn ($rows, string $code): array => [
            'warehouse' => $code,
            'materials' => $rows->where('suggested_order_kg', '>', 0)->count(),
            'suggested_order_kg' => $this->kg($rows->sum('suggested_order_kg')),
        ])->values()->all();

        $date = Fmt::date($this->asOf());
        $needing = $suggestions->where('suggested_order_kg', '>', 0)->count();

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $suggestions->isEmpty()
                ? "Tidak ada bahan kritis atau waspada per {$date}, jadi tidak ada saran order."
                : "{$needing} bahan disarankan diorder, total ".Fmt::tons($totalKg / self::KG_PER_TON)." per {$date} (cover {$coverMonths} bulan, dibulatkan {$roundKg} kg).",
            'method' => 'target = titik order ulang (buffer + pemakaian rata-rata selama lead time) + pemakaian rata-rata selama cover_months. saran = target - (stok bagus + sisa order), dibulatkan ke atas.',
            'caution' => 'Dari rata-rata pemakaian 12 bulan, tanpa musiman, rencana produksi, atau minimum order supplier. Jadikan bahan diskusi, bukan keputusan.',
            'cover_months' => $coverMonths,
            'round_to_kg' => $roundKg,
            'total_suggested_ton' => $this->kg($totalKg / self::KG_PER_TON),
            'per_warehouse' => $perWarehouse,
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'suggestions' => $page['rows'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function suggest(object $row, float $coverMonths, int $roundKg): array
    {
        $position = (float) $row->stock_good_kg + (float) $row->open_order_kg;
        $average = $row->avg_monthly_kg === null ? null : (float) $row->avg_monthly_kg;
        $target = $average === null ? null : (float) $row->reorder_point_kg + $average * $coverMonths;
        $suggested = null;
        $note = null;

        if ($target === null) {
            $note = 'Pemakaian rata-rata tidak tersedia, jumlah tidak bisa dihitung.';
        } else {
            $suggested = max(0.0, ceil(max($target - $position, 0) / $roundKg) * $roundKg);

            if ($suggested === 0.0) {
                $note = 'Sisa order yang berjalan sudah cukup menutup target.';
            }
        }

        return [
            'warehouse' => $row->warehouse_code,
            'material' => $row->material_name,
            'material_code' => $row->material_code,
            'status' => $row->status,
            'alert_reason' => $row->alert_reason,
            'stock_kg' => $this->kg($row->stock_good_kg),
            'open_order_kg' => $this->kg($row->open_order_kg),
            'position_kg' => $this->kg($position),
            'buffer_kg' => $this->kg($row->buffer_kg),
            'reorder_point_kg' => $this->kg($row->reorder_point_kg),
            'avg_monthly_kg' => $average === null ? null : $this->kg($average),
            'lead_time_days' => (int) $row->lead_time_days,
            'runway_months' => $this->months($row->runway_months),
            'target_kg' => $target === null ? null : $this->kg($target),
            'suggested_order_kg' => $suggested === null ? null : $this->kg($suggested),
            'note' => $note,
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
            'status' => $schema->string()->enum(self::STATUSES)->description('Hanya yang kritis atau hanya waspada. Kosongkan untuk keduanya.'),
            'cover_months' => $schema->number()->description('Berapa bulan pemakaian yang ingin ditutup setelah barang datang, di luar lead time. Bawaan 3, maksimal 12.'),
            'round_to_kg' => $schema->integer()->description('Pembulatan ke atas jumlah saran, dalam kg. Bawaan 500.'),
        ];
    }
}
