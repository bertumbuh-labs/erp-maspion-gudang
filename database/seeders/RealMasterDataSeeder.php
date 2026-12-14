<?php

namespace Database\Seeders;

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Enums\MovementClass;
use App\Models\Alloy;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Bahan dan parameter stok dari data seed gudang (2 Desember 2026), file CSV di database/seeders/data.
 * Produk, alias, dan BOM diimpor oleh ProductBomSeeder. Aman dijalankan ulang: data yang sudah ada dilewati.
 *
 * Keputusan impor (pemilik, 2 Desember 2026):
 * - Jenis cor hanya atribut: kosong bila tidak tercatat atau tercatat CC dan DC sekaligus.
 * - Bahan tanpa temper dianggap H0 dan diberi catatan.
 * - Bahan bertemper tidak dikenal, oval, dan berat timbangan yang menyimpang jauh
 *   diimpor nonaktif sampai dicek gudang.
 */
class RealMasterDataSeeder extends Seeder
{
    use ReadsSeedCsv;

    /** Selisih berat timbangan dari rumus yang dianggap mencurigakan. */
    private const string WEIGHT_FLAG = 'berat manual beda';

    /** @var array<string, string> */
    private const array UNKNOWN_TEMPERS = [
        '?WARNA' => 'WARNA',
        '?1/5 H' => '1_5H',
        '?FAB' => 'FAB',
    ];

    public function run(): void
    {
        $this->call([
            WarehouseSeeder::class,
            AlloySeeder::class,
            TemperSeeder::class,
            CoatingSeeder::class,
            DivisionSeeder::class,
            SupplierSeeder::class,
            MachineSeeder::class,
        ]);

        DB::transaction(function (): void {
            $materialIds = $this->importMaterials();
            $this->importStockParams($materialIds);
        });

        $this->call(ProductBomSeeder::class);
    }

    /**
     * @return array<string, int> id bahan per key sumber
     */
    private function importMaterials(): array
    {
        $alloys = Alloy::pluck('id', 'code');
        $tempers = Temper::pluck('id', 'code');
        $ids = [];

        foreach ($this->readCsv('01_bahan_baku.csv') as $row) {
            $notes = [];
            $active = true;

            [$temperCode, $temperNote] = self::resolveTemper($row['temper']);

            if ($temperNote !== null) {
                $notes[] = $temperNote['note'];
                $active = $active && ! $temperNote['inactive'];
            }

            $tempers[$temperCode] ??= $this->createUnknownTemper($temperCode, $row['temper'])->id;

            $form = self::materialForm($row['form']);

            if ($form === MaterialForm::Oval) {
                $notes[] = 'Bentuk oval: berat dihitung dengan luas elips (π/4 × P × L × t × density). Nonaktif sampai cara hitung dikonfirmasi gudang.';
                $active = false;
            }

            $castType = match ($row['cast_type_seen']) {
                'CC' => CastType::CC,
                'DC' => CastType::DC,
                default => null,
            };

            if ($row['cast_type_seen'] === 'CC, DC') {
                $notes[] = 'Tercatat CC dan DC di order.';
            }

            $weight = $row['weight_manual_kg'] !== '' ? (float) $row['weight_manual_kg'] : null;
            $useManualWeight = $weight !== null;

            if ($weight !== null && str_contains($row['perlu_cek'], self::WEIGHT_FLAG)) {
                $notes[] = "Berat timbangan {$row['weight_manual_kg']} kg menyimpang dari rumus ({$row['selisih_pct']}%), tidak dipakai. Nonaktif sampai gudang memastikan.";
                $useManualWeight = false;
                $active = false;
            }

            if ($row['alloy'] === '6061') {
                $notes[] = 'Alloy 6061 di luar daftar awal, ditambahkan dari data stok.';
            }

            $data = [
                'form' => $form,
                'cast_type' => $castType,
                'alloy_id' => $alloys[$row['alloy']],
                'temper_id' => $tempers[$temperCode],
                'thickness_mm' => $row['thickness_mm'],
                'diameter_mm' => $this->nullable($row['diameter_mm']),
                'width_mm' => $this->nullable($row['width_mm']),
                'length_mm' => $this->nullable($row['length_mm']),
            ];

            $existing = Material::findBySize($data);

            if ($existing !== null) {
                $this->mergeSourceRow($existing, $row);
                $ids[$row['key']] = $existing->id;

                continue;
            }

            $material = Material::create([
                ...$data,
                'weight_override' => $useManualWeight,
                'weight_per_piece_kg' => $useManualWeight ? $weight : null,
                'legacy_codes' => $this->nullable($row['gudang_codes']),
                'is_active' => $active,
                'notes' => $notes === [] ? null : implode(' ', $notes),
            ]);

            $ids[$row['key']] = $material->id;
        }

        return $ids;
    }

    /**
     * Baris sumber yang ternyata spesifikasinya sama dengan bahan yang sudah ada (misalnya
     * "tanpa temper" yang dianggap H0) digabung: kode lama gudang dan catatan dibawa ke bahan itu.
     *
     * @param  array<string, string>  $row
     */
    private function mergeSourceRow(Material $material, array $row): void
    {
        $codes = array_filter(array_map('trim', explode(',', (string) $material->legacy_codes)));
        $incoming = array_filter(array_map('trim', explode(',', $row['gudang_codes'])));
        $merged = array_values(array_unique([...$codes, ...$incoming]));

        $note = "Digabung dengan baris sumber {$row['key']}.";
        $notes = (string) $material->notes;

        if ($merged !== array_values($codes)) {
            $material->legacy_codes = implode(', ', $merged);
        }

        if (! str_contains($notes, $note) && $row['temper'] === '') {
            $material->notes = trim($notes.' '.$note);
        }

        if ($material->isDirty()) {
            $material->save();
        }
    }

    public static function materialForm(string $written): MaterialForm
    {
        return match ($written) {
            'circle' => MaterialForm::Circle,
            'sheet' => MaterialForm::Rectangle,
            'coil' => MaterialForm::Coil,
            'oval' => MaterialForm::Oval,
        };
    }

    /**
     * @return array{0: string, 1: array{note: string, inactive: bool}|null}
     */
    public static function resolveTemper(string $written): array
    {
        if ($written === '') {
            return ['H0', ['note' => 'Temper tidak tercatat di sumber, diasumsikan H0 (perlu dicek).', 'inactive' => false]];
        }

        if (isset(self::UNKNOWN_TEMPERS[$written])) {
            $original = ltrim($written, '?');

            return [self::UNKNOWN_TEMPERS[$written], ['note' => "Temper tertulis \"{$original}\" di sumber, belum dikenal. Nonaktif sampai dicek gudang.", 'inactive' => true]];
        }

        return [$written, null];
    }

    private function createUnknownTemper(string $code, string $written): Temper
    {
        return Temper::firstOrCreate(['code' => $code], [
            'name' => 'Perlu dicek: tertulis "'.ltrim($written, '?').'"',
            'is_active' => false,
            'notes' => 'Penulisan di data gudang belum dikenal; dibuat nonaktif sampai dikonfirmasi.',
        ]);
    }

    /**
     * @param  array<string, int>  $materialIds
     */
    private function importStockParams(array $materialIds): void
    {
        $warehouses = Warehouse::pluck('id', 'code');
        $suppliers = Supplier::pluck('id', 'code');

        $priority = ['fast' => 0, 'normal' => 1, 'slow' => 2, 'dead' => 3];

        foreach ($this->readCsv('05_parameter_stok_usulan.csv') as $row) {
            $param = MaterialStockParam::firstOrCreate([
                'material_id' => $materialIds[$row['material_key']],
                'warehouse_id' => $warehouses[$row['gudang']],
            ], [
                'movement_class' => MovementClass::from($row['class']),
                'buffer_kg' => (float) $row['buffer_kg_usulan'],
                'order_multiple_kg' => $this->nullable($row['kelipatan_order_kg_usulan']),
                'preferred_supplier_id' => $row['supplier_utama'] === '' ? null : $suppliers[$row['supplier_utama']],
                'notes' => 'Usulan dari order YOTO dan SHENMA 12 bulan. Ganti dengan data pemakaian riil setelah masuk sistem.',
            ]);

            if ($param->wasRecentlyCreated) {
                continue;
            }

            // Dua baris sumber menjadi satu bahan: pakai kelas yang paling aktif dan buffer terbesar.
            if ($priority[$row['class']] < $priority[$param->movement_class->value]) {
                $param->movement_class = MovementClass::from($row['class']);
                $param->preferred_supplier_id = $row['supplier_utama'] === '' ? $param->preferred_supplier_id : $suppliers[$row['supplier_utama']];
            }

            $param->buffer_kg = max((float) $param->buffer_kg, (float) $row['buffer_kg_usulan']);
            $param->save();
        }
    }
}
