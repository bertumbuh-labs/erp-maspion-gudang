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

    // Order berjalan: PO posted, sisa order sama dengan file (kelebihan terima tidak dihitung sebagai sisa),
    // baris tanpa ukuran dilewati.
    $importable = array_filter(transactionCsv('02_purchase_order_lines.csv'), fn (array $row) => $row['material_key'] !== '');
    $expectedContracts = count(array_unique(array_map(fn (array $row) => $row['supplier'].'|'.$row['contract_no'], $importable)));
    $expectedOpen = array_sum(array_map(fn (array $row) => (float) $row['open_kg'], $importable));

    expect(PurchaseOrder::count())->toBe($expectedContracts)
        ->and(PurchaseOrder::where('status', DocumentStatus::Posted->value)->count())->toBe($expectedContracts)
        ->and(PurchaseOrderLine::count())->toBe(count($importable))
        ->and(PurchaseOrderLine::all()->sum(fn (PurchaseOrderLine $line) => max(0, $line->openKg())))->toEqualWithDelta($expectedOpen, 1.0)
        ->and(PurchaseOrder::where('contract_no', 'CM46240809')->firstOrFail()->lines->pluck('line_no')->all())->toBe([1, 2, 3, 4, 5, 6]);

    // Kiriman yang sudah diterima: menunjuk ke baris PO dan tidak dihitung sebagai barang di jalan.
    $shipmentLine = ShipmentLine::with('poLine')->firstOrFail();

    expect(Shipment::count())->toBe(51)
        ->and(ShipmentLine::count())->toBe(count(transactionCsv('03_shipment_lines_diterima.csv')))
        ->and(DB::table('vw_incoming')->count())->toBe(0)
        ->and($shipmentLine->material_id)->toBe($shipmentLine->poLine->material_id);

    // Saldo awal: dokumen opening posted, buku stok sama dengan file gudang.
    foreach (['AA', 'BLG'] as $code) {
        $warehouse = Warehouse::where('code', $code)->firstOrFail();
        $expected = array_sum(array_map(
            fn (array $row) => (float) $row['stok_kg'],
            array_filter(transactionCsv('04_stok_awal_per_ukuran.csv'), fn (array $row) => $row['gudang'] === $code && (float) $row['stok_kg'] > 0),
        ));

        expect(Adjustment::where('warehouse_id', $warehouse->id)->where('type', AdjustmentType::Opening->value)->firstOrFail()->status)->toBe(DocumentStatus::Posted)
            ->and((float) StockLedgerEntry::where('warehouse_id', $warehouse->id)->sum('qty_kg'))->toEqualWithDelta($expected, 1.0);
    }

    // Dijalankan ulang tidak menggandakan apa pun.
    $counts = fn () => [PurchaseOrder::count(), PurchaseOrderLine::count(), Shipment::count(), Adjustment::count(), StockLedgerEntry::count(), Material::count()];
    $before = $counts();

    $this->seed(RealTransactionDataSeeder::class);

    expect($counts())->toBe($before);
});
