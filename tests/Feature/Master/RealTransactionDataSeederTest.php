<?php

use App\Enums\AdjustmentType;
use App\Enums\DocumentStatus;
use App\Models\Adjustment;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\StockLedgerEntry;
use App\Models\Warehouse;
use Database\Seeders\RealMasterDataSeeder;
use Database\Seeders\RealTransactionDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * @return list<array<string, string>>
 */
function transactionCsv(string $file): array
{
    $handle = fopen(database_path('seeders/data/transaksi/'.$file), 'r');
    $header = fgetcsv($handle, escape: '');
    $rows = [];

    while (($line = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = array_combine($header, $line);
    }

    fclose($handle);

    return $rows;
}

it('mengimpor data transaksi go-live dan aman dijalankan ulang', function () {
    $this->seed(RealMasterDataSeeder::class);
    administrator();
    $this->seed(RealTransactionDataSeeder::class);

    // Order berjalan: semua baris punya bahan, PO posted, sisa order sama dengan file
    // (sisa yang sedang di jalan masih terhitung sisa order, toleransi muat ditutup lewat closed_short).
    $lines = transactionCsv('02_purchase_order_lines.csv');
    $expectedContracts = count(array_unique(array_map(fn (array $row) => $row['supplier'].'|'.$row['contract_no'], $lines)));
    $expectedOpen = array_sum(array_map(fn (array $row) => (float) $row['open_kg'], $lines));
    $expectedClosedShort = array_sum(array_map(fn (array $row) => (float) $row['closed_short_kg'], $lines));

    expect(PurchaseOrder::count())->toBe($expectedContracts)
        ->and(PurchaseOrder::where('status', DocumentStatus::Posted->value)->count())->toBe($expectedContracts)
        ->and(PurchaseOrderLine::count())->toBe(count($lines))
        ->and(PurchaseOrderLine::all()->sum(fn (PurchaseOrderLine $line) => max(0, $line->openKg())))->toEqualWithDelta($expectedOpen, 1.0)
        ->and((float) PurchaseOrderLine::sum('closed_short_kg'))->toEqualWithDelta($expectedClosedShort, 0.5)
        ->and(PurchaseOrderLine::where('closed_short_kg', '>', 0)->whereNull('closed_short_reason')->count())->toBe(0)
        ->and(PurchaseOrder::where('contract_no', 'CM46240809-06')->exists())->toBeTrue()
        ->and(PurchaseOrder::where('contract_no', 'HY-260406')->exists())->toBeFalse();

    // Bahan penampung kontrak Ningbo ukurannya belum diketahui: nonaktif dan diberi catatan.
    $placeholder = Material::where('code', '1100-H0-0.00-OTHER')->firstOrFail();

    expect($placeholder->is_active)->toBeFalse()
        ->and($placeholder->notes)->toContain('PLACEHOLDER');

    // Kiriman: 48 sudah diterima (tanpa ETA, tidak dihitung barang di jalan), 3 masih di jalan.
    $shipmentLines = transactionCsv('03_shipment_lines.csv');
    $shipmentLine = ShipmentLine::with('poLine')->firstOrFail();
    $transit = Shipment::where('shipment_ref', 'SLPT260915-2')->firstOrFail();

    expect(Shipment::count())->toBe(51)
        ->and(ShipmentLine::count())->toBe(count($shipmentLines))
        ->and($shipmentLine->material_id)->toBe($shipmentLine->poLine->material_id)
        ->and(Shipment::whereNotNull('arrival_date')->count())->toBe(0)
        ->and($transit->etd_date->toDateString())->toBe('2026-11-23')
        ->and($transit->eta_date->toDateString())->toBe('2026-12-06')
        ->and($transit->bl_no)->toBe('HDMUTAOA13348200')
        ->and($transit->container_no)->toContain('HMMU2320338')
        ->and(Shipment::where('shipment_ref', 'SLPT260915-3')->firstOrFail()->notes)->toContain('Belum tiba')
        ->and(DB::table('vw_incoming')->distinct()->pluck('shipment_ref')->all())->toBe(['SLPT260915-2'])
        ->and((float) DB::table('vw_incoming')->sum('packing_list_kg'))->toEqualWithDelta(42849.0, 0.5);

    // Saldo awal: dokumen opening posted per gudang, buku stok sama dengan file, afkir tercatat reject.
    foreach (['AA', 'BLG'] as $code) {
        $warehouse = Warehouse::where('code', $code)->firstOrFail();
        $rows = array_filter(transactionCsv('04c_stok_awal_untuk_impor.csv'), fn (array $row) => $row['gudang'] === $code);

        expect(Adjustment::where('warehouse_id', $warehouse->id)->where('type', AdjustmentType::Opening->value)->firstOrFail()->status)->toBe(DocumentStatus::Posted)
            ->and((float) StockLedgerEntry::where('warehouse_id', $warehouse->id)->sum('qty_kg'))->toEqualWithDelta(array_sum(array_column($rows, 'opening_kg')), 1.0);
    }

    $rejectExpected = array_sum(array_map(fn (array $row) => (float) $row['opening_kg'], array_filter(transactionCsv('04c_stok_awal_untuk_impor.csv'), fn (array $row) => $row['stock_status'] === 'reject')));

    expect((float) StockLedgerEntry::where('stock_status', 'reject')->sum('qty_kg'))->toEqualWithDelta($rejectExpected, 1.0);

    // Dijalankan ulang tidak menggandakan apa pun.
    $counts = fn () => [PurchaseOrder::count(), PurchaseOrderLine::count(), Shipment::count(), Adjustment::count(), StockLedgerEntry::count(), Material::count()];
    $before = $counts();

    $this->seed(RealTransactionDataSeeder::class);

    expect($counts())->toBe($before);
});
