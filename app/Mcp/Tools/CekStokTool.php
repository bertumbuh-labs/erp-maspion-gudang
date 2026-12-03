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

#[Name('check_stock')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Stok satu bahan per gudang, sisa order di jalan, rata-rata pemakaian, dan daya tahan stok. Bahan bisa ditulis sebagai ukuran ("0,50 x 460"), kode ERP, atau kode gudang lama. Bila ukuran cocok dengan beberapa bahan (misalnya beda temper), hasilnya daftar pilihan.')]
class CekStokTool extends GudangTool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate(
            ['material' => ['required', 'string', 'max:60'], ...$warehouseRules],
            $warehouseMessages,
        );

        $material = $this->resolveMaterial($data['material']);

        if ($this->isAnswer($material)) {
            return $material;
        }

        $asOf = $this->asOf();
        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;

        $rows = $this->database()->table('vw_stock_runway')
            ->where('material_id', $material->id)
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->orderBy('warehouse_code')
            ->get()
            ->map(fn (object $row): array => [
                'warehouse' => $row->warehouse_code,
                'stock_kg' => $this->kg($row->stock_good_kg),
                'reject_kg' => $this->kg($row->stock_reject_kg),
                'open_order_kg' => $this->kg($row->open_order_kg),
                'avg_monthly_usage_kg' => $row->avg_monthly_kg === null ? null : $this->kg($row->avg_monthly_kg),
                'runway_months' => $this->months($row->runway_months),
                'status' => $row->status,
                'alert_reason' => $row->alert_reason,
            ])
            ->values();

        $lastTransaction = $this->database()->table('vw_stock_current')
            ->where('material_id', $material->id)
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code))
            ->max('last_txn_date');

        return Response::structured([
            'material' => $material->display_name,
            'material_code' => $material->code,
            'as_of' => $asOf->toDateString(),
            'last_transaction_date' => $lastTransaction,
            'summary' => $this->summary($material->display_name, $rows->all(), $warehouse, $asOf),
            'per_warehouse' => $rows->all(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function summary(string $name, array $rows, ?string $warehouse, CarbonInterface $asOf): string
    {
        $date = Fmt::date($asOf);
        $where = $warehouse === null ? '' : " di {$warehouse}";

        if ($rows === []) {
            return "Belum ada catatan stok untuk {$name}{$where} per {$date}.";
        }

        $parts = array_map(function (array $row): string {
            $runway = $row['runway_months'] === null
                ? 'daya tahan belum bisa dihitung'
                : 'daya tahan '.Fmt::months($row['runway_months']).' ('.$row['status'].')';

            return "{$row['warehouse']}: stok ".Fmt::kg($row['stock_kg']).', sisa order '.Fmt::kg($row['open_order_kg']).", {$runway}";
        }, $rows);

        return "{$name}{$where}, ".implode('; ', $parts)." per {$date}.";
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460" atau "BBC050-0460DL".')->required(),
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
        ];
    }
}
