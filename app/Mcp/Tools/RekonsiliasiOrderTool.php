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

#[Name('po_reconciliation')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Rekonsiliasi PO per kontrak: dipesan, dikirim (kiriman final), dalam perjalanan, diterima, selisih timbang terhadap packing list, ditutup kurang, sisa, dan sisa yang belum dikirim. Menandai kontrak yang janggal (diterima atau dikirim melebihi order). Isi nomor kontrak lengkap untuk rincian per baris. Cocok untuk "Kontrak SLPT260915 sudah sampai mana?" atau "Kontrak mana yang selisih?".')]
class RekonsiliasiOrderTool extends GudangTool
{
    private const KG_PER_TON = 1000;

    /** Toleransi pembulatan, kg. */
    private const EPSILON = 0.0005;

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'supplier' => ['nullable', 'string', 'max:60'],
            'contract_no' => ['nullable', 'string', 'max:40'],
            'include_completed' => ['nullable', 'boolean'],
        ]);

        $supplier = filled($data['supplier'] ?? null) ? $this->resolveCode('vw_suppliers', 'supplier', 'Supplier', $data['supplier']) : null;
        $contract = filled($data['contract_no'] ?? null) ? trim($data['contract_no']) : null;
        $includeCompleted = (bool) ($data['include_completed'] ?? false) || $contract !== null;

        $rows = $this->database()->table('vw_po_reconciliation')
            ->when($supplier, fn ($query, string $code) => $query->where('supplier_code', $code))
            ->when($contract, fn ($query, string $value) => $query->where('contract_no', 'ilike', '%'.addcslashes($value, '%_\\').'%'))
            ->selectRaw('COALESCE(contract_no, doc_no) AS contract, supplier_code, MIN(order_date) AS first_order_date,
                COUNT(*) AS line_count, SUM(ordered_kg) AS ordered_kg, SUM(received_before_golive_kg) AS received_before_golive_kg,
                SUM(shipped_kg) AS shipped_kg, SUM(in_transit_kg) AS in_transit_kg, SUM(received_kg) AS received_kg,
                SUM(receipt_diff_kg) AS receipt_diff_kg, SUM(closed_short_kg) AS closed_short_kg,
                SUM(open_kg) AS open_kg, SUM(not_shipped_kg) AS not_shipped_kg,
                COUNT(*) FILTER (WHERE open_kg < -'.self::EPSILON.') AS over_received_lines,
                COUNT(*) FILTER (WHERE shipped_kg > ordered_kg - received_before_golive_kg - closed_short_kg + '.self::EPSILON.') AS over_shipped_lines,
                SUM(GREATEST(open_kg, 0)) AS positive_open_kg')
            ->groupByRaw('COALESCE(contract_no, doc_no), supplier_code')
            ->orderBy('first_order_date')
            ->orderBy('contract')
            ->get();

        $total = $rows->count();

        if (! $includeCompleted) {
            $rows = $rows->filter(fn (object $row): bool => (float) $row->positive_open_kg > self::EPSILON
                || (float) $row->in_transit_kg > self::EPSILON
                || $row->over_received_lines > 0
                || $row->over_shipped_lines > 0)->values();
        }

        $contracts = $rows->map(fn (object $row): array => [
            'contract' => $row->contract,
            'supplier' => $row->supplier_code,
            'first_order_date' => $row->first_order_date,
            'lines' => (int) $row->line_count,
            'ordered_kg' => $this->kg($row->ordered_kg),
            'received_before_golive_kg' => $this->kg($row->received_before_golive_kg),
            'shipped_kg' => $this->kg($row->shipped_kg),
            'in_transit_kg' => $this->kg($row->in_transit_kg),
            'received_kg' => $this->kg($row->received_kg),
            'receipt_diff_kg' => $this->kg($row->receipt_diff_kg),
            'closed_short_kg' => $this->kg($row->closed_short_kg),
            'open_kg' => $this->kg($row->open_kg),
            'not_shipped_kg' => $this->kg($row->not_shipped_kg),
            'issues' => $this->issues($row),
        ]);

        $page = $this->page($contracts);
        $flagged = $contracts->filter(fn (array $row): bool => $row['issues'] !== [])->count();

        $payload = [
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $this->summary($contracts->count(), $total, $flagged, (float) $rows->sum('not_shipped_kg'), (float) $rows->sum('in_transit_kg'), $includeCompleted),
            'note' => 'Dikirim hanya dari kiriman yang sudah final. Dalam perjalanan = packing list yang belum diterima. Selisih timbang negatif berarti yang diterima lebih sedikit dari packing list.',
            'total_contracts' => $page['total_rows'],
            'flagged_contracts' => $flagged,
            'truncated' => $page['truncated'],
            'contracts' => $page['rows'],
        ];

        if ($contract !== null && $rows->count() === 1) {
            $payload['lines'] = $this->lines($rows->first()->contract, $supplier);
        }

        return Response::structured($payload);
    }

    /**
     * @return list<string>
     */
    private function issues(object $row): array
    {
        $issues = [];

        if ($row->over_received_lines > 0) {
            $issues[] = "{$row->over_received_lines} baris diterima melebihi order.";
        }

        if ($row->over_shipped_lines > 0) {
            $issues[] = "{$row->over_shipped_lines} baris dikirim melebihi sisa order.";
        }

        if (abs((float) $row->receipt_diff_kg) > self::EPSILON) {
            $diff = (float) $row->receipt_diff_kg;
            $issues[] = 'Timbang penerimaan '.($diff < 0 ? 'kurang ' : 'lebih ').Fmt::kg(abs($diff)).' dari packing list.';
        }

        return $issues;
    }

    private function summary(int $count, int $total, int $flagged, float $notShippedKg, float $inTransitKg, bool $includeCompleted): string
    {
        if ($count === 0) {
            return $total === 0
                ? 'Tidak ada kontrak yang cocok.'
                : "Semua {$total} kontrak yang cocok sudah selesai diterima tanpa selisih. Isi include_completed untuk melihatnya.";
        }

        return "{$count} kontrak".($includeCompleted ? '' : ' yang belum selesai atau janggal').': belum dikirim '.Fmt::tons($notShippedKg / self::KG_PER_TON).', dalam perjalanan '.Fmt::tons($inTransitKg / self::KG_PER_TON).", {$flagged} ditandai janggal.";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(string $contract, ?string $supplier): array
    {
        return $this->database()->table('vw_po_reconciliation')
            ->whereRaw('COALESCE(contract_no, doc_no) = ?', [$contract])
            ->when($supplier, fn ($query, string $code) => $query->where('supplier_code', $code))
            ->orderBy('line_no')
            ->limit(self::MAX_ROWS)
            ->get()
            ->map(fn (object $row): array => [
                'line_no' => (int) $row->line_no,
                'division' => $row->division_code,
                'material' => $row->material_name,
                'ordered_kg' => $this->kg($row->ordered_kg),
                'received_before_golive_kg' => $this->kg($row->received_before_golive_kg),
                'shipped_kg' => $this->kg($row->shipped_kg),
                'in_transit_kg' => $this->kg($row->in_transit_kg),
                'received_kg' => $this->kg($row->received_kg),
                'receipt_diff_kg' => $this->kg($row->receipt_diff_kg),
                'closed_short_kg' => $this->kg($row->closed_short_kg),
                'open_kg' => $this->kg($row->open_kg),
                'not_shipped_kg' => $this->kg($row->not_shipped_kg),
            ])->all();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('Supplier, contoh "YOTO", "SHENMA", "Ningbo Jinyi".'),
            'contract_no' => $schema->string()->description('Nomor kontrak atau sebagian. Bila tepat satu kontrak cocok, rincian per baris ikut ditampilkan, termasuk yang sudah selesai.'),
            'include_completed' => $schema->boolean()->description('Sertakan kontrak yang sudah selesai diterima tanpa selisih. Bawaannya hanya yang belum selesai atau janggal.'),
        ];
    }
}
