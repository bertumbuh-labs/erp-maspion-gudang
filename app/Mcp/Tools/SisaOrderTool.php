<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('open_orders')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Sisa order ke supplier yang belum datang, dikelompokkan per kontrak dan diurutkan dari yang paling lama. Bisa difilter per supplier, divisi, nomor kontrak, atau bahan. Cocok untuk "Sisa order YOTO berapa?" atau "Kontrak mana yang paling lama?".')]
class SisaOrderTool extends GudangTool
{
    private const KG_PER_TON = 1000;

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'supplier' => ['nullable', 'string', 'max:60'],
            'division' => ['nullable', 'string', 'max:40'],
            'contract_no' => ['nullable', 'string', 'max:40'],
            'material' => ['nullable', 'string', 'max:60'],
        ]);

        $supplier = filled($data['supplier'] ?? null) ? $this->resolveCode('vw_suppliers', 'supplier', 'Supplier', $data['supplier']) : null;
        $division = filled($data['division'] ?? null) ? $this->resolveCode('vw_divisions', 'division', 'Divisi', $data['division']) : null;
        $contract = filled($data['contract_no'] ?? null) ? $data['contract_no'] : null;
        $material = null;

        if (filled($data['material'] ?? null)) {
            $material = $this->resolveMaterial($data['material']);

            if ($this->isAnswer($material)) {
                return $material;
            }
        }

        $rows = $this->database()->table('vw_open_orders')
            ->where('open_kg', '>', 0)
            ->when($supplier, fn ($query, string $code) => $query->where('supplier_code', $code))
            ->when($division, fn ($query, string $code) => $query->where('division_code', $code))
            ->when($contract, fn ($query, string $value) => $query->where('contract_no', 'ilike', '%'.addcslashes($value, '%_\\').'%'))
            ->when($material, fn ($query, object $found) => $query->where('material_id', $found->id))
            ->selectRaw('COALESCE(contract_no, doc_no) AS contract, supplier_code, MIN(order_date) AS first_order_date,
                string_agg(DISTINCT division_code, \', \' ORDER BY division_code) AS divisions,
                string_agg(DISTINCT warehouse_code, \', \' ORDER BY warehouse_code) AS warehouses,
                COUNT(*) AS line_count, SUM(ordered_kg) AS ordered_kg,
                SUM(received_before_golive_kg + received_kg) AS received_kg, SUM(open_kg) AS open_kg')
            ->groupByRaw('COALESCE(contract_no, doc_no), supplier_code')
            ->orderBy('first_order_date')
            ->orderBy('contract')
            ->get();

        $asOf = $this->asOf();
        $totalOpenKg = (float) $rows->sum('open_kg');

        $page = $this->page($rows->map(fn (object $row): array => [
            'contract' => $row->contract,
            'supplier' => $row->supplier_code,
            'divisions' => $row->divisions,
            'warehouses' => $row->warehouses,
            'first_order_date' => $row->first_order_date,
            'age_days' => (int) CarbonImmutable::parse($row->first_order_date)->diffInDays($asOf->startOfDay(), true),
            'lines' => (int) $row->line_count,
            'ordered_kg' => $this->kg($row->ordered_kg),
            'received_kg' => $this->kg($row->received_kg),
            'open_kg' => $this->kg($row->open_kg),
        ]));

        return Response::structured([
            'as_of' => $asOf->toDateString(),
            'summary' => $this->summary($rows, $totalOpenKg, $supplier, $asOf),
            'total_open_ton' => $this->kg($totalOpenKg / self::KG_PER_TON),
            'total_contracts' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'contracts' => $page['rows'],
        ]);
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function summary($rows, float $totalOpenKg, ?string $supplier, CarbonInterface $asOf): string
    {
        $date = Fmt::date($asOf);
        $for = $supplier === null ? '' : " {$supplier}";

        if ($rows->isEmpty()) {
            return "Tidak ada sisa order{$for} yang belum datang per {$date}.";
        }

        $oldest = $rows->first();

        return "Sisa order{$for}: ".Fmt::tons($totalOpenKg / self::KG_PER_TON)." di {$rows->count()} kontrak per {$date}. "
            ."Terlama {$oldest->contract} sejak ".Fmt::date(CarbonImmutable::parse($oldest->first_order_date)).'.';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier' => $schema->string()->description('Supplier, contoh "YOTO", "SHENMA", "Ningbo Jinyi".'),
            'division' => $schema->string()->description('Divisi: AA-LOCAL, AA-YAPAN, AIII, A3-MIKADO, BLG, atau OTHER.'),
            'contract_no' => $schema->string()->description('Nomor kontrak atau sebagian, contoh "SLPT260210".'),
            'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460".'),
        ];
    }
}
