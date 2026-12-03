<?php

namespace Database\Seeders;

use App\Enums\AdjustmentType;
use App\Enums\MaterialForm;
use App\Enums\Role;
use App\Models\Adjustment;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Stock\StockPoster;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data transaksi go-live percobaan (revisi 2, 3 Desember 2026), CSV di database/seeders/data/transaksi.
 * Jalankan setelah RealMasterDataSeeder dan AdministratorSeeder. Aman dijalankan ulang:
 * kontrak, kiriman, dan saldo awal yang sudah ada dilewati.
 *
 * Aturan go-live (docs 04 bagian 14), tanggal go-live percobaan 30 November 2026:
 * - Order masuk lewat PO dengan `received_before_golive_kg`, bukan dokumen penerimaan.
 * - Sisa kecil karena toleransi muat (MINUS 0 di supplier) ditutup lewat `closed_short_kg`, lengkap dengan alasannya.
 * - Kiriman berstatus `received` dicatat tanpa ETD/ETA/tanggal tiba, jadi tidak dihitung sebagai barang di jalan.
 *   Tanggal SPPB atau tanggal tiba dari sumber dipakai sebagai tanggal dokumen dan ditulis di catatan.
 * - Kiriman berstatus `in_transit` membawa B/L, kontainer, dokumen pabean, tanggal B/L (ETD), dan ETA bila ada.
 *   Barangnya belum ada di stok awal dan baru diterima lewat aplikasi saat tiba.
 * - Stok awal = satu dokumen `opening` per gudang (04c, sudah digabung per bahan dan status stok),
 *   diposting lewat StockPoster (buku stok tetap hanya-tambah).
 *
 * Keputusan impor:
 * - Bahan yang belum ada di master dibuat dari key-nya. Key `...|NINGBO-BELUM-DIRINCI` (kontrak Ningbo Jinyi
 *   yang ukurannya belum diketahui) dibuat sebagai bahan placeholder nonaktif sampai PI Ningbo dirinci.
 * - Riwayat pemakaian bulanan (05_riwayat...) belum diimpor: `trx_usage_history` mensyaratkan bahan per baris,
 *   sedangkan data sumber hanya total per gudang dan divisi.
 */
class RealTransactionDataSeeder extends Seeder
{
    /** @var array<string, string> */
    private const array DIVISION_CODES = [
        'AA LOCAL' => 'AA-LOCAL',
        'AA YAPAN' => 'AA-YAPAN',
        'AIII' => 'AIII',
        'A3-MIKADO' => 'A3-MIKADO',
        'BLG' => 'BLG',
        'OTHER' => 'OTHER',
    ];

    /** @var array<string, string> */
    private const array TEMPER_CODES = ['' => 'H0', '?WARNA' => 'WARNA', '?1/5 H' => '1_5H', '?FAB' => 'FAB'];

    /** @var array<string, array<string, string>> baris master per key bahan */
    private array $masterRows = [];

    /** @var array<string, Material> */
    private array $materials = [];

    /** @var list<string> */
    private array $skipped = [];

    private const string GO_LIVE_DATE = '2026-11-30';

    private User $administrator;

    public function run(): void
    {
        $this->administrator = $this->findAdministrator();
        Auth::setUser($this->administrator);

        foreach ($this->readCsv('../01_bahan_baku.csv') as $row) {
            $this->masterRows[$row['key']] = $row;
        }

        DB::transaction(function (): void {
            $lineIds = $this->importPurchaseOrders();
            $this->importShipments($lineIds);
            $this->importOpeningStock();
        });

        foreach ($this->skipped as $message) {
            $this->command?->warn($message);
        }
    }

    private function findAdministrator(): User
    {
        $user = User::query()->role(Role::Administrator->value)->orderBy('id')->first();

        return $user ?? throw new RuntimeException('Belum ada administrator. Jalankan AdministratorSeeder lebih dulu.');
    }

    /**
     * @return array<string, int> id baris PO per "supplier|kontrak|nomor baris sumber"
     */
    private function importPurchaseOrders(): array
    {
        $suppliers = Supplier::pluck('id', 'code');
        $suppliersCurrency = Supplier::pluck('currency', 'code');
        $divisions = Division::pluck('id', 'code');
        $orders = app(OrderDocuments::class);

        $linesByContract = [];

        foreach ($this->readCsv('02_purchase_order_lines.csv') as $row) {
            $linesByContract[$row['supplier'].'|'.$row['contract_no']][] = $row;
        }

        $lineIds = [];

        foreach ($this->readCsv('01_purchase_orders.csv') as $header) {
            $contractKey = $header['supplier'].'|'.$header['contract_no'];
            $lines = $linesByContract[$contractKey] ?? [];

            if ($lines === []) {
                $this->skipped[] = "Kontrak {$header['contract_no']} dilewati: tidak ada baris yang bisa diimpor.";

                continue;
            }

            $existing = PurchaseOrder::where('supplier_id', $suppliers[$header['supplier']])->where('contract_no', $header['contract_no'])->first();

            if ($existing !== null) {
                foreach ($existing->lines as $line) {
                    $lineIds[$contractKey.'|'.$line->line_no] = $line->id;
                }

                continue;
            }

            $purchaseOrder = PurchaseOrder::create([
                'supplier_id' => $suppliers[$header['supplier']],
                'contract_no' => $header['contract_no'],
                'order_seq' => $this->nullable($header['order_seq']),
                'doc_date' => $header['order_date'],
                'currency' => $this->currency($header['currency'], (string) $suppliersCurrency[$header['supplier']]),
                'payment_terms' => $this->nullable($header['payment_terms']),
                'notes' => $this->purchaseOrderNotes($header, $lines),
            ]);

            $usedNumbers = [];

            foreach ($lines as $row) {
                if ($row['material_key'] === '') {
                    $this->skipped[] = sprintf(
                        'Baris %s #%s dilewati (ukuran "%s" tidak bisa dipetakan ke bahan): %s kg dipesan, sisa %s kg.',
                        $row['contract_no'], $row['line_no'], $row['raw_size'],
                        number_format((float) $row['ordered_kg'], 0, ',', '.'), number_format((float) $row['open_kg'], 0, ',', '.'),
                    );

                    continue;
                }

                $this->assertLineBalances($row);

                $lineNo = (int) $row['line_no'];
                $newNo = isset($usedNumbers[$lineNo]) ? max(array_keys($usedNumbers)) + 1 : $lineNo;
                $usedNumbers[$newNo] = true;

                $line = PurchaseOrderLine::create([
                    'po_id' => $purchaseOrder->id,
                    'line_no' => $newNo,
                    'division_id' => $divisions[self::DIVISION_CODES[$row['division']]],
                    'material_id' => $this->material($row['material_key'])->id,
                    'ordered_kg' => $row['ordered_kg'],
                    'unit_price_per_ton' => $this->nullable($row['unit_price_per_ton']),
                    'received_before_golive_kg' => round((float) $row['received_before_golive_kg'], 3),
                    ...$this->closedShort($row),
                ]);

                $lineIds[$contractKey.'|'.$lineNo] ??= $line->id;
            }

            if ($purchaseOrder->lines()->doesntExist()) {
                $purchaseOrder->delete();

                continue;
            }

            $orders->post($purchaseOrder, $this->administrator);
        }

        return $lineIds;
    }

    /**
     * Sisa kecil karena toleransi muat ditutup dengan alasan dari sumber.
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function closedShort(array $row): array
    {
        $kg = round((float) $row['closed_short_kg'], 3);

        if ($kg <= 0) {
            return [];
        }

        return [
            'closed_short_kg' => $kg,
            'closed_short_reason' => $this->nullable($row['closed_short_reason']) ?? 'Toleransi muat.',
            'closed_short_at' => now(),
            'closed_short_by' => $this->administrator->id,
        ];
    }

    /**
     * Sisa order = dipesan - diterima sebelum go-live - ditutup, tidak pernah minus (kelebihan terima tidak dihitung). Bagian yang sedang di jalan masih termasuk sisa order.
     *
     * @param  array<string, string>  $row
     */
    private function assertLineBalances(array $row): void
    {
        $open = max(0, (float) $row['ordered_kg'] - (float) $row['received_before_golive_kg'] - (float) $row['closed_short_kg']);

        if (abs($open - (float) $row['open_kg']) > 0.5) {
            $this->skipped[] = "Baris {$row['contract_no']} #{$row['line_no']}: sisa di file {$row['open_kg']} kg, hitungan ".round($open, 3).' kg. Dipakai hitungan dari dipesan, diterima, dan ditutup.';
        }
    }

    /**
     * @param  array<string, string>  $header
     * @param  list<array<string, string>>  $lines
     */
    private function purchaseOrderNotes(array $header, array $lines): string
    {
        $sources = array_unique(array_column($lines, 'source'));
        $assumptions = array_filter(array_unique(array_column($lines, 'asumsi')));
        $notes = ['Impor go-live dari '.implode(', ', $sources).'.'];

        if ($assumptions !== []) {
            $notes[] = 'Catatan penerimaan: '.implode('; ', $assumptions).'.';
        }

        if (in_array($header['currency'], ['', 'CNY?'], true)) {
            $notes[] = 'Mata uang belum dikonfirmasi, sementara dianggap CNY.';
        }

        return implode(' ', $notes);
    }

    /**
     * @param  array<string, int>  $lineIds
     */
    private function importShipments(array $lineIds): void
    {
        $suppliers = Supplier::pluck('id', 'code');
        $warehouses = Warehouse::pluck('id', 'code');
        $orders = app(OrderDocuments::class);

        $linesByShipment = [];

        foreach ($this->readCsv('03_shipment_lines.csv') as $row) {
            $linesByShipment[$row['shipment_ref']][] = $row;
        }

        foreach ($this->readCsv('03b_shipments.csv') as $header) {
            $supplierId = $suppliers[$header['supplier']];

            if (Shipment::where('supplier_id', $supplierId)->where('shipment_ref', $header['shipment_ref'])->exists()) {
                continue;
            }

            $rows = array_values(array_filter(
                $linesByShipment[$header['shipment_ref']] ?? [],
                fn (array $row) => isset($lineIds[$row['supplier'].'|'.$row['contract_no'].'|'.$row['line_no']]),
            ));

            if ($rows === []) {
                $this->skipped[] = "Kiriman {$header['shipment_ref']} dilewati: tidak ada baris PO yang cocok.";

                continue;
            }

            $inTransit = $header['shipment_status'] === 'in_transit';

            $shipment = Shipment::create([
                'supplier_id' => $supplierId,
                'shipment_ref' => $header['shipment_ref'],
                'doc_date' => $this->shipmentDate($header),
                'container_no' => $this->firstContainer($header['containers']),
                'bl_no' => $this->nullable($header['bl_no']),
                'customs_aju_no' => $this->nullable($header['customs_doc']),
                'etd_date' => $inTransit ? $this->nullable($header['bl_date']) : null,
                'eta_date' => $inTransit ? $this->nullable($header['eta_date']) : null,
                'notes' => $this->shipmentNotes($header),
            ]);

            foreach ($rows as $row) {
                $poLine = PurchaseOrderLine::findOrFail($lineIds[$row['supplier'].'|'.$row['contract_no'].'|'.$row['line_no']]);

                $shipment->lines()->create([
                    'po_line_id' => $poLine->id,
                    'material_id' => $poLine->material_id,
                    'warehouse_id' => $warehouses[$row['warehouse']],
                    'packing_list_kg' => $row['kg'],
                ]);
            }

            $orders->post($shipment, $this->administrator);
        }
    }

    /**
     * Kiriman yang sudah diterima memakai tanggal SPPB atau tanggal tiba dari sumber, selain itu tanggal go-live.
     *
     * @param  array<string, string>  $header
     */
    private function shipmentDate(array $header): string
    {
        return $this->nullable($header['arrival_date'])
            ?? $this->nullable($header['customs_release_date'])
            ?? $this->nullable($header['invoice_date'])
            ?? self::GO_LIVE_DATE;
    }

    private function firstContainer(string $containers): ?string
    {
        $first = trim(explode(',', $containers)[0]);

        return $first === '' ? null : $first;
    }

    /**
     * @param  array<string, string>  $header
     */
    private function shipmentNotes(array $header): string
    {
        if ($header['shipment_status'] === 'in_transit') {
            $notes = ['Belum tiba pada go-live percobaan, barangnya belum ada di stok awal. Terima lewat penerimaan saat tiba.'];
        } else {
            $notes = ['Diterima sebelum go-live: barangnya sudah ada di stok awal, jadi tidak dibuat penerimaan.'];
        }

        $notes[] = "Dasar tanggal: {$header['date_basis']}.";

        foreach (['customs_release_date' => 'Tanggal SPPB', 'arrival_date' => 'Tanggal tiba', 'bl_date' => 'Tanggal B/L', 'invoice_date' => 'Tanggal invoice'] as $column => $label) {
            if ($header[$column] !== '') {
                $notes[] = "{$label}: {$header[$column]}.";
            }
        }

        if (str_contains($header['containers'], ',')) {
            $notes[] = "Kontainer: {$header['containers']} (kolom kontainer hanya memuat yang pertama).";
        }

        if ($header['shipper'] !== '') {
            $notes[] = "Pengirim: {$header['shipper']}.";
        }

        return implode(' ', $notes);
    }

    private function importOpeningStock(): void
    {
        $warehouses = Warehouse::pluck('id', 'code');
        $poster = app(StockPoster::class);

        $byWarehouse = [];

        foreach ($this->readCsv('04c_stok_awal_untuk_impor.csv') as $row) {
            $byWarehouse[$row['gudang']]['date'] = $row['document_date'];
            $byWarehouse[$row['gudang']]['stock_date'] = $row['tanggal_stok'];

            if ((float) $row['opening_kg'] <= 0) {
                $this->skipped[] = "Stok awal {$row['gudang']} {$row['material_key']} dilewati: {$row['opening_kg']} kg.";

                continue;
            }

            $materialId = $this->material($row['material_key'])->id;
            $slot = $materialId.'|'.$row['stock_status'];
            $byWarehouse[$row['gudang']]['kg'][$slot] = ($byWarehouse[$row['gudang']]['kg'][$slot] ?? 0) + (float) $row['opening_kg'];
        }

        foreach ($byWarehouse as $code => $opening) {
            $warehouseId = $warehouses[$code];

            if (Adjustment::where('warehouse_id', $warehouseId)->where('type', AdjustmentType::Opening->value)->exists()) {
                continue;
            }

            $adjustment = Adjustment::create([
                'warehouse_id' => $warehouseId,
                'doc_date' => $opening['date'],
                'type' => AdjustmentType::Opening,
                'notes' => "Saldo awal go-live percobaan dari stok gudang per ukuran (stok per {$opening['stock_date']}). Kode gudang akhiran Z dicatat sebagai reject.",
            ]);

            foreach ($opening['kg'] as $slot => $kg) {
                [$materialId, $status] = explode('|', $slot);

                $adjustment->lines()->create([
                    'material_id' => (int) $materialId,
                    'stock_status' => $status,
                    'counted_kg' => round($kg, 3),
                ]);
            }

            $poster->post($adjustment, $this->administrator);
        }
    }

    private function material(string $key): Material
    {
        return $this->materials[$key] ??= $this->resolveMaterial($key);
    }

    private function resolveMaterial(string $key): Material
    {
        if (str_ends_with($key, '|NINGBO-BELUM-DIRINCI')) {
            return $this->placeholderMaterial($key);
        }

        $spec = isset($this->masterRows[$key]) ? $this->specFromMasterRow($this->masterRows[$key]) : $this->specFromKey($key);

        $existing = Material::findDuplicate($spec);

        if ($existing !== null) {
            return $existing;
        }

        return Material::create([
            ...$spec,
            'notes' => 'Ditambahkan dari data transaksi go-live: ukuran tidak ada di data master awal. Perlu dicek gudang.',
        ]);
    }

    /**
     * Bahan penampung untuk kontrak yang ukurannya belum diketahui. Nonaktif supaya tidak muncul di pilihan BOM dan pemakaian.
     */
    private function placeholderMaterial(string $key): Material
    {
        [, $alloy, $temper] = explode('|', $key);

        $spec = [
            'form' => MaterialForm::Other,
            'alloy_id' => $this->alloyId($alloy),
            'temper_id' => $this->temperId($temper),
            'thickness_mm' => 0,
            'diameter_mm' => null,
            'width_mm' => null,
            'length_mm' => null,
        ];

        return Material::findDuplicate($spec) ?? Material::create([
            ...$spec,
            'is_active' => false,
            'notes' => 'PLACEHOLDER: ukuran kontrak Ningbo Jinyi belum diketahui (PI belum berbentuk Excel). Ganti baris PO dengan bahan yang benar setelah PI dirinci.',
        ]);
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function specFromMasterRow(array $row): array
    {
        $form = match ($row['form']) {
            'circle' => MaterialForm::Circle,
            'sheet' => MaterialForm::Rectangle,
            'coil' => MaterialForm::Coil,
            'oval' => MaterialForm::Oval,
        };

        return [
            'form' => $form,
            'alloy_id' => $this->alloyId($row['alloy']),
            'temper_id' => $this->temperId($row['temper']),
            'thickness_mm' => $row['thickness_mm'],
            'diameter_mm' => $this->nullable($row['diameter_mm']),
            'width_mm' => $this->nullable($row['width_mm']),
            'length_mm' => $this->nullable($row['length_mm']),
        ];
    }

    /**
     * Key berbentuk BENTUK|paduan|temper|tebalxukuran, misalnya CIRCLE|1100|H0|0.80x625.
     *
     * @return array<string, mixed>
     */
    private function specFromKey(string $key): array
    {
        [$formCode, $alloy, $temper, $size] = explode('|', $key) + [null, null, null, null];
        $dimensions = array_map('floatval', explode('x', (string) $size));

        $spec = [
            'form' => match ($formCode) {
                'CIRCLE' => MaterialForm::Circle,
                'SHEET' => MaterialForm::Rectangle,
                'COIL' => MaterialForm::Coil,
                default => throw new RuntimeException("Key bahan tidak dikenal: {$key}"),
            },
            'alloy_id' => $this->alloyId((string) $alloy),
            'temper_id' => $this->temperId((string) $temper),
            'thickness_mm' => $dimensions[0],
            'diameter_mm' => null,
            'width_mm' => null,
            'length_mm' => null,
        ];

        match ($spec['form']) {
            MaterialForm::Circle => $spec['diameter_mm'] = $dimensions[1] ?? null,
            MaterialForm::Rectangle => [$spec['width_mm'], $spec['length_mm']] = [$dimensions[1] ?? null, $dimensions[2] ?? null],
            default => $spec['width_mm'] = $dimensions[1] ?? null,
        };

        return $spec;
    }

    private function alloyId(string $code): int
    {
        return Alloy::where('code', $code)->value('id') ?? throw new RuntimeException("Paduan {$code} belum ada di data master.");
    }

    private function temperId(string $written): int
    {
        $code = self::TEMPER_CODES[$written] ?? $written;

        return Temper::where('code', $code)->value('id') ?? throw new RuntimeException("Temper {$code} belum ada di data master.");
    }

    private function currency(string $written, string $fallback): string
    {
        $currency = rtrim($written, '?');

        return $currency !== '' ? $currency : ($fallback !== '' ? $fallback : 'CNY');
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function readCsv(string $file): \Generator
    {
        $handle = fopen(database_path('seeders/data/transaksi/'.$file), 'r');
        $header = fgetcsv($handle, escape: '');

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            yield array_combine($header, $line);
        }

        fclose($handle);
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
