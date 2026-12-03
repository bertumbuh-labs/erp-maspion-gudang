<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('period_closing_status')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Status kunci (tutup buku) periode per gudang untuk satu tanggal: terkunci, dibuka kembali, atau belum ditutup, ditambah periode terkunci terbaru. Dokumen yang mengubah stok (penerimaan, pengeluaran, transfer, penyesuaian) tidak bisa dibuat, diubah, atau dibatalkan di periode terkunci; PO dan kiriman tidak terkena kunci. Cocok untuk "Apakah Oktober di gudang AA sudah ditutup?".')]
class StatusPeriodeTool extends GudangTool
{
    private const RECENT_LOCKED = 6;

    public function handle(Request $request): Response|ResponseFactory
    {
        [$warehouseRules, $warehouseMessages] = $this->warehouseValidation();

        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            ...$warehouseRules,
        ], [
            'date.date_format' => 'Tanggal harus berformat YYYY-MM-DD, contoh 2026-10-15.',
            'date.after' => 'Tanggal tidak masuk akal.',
            'date.before' => 'Tanggal tidak masuk akal.',
            ...$warehouseMessages,
        ]);

        $date = filled($data['date'] ?? null) ? CarbonImmutable::parse($data['date']) : $this->asOf();
        $warehouseCode = filled($data['warehouse'] ?? null) ? $data['warehouse'] : null;
        $period = $date->format('Y-m');

        $warehouses = $this->database()->table('vw_warehouses')
            ->when($warehouseCode, fn ($query, string $code) => $query->where('code', $code))
            ->orderBy('code')
            ->get(['code', 'name']);

        if ($warehouses->isEmpty()) {
            throw ValidationException::withMessages(['warehouse' => 'Gudang tidak ditemukan.']);
        }

        $closings = $this->database()->table('vw_period_closings')
            ->whereIn('warehouse_code', $warehouses->pluck('code'))
            ->orderByDesc('period')
            ->get()
            ->groupBy('warehouse_code');

        $rows = $warehouses->map(function (object $warehouse) use ($closings, $period): array {
            $own = $closings->get($warehouse->code, collect());
            $current = $own->firstWhere('period', $period);
            $locked = $own->where('is_locked', true);

            return [
                'warehouse' => $warehouse->code,
                'period' => $period,
                'state' => match (true) {
                    $current === null => 'belum_ditutup',
                    $current->is_locked => 'terkunci',
                    default => 'dibuka_kembali',
                },
                'is_locked' => $current?->is_locked === true,
                'closed_at' => $current?->closed_at,
                'reopened_at' => $current?->reopened_at,
                'reopen_reason' => $current?->reopen_reason,
                'latest_locked_period' => $locked->first()?->period,
                'recent_locked_periods' => $locked->pluck('period')->take(self::RECENT_LOCKED)->values()->all(),
            ];
        });

        $lockedCodes = $rows->where('is_locked', true)->pluck('warehouse');

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'date' => $date->toDateString(),
            'period' => $period,
            'summary' => $lockedCodes->isEmpty()
                ? 'Periode '.Fmt::monthYear($date)." terbuka di semua gudang yang dicek ({$rows->count()}). Dokumen stok bertanggal ".Fmt::date($date).' boleh dibuat.'
                : 'Periode '.Fmt::monthYear($date).' TERKUNCI di gudang '.$lockedCodes->implode(', ').'. Dokumen stok bertanggal '.Fmt::date($date).' di gudang itu akan ditolak ERP.',
            'note' => 'Kunci hanya berlaku untuk dokumen yang mengubah stok. PO dan kiriman tidak terkena. Membuka kembali periode dilakukan manusia di ERP.',
            'warehouses' => $rows->values()->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Tanggal dokumen yang akan dibuat, YYYY-MM-DD. Kosong berarti hari ini.'),
            'warehouse' => $schema->string()->description('Kode gudang: AA, A3, A3-MKD, atau BLG. Kosongkan untuk semua gudang.'),
        ];
    }
}
