<?php

use App\Enums\DocumentStatus;
use App\Enums\ReceiptSource;
use App\Enums\Role;
use App\Livewire\Transaksi\ReceiptForm;
use App\Livewire\Transaksi\ReceiptIndex;
use App\Livewire\Transaksi\ShipmentForm;
use App\Livewire\Transaksi\ShipmentIndex;
use App\Models\AppNotification;
use App\Models\Division;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Support\StockException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->blg = Warehouse::factory()->create(['code' => 'BLG']);
    $this->divisionAa = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $this->divisionBlg = Division::factory()->create(['warehouse_id' => $this->blg->id]);
    $this->supplier = Supplier::factory()->create(['code' => 'YOTO']);
    $this->material = Material::factory()->create();
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);
    $this->orders = app(OrderDocuments::class);

    $this->po = PurchaseOrder::create([
        'supplier_id' => $this->supplier->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19',
        'currency' => 'USD',
    ]);
    $this->aaLine = $this->po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 30000, 'received_before_golive_kg' => 5000]);
    $this->blgLine = $this->po->lines()->create(['line_no' => 2, 'division_id' => $this->divisionBlg->id, 'material_id' => $this->material->id, 'ordered_kg' => 10000]);
});

function openOrder(int $lineId): object
{
    return DB::table('vw_open_orders')->where('po_line_id', $lineId)->first();
}

it('membuat nomor PO dan kiriman tanpa gudang saat finalisasi, dan tidak mengubah stok', function () {
    $this->orders->post($this->po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'SLPT260915-3', 'doc_date' => '2026-10-25']);
    $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 20000]);
    $this->orders->post($shipment, $this->user);

    expect($this->po->doc_no)->toBe('PO-2608-0001')
        ->and($shipment->doc_no)->toBe('SHP-2610-0001')
        ->and($this->po->status)->toBe(DocumentStatus::Posted)
        ->and(DB::table('trx_stock_ledger')->count())->toBe(0);
});

it('menolak PO kosong dan kiriman ke PO yang belum final', function () {
    $empty = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'X1', 'doc_date' => '2026-08-19', 'currency' => 'USD']);

    expect(fn () => $this->orders->post($empty, $this->user))->toThrow(StockException::class, 'belum punya baris');

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'S1', 'doc_date' => '2026-10-25']);
    $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 100]);

    expect(fn () => $this->orders->post($shipment, $this->user))->toThrow(StockException::class, 'PO yang sudah final');
});

it('menghitung sisa order dengan memperhitungkan penerimaan sebelum go-live, penerimaan, reject, dan tutup sisa', function () {
    $this->orders->post($this->po, $this->user);

    expect((float) openOrder($this->aaLine->id)->open_kg)->toBe(25000.0)
        ->and(openOrder($this->aaLine->id)->fulfillment_status)->toBe('partial')
        ->and(openOrder($this->blgLine->id)->fulfillment_status)->toBe('open');

    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::LocalSupplier, 'supplier_id' => $this->supplier->id]);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $this->aaLine->id, 'received_kg' => 9000, 'quality' => 'good']);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $this->aaLine->id, 'received_kg' => 1000, 'quality' => 'reject']);

    expect((float) openOrder($this->aaLine->id)->open_kg)->toBe(25000.0);

    stockPoster()->post($receipt, $this->user);

    expect((float) openOrder($this->aaLine->id)->received_kg)->toBe(10000.0)
        ->and((float) openOrder($this->aaLine->id)->open_kg)->toBe(15000.0);

    $this->orders->closeShort($this->aaLine, 15000, 'Tidak akan dikirim', $this->superUser);

    expect((float) openOrder($this->aaLine->id)->open_kg)->toBe(0.0)
        ->and(openOrder($this->aaLine->id)->fulfillment_status)->toBe('closed_short');

    stockPoster()->void($receipt, $this->superUser, 'salah');

    expect((float) openOrder($this->aaLine->id)->received_kg)->toBe(0.0);
});

it('menyatakan PO diterima penuh bila sisa nol tanpa tutup sisa', function () {
    $this->orders->post($this->po, $this->user);

    $receipt = Receipt::create(['warehouse_id' => $this->blg->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::LocalSupplier, 'supplier_id' => $this->supplier->id]);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $this->blgLine->id, 'received_kg' => 10000, 'quality' => 'good']);
    stockPoster()->post($receipt, $this->user);

    expect(openOrder($this->blgLine->id)->fulfillment_status)->toBe('received');
});

it('hanya super user yang menutup sisa order, wajib dengan alasan, dan administrator diberi notifikasi', function () {
    $this->orders->post($this->po, $this->user);

    expect(fn () => $this->orders->closeShort($this->aaLine, 1000, 'alasan', $this->user))->toThrow(StockException::class, 'super user');
    expect(fn () => $this->orders->closeShort($this->aaLine, 1000, '', $this->superUser))->toThrow(StockException::class, 'Alasan');
    expect(fn () => $this->orders->closeShort($this->aaLine, 99999, 'terlalu besar', $this->superUser))->toThrow(StockException::class, 'melebihi sisa');

    $this->orders->closeShort($this->aaLine, 6000, 'Sisa lama 8 bulan', $this->superUser);

    expect($this->aaLine->fresh()->closed_short_reason)->toBe('Sisa lama 8 bulan')
        ->and($this->aaLine->fresh()->closed_short_by)->toBe($this->superUser->id)
        ->and(AppNotification::where('role', 'administrator')->where('type', 'po_closed_short')->count())->toBe(1);
});

it('satu kiriman berisi beberapa gudang dan menghasilkan beberapa penerimaan', function () {
    $this->orders->post($this->po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'SLPT260915-3', 'doc_date' => '2026-10-25', 'etd_date' => '2026-10-25', 'eta_date' => now()->addDays(10)->toDateString()]);
    $aaShipmentLine = $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 20000]);
    $blgShipmentLine = $shipment->lines()->create(['po_line_id' => $this->blgLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->blg->id, 'packing_list_kg' => 8000]);
    $this->orders->post($shipment, $this->user);

    expect(DB::table('vw_incoming')->where('shipment_id', $shipment->id)->count())->toBe(2)
        ->and($shipment->fresh()->load('lines')->transitStatus())->toBe('in_transit');

    foreach ([[$this->aa, $aaShipmentLine, 20100], [$this->blg, $blgShipmentLine, 8000]] as [$warehouse, $line, $kg]) {
        $receipt = Receipt::create(['warehouse_id' => $warehouse->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->supplier->id]);
        $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $line->po_line_id, 'shipment_line_id' => $line->id, 'received_kg' => $kg, 'quality' => 'good']);
        stockPoster()->post($receipt, $this->user);
    }

    expect(DB::table('vw_incoming')->count())->toBe(0)
        ->and($shipment->fresh()->load('lines')->transitStatus())->toBe('received');

    $variance = DB::table('vw_receipt_variance')->orderBy('receipt_line_id')->get();

    expect((float) $variance[0]->diff_kg)->toBe(100.0)
        ->and($variance[0]->exceeds_tolerance)->toBeFalse()
        ->and($variance[1]->exceeds_tolerance)->toBeFalse();

    DB::table('app_settings')->where('key', 'receipt_variance_pct')->update(['value' => '0.1']);

    expect(DB::table('vw_receipt_variance')->where('exceeds_tolerance', true)->count())->toBe(1);
});

it('menolak penerimaan yang gudang atau bahannya tidak cocok dengan kiriman', function () {
    $this->orders->post($this->po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'S2', 'doc_date' => '2026-10-25']);
    $line = $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 100]);
    $this->orders->post($shipment, $this->user);

    $wrongWarehouse = Receipt::create(['warehouse_id' => $this->blg->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->supplier->id]);
    $wrongWarehouse->lines()->create(['material_id' => $this->material->id, 'shipment_line_id' => $line->id, 'received_kg' => 100]);

    expect(fn () => stockPoster()->post($wrongWarehouse, $this->user))->toThrow(StockException::class, 'Gudang baris kiriman');

    $other = Material::factory()->create();
    $wrongMaterial = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->supplier->id]);
    $wrongMaterial->lines()->create(['material_id' => $other->id, 'shipment_line_id' => $line->id, 'received_kg' => 100]);

    expect(fn () => stockPoster()->post($wrongMaterial, $this->user))->toThrow(StockException::class, 'Bahan pada baris');
});

it('tidak membolehkan PO atau kiriman dibatalkan selama masih dipakai dokumen lain', function () {
    $this->orders->post($this->po, $this->user);

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'S3', 'doc_date' => '2026-10-25']);
    $line = $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 100]);
    $this->orders->post($shipment, $this->user);

    expect(fn () => $this->orders->void($this->po, $this->superUser, 'batal'))->toThrow(StockException::class, 'sudah dipakai di kiriman');

    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->supplier->id]);
    $receipt->lines()->create(['material_id' => $this->material->id, 'shipment_line_id' => $line->id, 'received_kg' => 100]);

    expect(fn () => $this->orders->void($shipment, $this->superUser, 'batal'))->toThrow(StockException::class, 'sudah dipakai di penerimaan');

    $receipt->lines()->delete();
    $receipt->delete();
    $this->orders->void($shipment, $this->superUser, 'batal');
    $this->orders->void($this->po, $this->superUser, 'batal');

    expect($this->po->status)->toBe(DocumentStatus::Void)
        ->and(DB::table('vw_open_orders')->count())->toBe(0);
});

it('tidak mengunci PO dan kiriman oleh kunci periode', function () {
    PeriodClosing::create(['warehouse_id' => $this->aa->id, 'period' => '2026-08', 'closed_at' => now(), 'closed_by' => $this->superUser->id]);

    $this->orders->post($this->po, $this->user);

    expect($this->po->status)->toBe(DocumentStatus::Posted);
});

it('menampilkan baris PO yang sudah tersimpan di draft kiriman walau di luar 300 pilihan pertama', function () {
    $filler = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'A-FILLER', 'doc_date' => '2026-08-01', 'currency' => 'USD']);
    $now = now();

    DB::table('trx_purchase_order_lines')->insert(collect(range(1, 320))->map(fn (int $number): array => [
        'po_id' => $filler->id, 'line_no' => $number, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id,
        'ordered_kg' => 1000, 'created_at' => $now, 'updated_at' => $now,
    ])->all());
    $this->orders->post($filler, $this->superUser);

    $last = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'Z-LAST', 'doc_date' => '2026-08-02', 'currency' => 'USD']);
    $lastLine = $last->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 8000]);
    $this->orders->post($last, $this->superUser);

    $draft = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'INV-LAST', 'doc_date' => '2026-10-01']);
    $draft->lines()->create(['po_line_id' => $lastLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 4000]);

    $this->actingAs($this->superUser);

    $form = Livewire::test(ShipmentForm::class, ['document' => $draft->id]);
    $options = $form->instance()->poLineOptions();

    expect($options)->toHaveKey($lastLine->id)
        ->and($options[$lastLine->id])->toContain('Z-LAST #1')
        ->and(count($options))->toBe(301)
        ->and(array_key_first($options))->not->toBe($lastLine->id)
        ->and(array_key_last($options))->toBe($lastLine->id);

    $form->assertSet('lines.0.po_line_id', (string) $lastLine->id)->assertSee('Z-LAST #1');
});

it('menampilkan baris PO yang sudah tersimpan di draft penerimaan walau di luar 300 pilihan pertama', function () {
    $filler = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'A-FILLER', 'doc_date' => '2026-08-01', 'currency' => 'USD']);
    $now = now();

    DB::table('trx_purchase_order_lines')->insert(collect(range(1, 320))->map(fn (int $number): array => [
        'po_id' => $filler->id, 'line_no' => $number, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id,
        'ordered_kg' => 1000, 'created_at' => $now, 'updated_at' => $now,
    ])->all());
    $this->orders->post($filler, $this->superUser);

    $last = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'contract_no' => 'Z-LAST', 'doc_date' => '2026-08-02', 'currency' => 'USD']);
    $lastLine = $last->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 8000]);
    $this->orders->post($last, $this->superUser);

    $draft = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => '2026-11-01', 'source' => ReceiptSource::LocalSupplier, 'supplier_id' => $this->supplier->id]);
    $draft->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $lastLine->id, 'received_kg' => 4000, 'quality' => 'good']);

    $this->actingAs($this->superUser);

    $form = Livewire::test(ReceiptForm::class, ['document' => $draft->id]);
    $options = $form->instance()->poLineOptions();

    expect($options)->toHaveKey($lastLine->id)
        ->and($options[$lastLine->id])->toContain('Z-LAST #1')
        ->and(count($options))->toBe(301);

    $form->assertSet('lines.0.po_line_id', (string) $lastLine->id)->assertSee('Z-LAST #1');
});

it('tetap menampilkan supplier dan gudang nonaktif yang sudah tersimpan di draft kiriman', function () {
    $draft = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'INV-OLD', 'doc_date' => '2026-10-01']);
    $draft->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 4000]);
    $this->supplier->update(['is_active' => false]);
    $this->aa->update(['is_active' => false]);

    $this->actingAs($this->superUser);

    $page = Livewire::test(ShipmentForm::class, ['document' => $draft->id]);

    expect($page->instance()->supplierOptions())->toHaveKey($this->supplier->id)
        ->and($page->instance()->warehouseOptions($page->instance()->lineIds('warehouse_id'), writableOnly: false))->toHaveKey($this->aa->id)
        ->and($page->instance()->warehouseOptions(null, writableOnly: false))->not->toHaveKey($this->aa->id);
});

it('menampilkan tanggal tiba di daftar kiriman', function () {
    $this->orders->post($this->po, $this->superUser);
    $arrived = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'INV-TIBA', 'doc_date' => '2026-10-01', 'eta_date' => '2026-10-20', 'arrival_date' => '2026-10-22']);
    $arrived->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 4000]);
    $this->orders->post($arrived, $this->superUser);

    $this->actingAs($this->superUser);

    Livewire::test(ShipmentIndex::class)->assertSee('Tiba')->assertSee('22-10-2026')->assertSee('20-10-2026');
});

it('menampilkan kontainer, tanggal tiba, surat jalan, dan berat reject di daftar penerimaan', function () {
    $this->orders->post($this->po, $this->superUser);
    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'INV-RCV', 'container_no' => 'TGBU1234567', 'doc_date' => '2026-10-01', 'arrival_date' => '2026-10-22']);
    $shipment->lines()->create(['po_line_id' => $this->aaLine->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 4000]);
    $this->orders->post($shipment, $this->superUser);

    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => '2026-10-25', 'source' => ReceiptSource::ImportShipment, 'supplier_id' => $this->supplier->id, 'shipment_id' => $shipment->id, 'delivery_note_no' => 'SJ-778']);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $this->aaLine->id, 'received_kg' => 3500, 'quality' => 'good']);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $this->aaLine->id, 'received_kg' => 250, 'quality' => 'reject']);

    $this->actingAs($this->superUser);

    Livewire::test(ReceiptIndex::class)->assertSee(['TGBU1234567', '22-10-2026', 'SJ-778', 'Reject']);
});
