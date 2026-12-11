<?php

namespace App\Services\Orders;

use App\Enums\DocumentStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\StockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Membuat dan mengubah draft order (PO) dari data yang sudah dibaca dari kontrak atau PO supplier (tool MCP
 * create_purchase_order_draft dan update_purchase_order_draft). Selalu draft: tidak memfinalkan, dan PO memang
 * tidak mengubah stok. Aturan sama dengan form Order: nomor kontrak unik per supplier, nomor baris unik,
 * jumlah lebih dari 0.
 */
class PurchaseOrderDrafts
{
    use GuardsMcpDrafts;

    private const HEADER = ['contract_no', 'order_seq', 'doc_date', 'etd_date', 'currency', 'payment_terms', 'lc_no', 'notes'];

    /**
     * @param  array{supplier_id: int, contract_no: string, order_seq: ?string, doc_date: string, etd_date: ?string, currency: string, payment_terms: ?string, lc_no: ?string, notes: ?string, lines: list<array{division_id: int, material_id: int, ordered_kg: float, unit_price_per_ton: ?float}>}  $data
     * @return array{order: PurchaseOrder, warnings: list<string>}
     *
     * @throws StockException
     */
    public function create(array $data): array
    {
        $this->assertContractFree($data['supplier_id'], $data['contract_no'], null);

        $lines = collect($data['lines'])->values()->map(fn (array $line, int $index): array => [...$line, 'line_no' => $index + 1])->all();
        $warnings = $this->warnings($data, $lines);

        $order = DB::transaction(function () use ($data, $lines): PurchaseOrder {
            $order = PurchaseOrder::create([
                ...array_intersect_key($data, array_flip(['supplier_id', ...self::HEADER])),
                'mcp_draft' => true,
            ]);

            foreach ($lines as $line) {
                $order->lines()->create($this->lineAttributes($line));
            }

            return $order;
        });

        return ['order' => $order, 'warnings' => $warnings];
    }

    /**
     * Draft yang boleh diubah lewat Claude, dicari dari nomor drafnya.
     *
     * @throws StockException
     */
    public function findEditable(string $docNo): PurchaseOrder
    {
        $order = PurchaseOrder::where('doc_no', $docNo)->first();

        if ($order === null) {
            throw new StockException("Dokumen {$docNo} tidak ditemukan. Pakai nomor draft order, misalnya DRAFT-AB12CD34.");
        }

        $this->assertEditableByClaude($order);

        return $order;
    }

    /**
     * Menerapkan keadaan akhir draft. `$header` berisi kolom header yang berubah saja; `$lines` adalah seluruh
     * baris akhir, baris lama dengan `id` dan `line_no`, baris baru tanpa `id`, baris yang tidak disebut dihapus.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array{id?: int, line_no?: int, division_id: int, material_id: int, ordered_kg: float, unit_price_per_ton: ?float}>  $lines
     * @return array{order: PurchaseOrder, warnings: list<string>, changes: list<string>}
     *
     * @throws StockException
     */
    public function update(PurchaseOrder $order, array $header, array $lines): array
    {
        $changes = [];
        $warnings = [];

        DB::transaction(function () use ($order, $header, $lines, &$changes, &$warnings): void {
            $locked = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditableByClaude($locked);

            if (isset($header['contract_no'])) {
                $this->assertContractFree($locked->supplier_id, $header['contract_no'], $locked->id);
            }

            $existing = $locked->lines()->get()->keyBy('id');
            $nextNumber = (int) $existing->max('line_no') + 1;
            $numbered = [];

            foreach ($lines as $line) {
                $line['line_no'] ??= $nextNumber++;
                $numbered[] = $line;
            }

            $final = [...$locked->only(self::HEADER), ...$header, 'supplier_id' => $locked->supplier_id];

            foreach (['doc_date', 'etd_date'] as $column) {
                $final[$column] = $this->date($final[$column]);
            }

            $warnings = $this->warnings($final, $numbered);

            foreach ($header as $column => $value) {
                $before = in_array($column, ['doc_date', 'etd_date'], true) ? $this->date($locked->{$column}) : $locked->{$column};

                if ((string) $before !== (string) $value) {
                    $changes[] = "{$column}: ".($before ?? '(kosong)').' → '.($value ?? '(kosong)');
                }
            }

            $locked->fill($header)->save();
            $kept = [];

            foreach ($numbered as $line) {
                $attributes = $this->lineAttributes($line);
                $current = isset($line['id']) ? $existing->get($line['id']) : null;

                if ($current === null) {
                    $kept[] = $locked->lines()->create($attributes)->id;
                    $changes[] = "baris {$line['line_no']} baru: ".$this->number($line['ordered_kg']).' kg';

                    continue;
                }

                $current->fill($attributes);

                if ($current->isLocked() && $current->isDirty()) {
                    throw new StockException("Baris {$current->line_no} dikunci oleh super user atau administrator. Buka kuncinya di ERP sebelum mengubahnya.");
                }

                foreach ($current->getDirty() as $column => $value) {
                    $changes[] = "baris {$current->line_no} {$column}: ".($current->getOriginal($column) ?? '(kosong)').' → '.($value ?? '(kosong)');
                }

                $current->save();
                $kept[] = $current->id;
            }

            foreach ($existing->except($kept) as $removed) {
                if ($removed->isLocked()) {
                    throw new StockException("Baris {$removed->line_no} dikunci oleh super user atau administrator, jadi tidak bisa dihapus. Buka kuncinya di ERP lebih dulu.");
                }

                $changes[] = "baris {$removed->line_no} dihapus";
                $removed->delete();
            }

            $order->refresh();
        });

        return ['order' => $order, 'warnings' => $warnings, 'changes' => $changes];
    }

    /**
     * Menghapus draft beserta barisnya. Setiap baris dan header tercatat di audit sebagai penghapusan.
     *
     * @return array{doc_no: string, reference: string, line_count: int}
     *
     * @throws StockException
     */
    public function delete(PurchaseOrder $order): array
    {
        try {
            return DB::transaction(function () use ($order): array {
                $locked = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $this->assertEditableByClaude($locked);

                $lines = $locked->lines()->get();

                if ($lines->contains(fn ($line) => $line->isLocked())) {
                    throw new StockException("Draft {$locked->doc_no} punya baris yang dikunci, jadi tidak bisa dihapus. Buka kunci barisnya di ERP lebih dulu.");
                }

                foreach ($lines as $line) {
                    $line->delete();
                }

                $locked->delete();

                return ['doc_no' => $locked->doc_no, 'reference' => $locked->contract_no, 'line_count' => $lines->count()];
            });
        } catch (QueryException) {
            throw new StockException("Draft {$order->doc_no} masih dipakai dokumen lain, jadi tidak bisa dihapus. Hapus lewat ERP setelah dokumen yang memakainya dibereskan.");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    private function warnings(array $data, array $lines): array
    {
        $supplier = Supplier::findOrFail($data['supplier_id']);
        $warnings = [];

        if ($supplier->currency !== $data['currency']) {
            $warnings[] = "Mata uang PO {$data['currency']} berbeda dari mata uang default supplier {$supplier->code} ({$supplier->currency}). Periksa kontraknya.";
        }

        if ($data['etd_date'] !== null && $data['etd_date'] < $data['doc_date']) {
            $warnings[] = 'ETD lebih awal dari tanggal order. Periksa kedua tanggal.';
        }

        $seen = [];

        foreach ($lines as $line) {
            $number = $line['line_no'];
            $key = $line['division_id'].'-'.$line['material_id'];

            if (isset($seen[$key])) {
                $warnings[] = "Baris {$number}: bahan dan divisi yang sama dengan baris {$seen[$key]}. Pastikan memang dua baris terpisah.";
            }

            $seen[$key] ??= $number;

            if ($line['ordered_kg'] < 100) {
                $warnings[] = "Baris {$number}: jumlah ".$this->number($line['ordered_kg']).' kg tampak kecil. Pastikan satuannya kg, bukan ton.';
            }

            if ($line['unit_price_per_ton'] === null) {
                $warnings[] = "Baris {$number}: harga per ton belum diisi.";
            } elseif ($line['unit_price_per_ton'] > 0 && $line['unit_price_per_ton'] < 100 && $data['currency'] !== 'IDR') {
                $warnings[] = "Baris {$number}: harga ".$this->number($line['unit_price_per_ton'])." {$data['currency']} per ton tampak kecil. Pastikan harga per ton, bukan per kg.";
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function lineAttributes(array $line): array
    {
        return [
            'line_no' => $line['line_no'],
            'division_id' => $line['division_id'],
            'material_id' => $line['material_id'],
            'ordered_kg' => $line['ordered_kg'],
            'unit_price_per_ton' => $line['unit_price_per_ton'],
        ];
    }

    private function date(mixed $value): ?string
    {
        return $value === null ? null : (is_string($value) ? $value : $value->toDateString());
    }

    /**
     * @throws StockException
     */
    private function assertContractFree(int $supplierId, string $contractNo, ?int $ignoreId): void
    {
        $existing = PurchaseOrder::where('supplier_id', $supplierId)
            ->where('contract_no', $contractNo)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->first(['doc_no', 'status']);

        if ($existing !== null) {
            $hint = $existing->status === DocumentStatus::Draft
                ? "Untuk menambah baris ke draft itu pakai update_purchase_order_draft dengan doc_no {$existing->doc_no}"
                : 'Buka di ERP untuk melihatnya';

            throw new StockException("Kontrak {$contractNo} sudah ada untuk supplier ini ({$existing->doc_no}, {$existing->status->value}). {$hint}, atau pakai nomor kontrak lain bila memang order berbeda. order_seq tidak membedakan kontrak.");
        }
    }

    private function number(float $value): string
    {
        return number_format($value, 3, ',', '.');
    }
}
