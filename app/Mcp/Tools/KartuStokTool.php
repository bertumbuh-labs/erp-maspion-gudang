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

#[Name('stock_card')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Kartu stok: riwayat barang masuk dan keluar satu bahan (stok bagus) dalam rentang tanggal, dengan saldo awal, total masuk, total keluar, dan saldo per baris. Bawaan: bulan berjalan. Cocok untuk "Riwayat keluar-masuk 0,50 x 460 di AA bulan ini".')]
class KartuStokTool extends GudangTool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'material' => ['required', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ...$warehouseRules,
        ], [
            'from.date_format' => 'Tanggal awal harus berformat TTTT-BB-HH, misalnya 2026-12-01.',
            'to.date_format' => 'Tanggal akhir harus berformat TTTT-BB-HH, misalnya 2026-12-31.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            ...$warehouseMessages,
        ]);

        $material = $this->resolveMaterial($data['material']);

        if ($this->isAnswer($material)) {
            return $material;
        }

        $today = $this->asOf()->startOfDay();
        $from = filled($data['from'] ?? null) ? CarbonImmutable::parse($data['from']) : $today->startOfMonth();
        $to = filled($data['to'] ?? null) ? CarbonImmutable::parse($data['to']) : $today;
        $warehouse = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;

        $card = fn () => $this->database()->table('vw_stock_card')
            ->where('material_id', $material->id)
            ->where('stock_status', 'good')
            ->when($warehouse, fn ($query, string $code) => $query->where('warehouse_code', $code));

        $openingKg = (float) $card()->where('txn_date', '<', $from->toDateString())->sum('qty_kg');

        $entries = $card()
            ->whereBetween('txn_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('txn_date')
            ->orderBy('ledger_id')
            ->get();

        $inKg = (float) $entries->sum('in_kg');
        $outKg = (float) $entries->sum('out_kg');
        $closingKg = $openingKg + $inKg - $outKg;

        $page = $this->page($entries->map(fn (object $row): array => [
            'date' => $row->txn_date,
            'warehouse' => $row->warehouse_code,
            'movement' => $row->movement_type,
            'document' => $row->ref_doc_no,
            'division' => $row->division_code,
            'is_reversal' => (bool) $row->is_reversal,
            'in_kg' => $this->kg($row->in_kg),
            'out_kg' => $this->kg($row->out_kg),
            'balance_kg' => $this->kg($row->balance_kg),
        ]));

        $scope = $warehouse === null ? 'semua gudang' : $warehouse;

        return Response::structured([
            'as_of' => $today->toDateString(),
            'material' => $material->display_name,
            'material_code' => $material->code,
            'warehouse' => $warehouse,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => "Kartu stok {$material->display_name} ({$scope}), ".Fmt::date($from).' sampai '.Fmt::date($to).': '
                .($entries->isEmpty()
                    ? 'tidak ada transaksi.'
                    : 'saldo awal '.Fmt::kg($openingKg).', masuk '.Fmt::kg($inKg).', keluar '.Fmt::kg($outKg).', saldo akhir '.Fmt::kg($closingKg)." ({$entries->count()} transaksi)."),
            'opening_kg' => $this->kg($openingKg),
            'total_in_kg' => $this->kg($inKg),
            'total_out_kg' => $this->kg($outKg),
            'closing_kg' => $this->kg($closingKg),
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'entries' => $page['rows'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,50 x 460".')->required(),
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
            'from' => $schema->string()->description('Tanggal awal, format TTTT-BB-HH. Bawaan: tanggal 1 bulan ini.'),
            'to' => $schema->string()->description('Tanggal akhir, format TTTT-BB-HH. Bawaan: hari ini.'),
        ];
    }
}
