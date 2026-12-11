<?php

namespace App\Services\Orders;

use App\Models\Shipment;
use App\Support\StockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Membuat dan mengubah draft kiriman dari data yang sudah dibaca dari dokumen sumber (tool MCP
 * create_shipment_draft dan update_shipment_draft). Selalu draft: tidak memfinalkan dan tidak mengubah stok.
 * Aturan baris sama dengan form Kiriman: baris PO milik supplier yang sama, PO sudah final, bahan mengikuti baris PO.
 */
class ShipmentDrafts
{
    use GuardsMcpDrafts;

    private const HEADER = ['shipment_ref', 'container_no', 'vessel_name', 'bl_no', 'customs_aju_no', 'doc_date', 'etd_date', 'eta_date', 'arrival_date', 'notes'];

    /**
     * @param  array{supplier_id: int, shipment_ref: string, container_no: ?string, vessel_name: ?string, bl_no: ?string, customs_aju_no: ?string, doc_date: string, etd_date: ?string, eta_date: ?string, arrival_date: ?string, notes: ?string, lines: list<array{po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}>}  $data
     * @return array{shipment: Shipment, lines: list<array<string, mixed>>, warnings: list<string>}
     *
     * @throws StockException
     */
    public function create(array $data): array
    {
        $this->assertReferenceFree($data['supplier_id'], $data['shipment_ref'], null);

        $orderLines = $this->orderLines($data['supplier_id'], $data['lines']);
        $warnings = $this->warnings($data, $orderLines, null);

        $shipment = DB::transaction(function () use ($data, $orderLines): Shipment {
            $shipment = Shipment::create([
                ...array_intersect_key($data, array_flip(['supplier_id', ...self::HEADER])),
                'mcp_draft' => true,
            ]);

            foreach ($data['lines'] as $line) {
                $shipment->lines()->create($this->lineAttributes($line, $orderLines));
            }

            return $shipment;
        });

        return ['shipment' => $shipment, 'lines' => $this->lineSummaries($shipment, $orderLines), 'warnings' => $warnings];
    }

    /**
     * Draft yang boleh diubah lewat Claude, dicari dari nomor drafnya.
     *
     * @throws StockException
     */
    public function findEditable(string $docNo): Shipment
    {
        $shipment = Shipment::where('doc_no', $docNo)->first();

        if ($shipment === null) {
            throw new StockException("Dokumen {$docNo} tidak ditemukan. Pakai nomor draft kiriman, misalnya DRAFT-AB12CD34.");
        }

        $this->assertEditableByClaude($shipment);

        return $shipment;
    }

    /**
     * Menerapkan keadaan akhir draft. `$header` berisi kolom header yang berubah saja; `$lines` adalah seluruh
     * baris akhir, baris lama dengan `id`, baris baru tanpa `id`, baris yang tidak disebut dihapus.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array{id?: int, po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}>  $lines
     * @return array{shipment: Shipment, lines: list<array<string, mixed>>, warnings: list<string>, changes: list<string>}
     *
     * @throws StockException
     */
    public function update(Shipment $shipment, array $header, array $lines): array
    {
        $changes = [];
        $orderLines = collect();
        $warnings = [];

        DB::transaction(function () use ($shipment, $header, $lines, &$changes, &$orderLines, &$warnings): void {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $this->assertEditableByClaude($locked);

            if (isset($header['shipment_ref'])) {
                $this->assertReferenceFree($locked->supplier_id, $header['shipment_ref'], $locked->id);
            }

            $orderLines = $this->orderLines($locked->supplier_id, $lines);
            $final = [...$locked->only(self::HEADER), ...$header, 'supplier_id' => $locked->supplier_id, 'lines' => $lines];
            $final['doc_date'] = $this->date($final['doc_date']);

            foreach (['etd_date', 'eta_date', 'arrival_date'] as $column) {
                $final[$column] = $this->date($final[$column]);
            }

            $warnings = $this->warnings($final, $orderLines, $locked->id);

            foreach ($header as $column => $value) {
                $before = in_array($column, ['doc_date', 'etd_date', 'eta_date', 'arrival_date'], true) ? $this->date($locked->{$column}) : $locked->{$column};

                if ((string) $before !== (string) $value) {
                    $changes[] = "{$column}: ".($before ?? '(kosong)').' → '.($value ?? '(kosong)');
                }
            }

            $locked->fill($header)->save();
            $existing = $locked->lines()->orderBy('id')->get()->keyBy('id');
            $kept = [];

            foreach ($lines as $line) {
                $attributes = $this->lineAttributes($line, $orderLines);
                $current = isset($line['id']) ? $existing->get($line['id']) : null;

                if ($current === null) {
                    $kept[] = $locked->lines()->create($attributes)->id;
                    $changes[] = 'baris baru: '.$orderLines->get($line['po_line_id'])->contract_no.' '.$this->number($line['packing_list_kg']).' kg';

                    continue;
                }

                $current->fill($attributes);

                foreach ($current->getDirty() as $column => $value) {
                    $changes[] = "baris {$this->position($existing, $current->id)} {$column}: ".($current->getOriginal($column) ?? '(kosong)').' → '.($value ?? '(kosong)');
                }

                $current->save();
                $kept[] = $current->id;
            }

            foreach ($existing->except($kept) as $removed) {
                $changes[] = "baris {$this->position($existing, $removed->id)} dihapus";
                $removed->delete();
            }

            $shipment->refresh();
        });

        return ['shipment' => $shipment, 'lines' => $this->lineSummaries($shipment, $orderLines), 'warnings' => $warnings, 'changes' => $changes];
    }

    /**
     * Menghapus draft beserta barisnya. Setiap baris dan header tercatat di audit sebagai penghapusan.
     *
     * @return array{doc_no: string, reference: string, line_count: int}
     *
     * @throws StockException
     */
    public function delete(Shipment $shipment): array
    {
        try {
            return DB::transaction(function () use ($shipment): array {
                $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
                $this->assertEditableByClaude($locked);

                $lines = $locked->lines()->get();

                foreach ($lines as $line) {
                    $line->delete();
                }

                $locked->delete();

                return ['doc_no' => $locked->doc_no, 'reference' => $locked->shipment_ref, 'line_count' => $lines->count()];
            });
        } catch (QueryException) {
            throw new StockException("Draft {$shipment->doc_no} masih dipakai dokumen lain, jadi tidak bisa dihapus. Hapus lewat ERP setelah dokumen yang memakainya dibereskan.");
        }
    }

    /**
     * @param  list<array{po_line_id: int}>  $lines
     * @return Collection<int, object>
     */
    private function orderLines(int $supplierId, array $lines): Collection
    {
        $orderLines = DB::table('vw_open_orders')
            ->where('supplier_id', $supplierId)
            ->whereIn('po_line_id', array_column($lines, 'po_line_id'))
            ->get()
            ->keyBy('po_line_id');

        foreach ($lines as $index => $line) {
            if (! $orderLines->has($line['po_line_id'])) {
                throw new StockException('Baris '.($index + 1).': baris PO harus milik supplier yang dipilih dan PO-nya sudah final.');
            }
        }

        return $orderLines;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, object>  $orderLines
     * @return list<string>
     */
    private function warnings(array $data, Collection $orderLines, ?int $ignoreShipmentId): array
    {
        $warnings = [];

        if ($data['etd_date'] !== null && $data['eta_date'] !== null && $data['eta_date'] < $data['etd_date']) {
            $warnings[] = 'ETA lebih awal dari ETD. Periksa kedua tanggal.';
        }

        if (filled($data['container_no'])) {
            $sameContainer = Shipment::where('supplier_id', $data['supplier_id'])
                ->where('container_no', $data['container_no'])
                ->where('status', '!=', 'void')
                ->when($ignoreShipmentId, fn ($query) => $query->where('id', '!=', $ignoreShipmentId))
                ->first(['doc_no', 'shipment_ref']);

            if ($sameContainer !== null) {
                $warnings[] = "No. kontainer {$data['container_no']} juga ada di kiriman {$sameContainer->shipment_ref} ({$sameContainer->doc_no}).";
            }
        }

        foreach ($data['lines'] as $index => $line) {
            $order = $orderLines->get($line['po_line_id']);
            $number = $index + 1;

            if ((float) $order->open_kg <= 0) {
                $warnings[] = "Baris {$number}: {$order->contract_no} #{$order->line_no} sudah terpenuhi (sisa 0 kg).";
            } elseif ($line['packing_list_kg'] > (float) $order->open_kg + 0.0005) {
                $warnings[] = "Baris {$number}: packing list ".$this->number($line['packing_list_kg'])." kg melebihi sisa PO {$order->contract_no} #{$order->line_no} (".$this->number((float) $order->open_kg).' kg).';
            }
        }

        return $warnings;
    }

    /**
     * @param  array{po_line_id: int, warehouse_id: int, packing_list_kg: float, pieces: ?int}  $line
     * @param  Collection<int, object>  $orderLines
     * @return array<string, mixed>
     */
    private function lineAttributes(array $line, Collection $orderLines): array
    {
        return [
            'po_line_id' => $line['po_line_id'],
            'material_id' => $orderLines->get($line['po_line_id'])->material_id,
            'warehouse_id' => $line['warehouse_id'],
            'packing_list_kg' => $line['packing_list_kg'],
            'pieces' => $line['pieces'],
        ];
    }

    /**
     * @param  Collection<int, object>  $orderLines
     * @return list<array<string, mixed>>
     */
    private function lineSummaries(Shipment $shipment, Collection $orderLines): array
    {
        return $shipment->lines()->orderBy('id')->get()->values()->map(function ($line, int $index) use ($orderLines): array {
            $order = $orderLines->get($line->po_line_id);

            return [
                'line_no' => $index + 1,
                'contract' => $order->contract_no,
                'po_line' => $order->line_no,
                'division' => $order->division_code,
                'material' => $order->material_name,
                'warehouse_id' => $line->warehouse_id,
                'packing_list_kg' => round((float) $line->packing_list_kg, 3),
                'pieces' => $line->pieces,
                'po_open_kg' => round((float) $order->open_kg, 3),
            ];
        })->all();
    }

    /**
     * @param  Collection<int, mixed>  $existing
     */
    private function position(Collection $existing, int $id): int
    {
        return $existing->keys()->search($id) + 1;
    }

    private function date(mixed $value): ?string
    {
        return $value === null ? null : (is_string($value) ? $value : $value->toDateString());
    }

    /**
     * @throws StockException
     */
    private function assertReferenceFree(int $supplierId, string $reference, ?int $ignoreId): void
    {
        $existing = Shipment::where('supplier_id', $supplierId)
            ->where('shipment_ref', $reference)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->first(['doc_no', 'status']);

        if ($existing !== null) {
            throw new StockException("Kiriman dengan referensi {$reference} sudah ada untuk supplier ini ({$existing->doc_no}, {$existing->status->value}). Buka di ERP, atau pakai referensi lain bila memang kiriman berbeda.");
        }
    }

    private function number(float $value): string
    {
        return number_format($value, 3, ',', '.');
    }
}
