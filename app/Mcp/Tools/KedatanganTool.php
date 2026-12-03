<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('incoming')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Kiriman supplier yang akan datang atau sudah tiba tapi belum diterima penuh, per kiriman, urut dari ETA terdekat. Jadwal di ERP hanya mencakup 30 hari ke depan (kiriman yang lewat ETA ikut tampil dan ditandai terlambat). Cocok untuk "Apa yang datang 2 minggu ini?".')]
class KedatanganTool extends GudangTool
{
    /** Jendela view vw_incoming (docs 04): 30 hari ke depan. */
    private const MAX_DAYS = 30;

    private const KG_PER_TON = 1000;

    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            ...$warehouseRules,
        ], [
            'days.max' => 'Jadwal kedatangan di ERP hanya mencakup '.self::MAX_DAYS.' hari ke depan.',
            'days.min' => 'Jumlah hari minimal 1.',
            'days.integer' => 'Jumlah hari harus berupa angka.',
            ...$warehouseMessages,
        ]);

        $days = (int) ($data['days'] ?? self::MAX_DAYS);
        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;
        $today = $this->asOf()->startOfDay();
        $until = $today->addDays($days);

        $shipments = $this->database()->table('vw_incoming')
            ->whereRaw('COALESCE(arrival_date, eta_date) <= ?', [$until->toDateString()])
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->selectRaw('shipment_id, doc_no, shipment_ref, container_no, supplier_code, etd_date, eta_date, arrival_date,
                transit_status, COALESCE(arrival_date, eta_date) AS expected_date,
                string_agg(DISTINCT warehouse_code, \', \' ORDER BY warehouse_code) AS warehouses,
                string_agg(DISTINCT contract_no, \', \' ORDER BY contract_no) AS contracts,
                COUNT(*) AS line_count, SUM(packing_list_kg) AS packing_list_kg, SUM(remaining_kg) AS remaining_kg')
            ->groupBy('shipment_id', 'doc_no', 'shipment_ref', 'container_no', 'supplier_code', 'etd_date', 'eta_date', 'arrival_date', 'transit_status')
            ->orderBy('expected_date')
            ->orderBy('shipment_id')
            ->get();

        $totalRemainingKg = (float) $shipments->sum('remaining_kg');

        $page = $this->page($shipments->map(fn (object $row): array => [
            'shipment' => $row->shipment_ref ?? $row->doc_no,
            'doc_no' => $row->doc_no,
            'container_no' => $row->container_no,
            'supplier' => $row->supplier_code,
            'contracts' => $row->contracts,
            'warehouses' => $row->warehouses,
            'status' => $row->transit_status,
            'etd_date' => $row->etd_date,
            'eta_date' => $row->eta_date,
            'arrival_date' => $row->arrival_date,
            'days_late' => $row->arrival_date === null && $row->eta_date !== null && $row->eta_date < $today->toDateString()
                ? (int) CarbonImmutable::parse($row->eta_date)->diffInDays($today, true)
                : 0,
            'lines' => (int) $row->line_count,
            'packing_list_kg' => $this->kg($row->packing_list_kg),
            'remaining_kg' => $this->kg($row->remaining_kg),
        ]));

        $date = Fmt::date($today);
        $where = $warehouse === null ? '' : " ke {$warehouse}";

        return Response::structured([
            'as_of' => $today->toDateString(),
            'window_days' => $days,
            'summary' => $shipments->isEmpty()
                ? "Belum ada jadwal kiriman{$where} dalam {$days} hari ke depan per {$date}."
                : "{$shipments->count()} kiriman{$where} dalam {$days} hari ke depan, total ".Fmt::tons($totalRemainingKg / self::KG_PER_TON)." belum diterima per {$date}.",
            'total_remaining_ton' => $this->kg($totalRemainingKg / self::KG_PER_TON),
            'total_shipments' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'shipments' => $page['rows'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(1)->max(self::MAX_DAYS)->description('Berapa hari ke depan (1 sampai 30). Bawaan 30.'),
            'warehouse' => $schema->string()->description('Kode gudang tujuan: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
        ];
    }
}
