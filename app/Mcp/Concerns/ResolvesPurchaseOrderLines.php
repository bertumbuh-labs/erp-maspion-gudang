<?php

namespace App\Mcp\Concerns;

use App\Models\Division;
use App\Models\Supplier;
use App\Support\MaterialParser;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah divisi dan bahan dari tulisan bebas menjadi baris PO yang pasti. Kecocokan nol atau ganda
 * ditolak dengan daftar pilihan, tidak ditebak.
 */
trait ResolvesPurchaseOrderLines
{
    use ResolvesDraftInput;

    private function supplier(string $text): Supplier
    {
        $code = $this->resolveCode('vw_suppliers', 'supplier', 'Supplier', $text);

        return Supplier::where('code', $code)->firstOrFail();
    }

    /**
     * @return array{id: int, code: string}
     *
     * @throws ValidationException
     */
    private function resolveDivision(string $text, int $index): array
    {
        $code = $this->resolveCode('vw_divisions', "lines.{$index}", 'Divisi', $text);

        return ['id' => Division::where('code', $code)->firstOrFail()->id, 'code' => $code];
    }

    /**
     * @return array{id: int, name: string}
     *
     * @throws ValidationException
     */
    private function resolveMaterialLine(string $text, int $number): array
    {
        $matches = MaterialParser::match($text);

        if ($matches->isEmpty()) {
            $this->reject($number, "Bahan \"{$text}\" tidak ditemukan. Tulis tebal x diameter dan temper, misalnya 0,50 x 460 soft.");
        }

        if ($matches->count() > 1) {
            $this->reject($number, "Bahan \"{$text}\" cocok dengan beberapa. Sebutkan alloy atau temper-nya. Pilihan: ".$matches->take(10)->pluck('display_name')->implode('; ').'.');
        }

        return ['id' => (int) $matches->first()->id, 'name' => $matches->first()->display_name];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{division_id: int, division: string, material_id: int, material: string, ordered_kg: float, unit_price_per_ton: ?float}>
     *
     * @throws ValidationException
     */
    private function resolveLines(array $lines): array
    {
        $resolved = [];

        foreach ($lines as $index => $line) {
            $division = $this->resolveDivision((string) $line['division'], $index);
            $material = $this->resolveMaterialLine((string) $line['material'], $index + 1);

            $resolved[] = [
                'division_id' => $division['id'],
                'division' => $division['code'],
                'material_id' => $material['id'],
                'material' => $material['name'],
                'ordered_kg' => (float) $line['ordered_kg'],
                'unit_price_per_ton' => filled($line['unit_price_per_ton'] ?? null) ? (float) $line['unit_price_per_ton'] : null,
            ];
        }

        return $resolved;
    }
}
