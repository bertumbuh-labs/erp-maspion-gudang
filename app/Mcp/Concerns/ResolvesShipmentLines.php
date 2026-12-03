<?php

namespace App\Mcp\Concerns;

use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\MaterialParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah baris dari dokumen sumber menjadi baris PO yang pasti. Kecocokan nol atau ganda ditolak
 * dengan daftar pilihan, tidak ditebak.
 */
trait ResolvesShipmentLines
{
    use ResolvesDraftInput;

    private function supplier(string $text): Supplier
    {
        $code = $this->resolveCode('vw_suppliers', 'supplier', 'Supplier', $text);

        return Supplier::where('code', $code)->firstOrFail();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}>
     *
     * @throws ValidationException
     */
    private function resolveLines(Supplier $supplier, array $lines): array
    {
        return array_map(fn (array $line, int $index): array => $this->resolveLine($supplier, $line, $index), $lines, array_keys($lines));
    }

    /**
     * Satu baris: nomor kontrak (wajib) dengan pembeda opsional `line_no` (nomor baris PO), `division`, `material`.
     *
     * @param  array<string, mixed>  $line
     * @return array{po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}
     *
     * @throws ValidationException
     */
    private function resolveLine(Supplier $supplier, array $line, int $index): array
    {
        $number = $index + 1;
        $candidates = $this->candidates($supplier, (string) $line['contract_no'], $number);

        if (filled($line['line_no'] ?? null)) {
            $candidates = $candidates->where('line_no', (int) $line['line_no']);
        }

        if (filled($line['division'] ?? null)) {
            $division = $this->resolveCode('vw_divisions', "lines.{$index}", 'Divisi', (string) $line['division']);
            $candidates = $candidates->where('division_code', $division);
        }

        if (filled($line['material'] ?? null)) {
            $materialIds = MaterialParser::match((string) $line['material'])->pluck('id')->all();

            if ($materialIds === []) {
                $this->reject($number, "Bahan \"{$line['material']}\" tidak ditemukan. Tulis tebal x diameter, misalnya 0,50 x 460.");
            }

            $candidates = $candidates->whereIn('material_id', $materialIds);
        }

        if ($candidates->count() !== 1) {
            $this->reject($number, $candidates->isEmpty()
                ? "Tidak ada baris PO {$line['contract_no']} milik {$supplier->code} yang cocok dengan bahan, divisi, atau nomor baris tersebut."
                : "Baris PO {$line['contract_no']} ada beberapa. Sebutkan bahan, divisi, atau line_no. Pilihan: ".$this->choices($candidates).'.');
        }

        $order = $candidates->first();

        return [
            'po_line_id' => (int) $order->po_line_id,
            'warehouse_id' => $this->warehouseId($line['warehouse'] ?? null, (int) $order->warehouse_id, $number),
            'packing_list_kg' => (float) $line['packing_list_kg'],
            'pieces' => filled($line['pieces'] ?? null) ? (int) $line['pieces'] : null,
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function candidates(Supplier $supplier, string $contractNo, int $number): Collection
    {
        $rows = DB::table('vw_open_orders')->where('supplier_id', $supplier->id);
        $needle = mb_strtoupper(trim($contractNo));

        $exact = (clone $rows)->whereRaw('UPPER(contract_no) = ?', [$needle])->orderBy('line_no')->get();

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        $partial = $rows->where('contract_no', 'ilike', '%'.addcslashes($needle, '%_\\').'%')->orderBy('contract_no')->orderBy('line_no')->get();

        if ($partial->pluck('contract_no')->unique()->count() > 1) {
            $this->reject($number, "Kontrak \"{$contractNo}\" cocok dengan beberapa: ".$partial->pluck('contract_no')->unique()->implode(', ').'. Tulis nomor kontrak lengkap.');
        }

        if ($partial->isEmpty()) {
            $this->reject($number, "Kontrak \"{$contractNo}\" tidak ditemukan untuk {$supplier->code}, atau PO-nya belum final.");
        }

        return $partial;
    }

    /**
     * @param  Collection<int, object>  $candidates
     */
    private function choices(Collection $candidates): string
    {
        return $candidates->take(10)->map(fn (object $row): string => "#{$row->line_no} {$row->division_code} {$row->material_name}")->implode('; ');
    }

    private function warehouseId(mixed $code, int $default, int $number): int
    {
        if (blank($code)) {
            return $default;
        }

        $warehouse = Warehouse::where('code', mb_strtoupper(trim((string) $code)))->where('is_active', true)->first();

        if ($warehouse === null) {
            $this->reject($number, "Gudang '{$code}' tidak ada. Pilihan: ".implode(', ', $this->warehouseCodes()).'.');
        }

        return $warehouse->id;
    }
}
