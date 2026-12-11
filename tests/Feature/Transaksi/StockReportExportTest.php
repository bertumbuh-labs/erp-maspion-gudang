<?php

use App\Enums\Role;
use App\Livewire\Transaksi\StockCard;
use App\Livewire\Transaksi\StockOverview;
use App\Models\Material;
use App\Models\Warehouse;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA', 'name' => 'Gudang A']);
    $this->other = Warehouse::factory()->create(['code' => 'BLG', 'name' => 'Gudang B']);
    $this->material = Material::factory()->create();
    $this->user = userWithRole(Role::User);

    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 10000, '2026-12-01'), $this->user);
    stockPoster()->post(draftReceipt($this->warehouse, $this->material, 500, '2026-12-02', 'reject'), $this->user);
    stockPoster()->post(draftReceipt($this->other, $this->material, 700, '2026-12-03'), $this->user);
});

/** Memuat isi file Excel hasil unduhan dan mengembalikan lembar aktifnya. */
function stockReportSheet(string $content): Worksheet
{
    $path = tempnam(sys_get_temp_dir(), 'sr').'.xlsx';
    file_put_contents($path, $content);
    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    return $sheet;
}

/** @return list<string> nilai semua sel lembar sebagai teks, supaya mudah dicari. */
function stockReportCells(Worksheet $sheet): array
{
    $values = [];

    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if ($cell->getValue() !== null && $cell->getValue() !== '') {
                $values[] = (string) $cell->getCalculatedValue();
            }
        }
    }

    return $values;
}

it('mengunduh PDF stok per gudang', function () {
    $response = actingAs($this->user)->get(route('trx.stock.pdf', ['gudang' => $this->warehouse->id]));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('STOK-AA-')->toContain('.pdf');
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('mengunduh Excel stok sesuai filter gudang dan memuat total', function () {
    $response = actingAs($this->user)->get(route('trx.stock.excel', ['gudang' => $this->warehouse->id]));

    $response->assertOk();
    $cells = stockReportCells(stockReportSheet($response->getContent()));

    expect(implode('|', $cells))->toContain($this->material->code);
    expect($cells)->toContain('AA')
        ->not->toContain('BLG')
        ->toContain('TOTAL')
        ->toContain('10000')
        ->toContain('500');
});

it('Excel stok tanpa filter memuat semua gudang', function () {
    $cells = stockReportCells(stockReportSheet(actingAs($this->user)->get(route('trx.stock.excel'))->getContent()));

    expect($cells)->toContain('AA')->toContain('BLG');
});

it('mengunduh PDF dan Excel kartu stok', function () {
    $query = ['gudang' => $this->warehouse->id, 'bahan' => $this->material->id];

    actingAs($this->user)->get(route('trx.stock-card.pdf', $query))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $response = actingAs($this->user)->get(route('trx.stock-card.excel', $query));
    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('KARTU-STOK-AA-');

    $cells = stockReportCells(stockReportSheet($response->getContent()));

    expect($cells)->toContain('Saldo awal')->toContain('Saldo Akhir')->toContain('10500');
});

it('kartu stok mengikuti filter status dan tanggal', function () {
    $cells = stockReportCells(stockReportSheet(actingAs($this->user)->get(route('trx.stock-card.excel', [
        'gudang' => $this->warehouse->id,
        'bahan' => $this->material->id,
        'status' => 'reject',
        'dari' => '2026-12-02',
    ]))->getContent()));

    expect($cells)->toContain('500')->not->toContain('10000');
});

it('menolak unduhan kartu stok tanpa gudang atau bahan, atau dengan filter tidak sah', function (array $query) {
    actingAs($this->user)->get(route('trx.stock-card.pdf', $query))->assertSessionHasErrors();
})->with([
    'tanpa bahan' => [['gudang' => 1]],
    'bahan tidak ada' => [['gudang' => 1, 'bahan' => 999999]],
]);

it('menolak status stok yang tidak dikenal', function () {
    actingAs($this->user)->get(route('trx.stock.pdf', ['status' => 'ngawur']))->assertSessionHasErrors('status');
});

it('hanya bisa diunduh oleh user yang login', function () {
    $this->get(route('trx.stock.pdf'))->assertRedirect();
    $this->get(route('trx.stock-card.excel', ['gudang' => 1, 'bahan' => 1]))->assertRedirect();
});

it('halaman stok dan kartu stok menampilkan tombol PDF dan Excel dengan filter yang sedang tampil', function () {
    actingAs($this->user);

    Livewire::test(StockOverview::class)
        ->set('warehouse', (string) $this->warehouse->id)
        ->set('status', 'aman')
        ->assertSeeHtml(e(route('trx.stock.pdf', ['gudang' => $this->warehouse->id, 'status' => 'aman'])))
        ->assertSeeHtml(e(route('trx.stock.excel', ['gudang' => $this->warehouse->id, 'status' => 'aman'])));

    Livewire::test(StockCard::class)
        ->assertDontSeeHtml('/kartu-stok/pdf')
        ->set('warehouse', (string) $this->warehouse->id)
        ->set('material', $this->material->id)
        ->assertSeeHtml(e(route('trx.stock-card.pdf', ['gudang' => $this->warehouse->id, 'bahan' => $this->material->id, 'status' => 'all'])))
        ->assertSeeHtml(e(route('trx.stock-card.excel', ['gudang' => $this->warehouse->id, 'bahan' => $this->material->id, 'status' => 'all'])));
});
