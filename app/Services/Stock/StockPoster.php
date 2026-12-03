<?php

namespace App\Services\Stock;

use App\Enums\DocumentStatus;
use App\Models\Adjustment;
use App\Models\AuditLog;
use App\Models\Conversion;
use App\Models\Material;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\MovesStock;
use App\Support\StockException;
use App\Support\StockMovement;
use App\Support\WarehouseAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu menulis ke buku stok (docs 04 bagian 2 dan 9): finalisasi, edit dokumen final
 * (jurnal pembalik + jurnal baru), dan batal. Buku stok hanya ditambah, tidak pernah diubah.
 *
 * Semua operasi berjalan dalam satu transaksi, mengambil advisory lock per gudang + bahan
 * (urut tetap supaya tidak saling menunggu), lalu mengecek stok minus di setiap tanggal.
 */
class StockPoster
{
    public function __construct(
        private readonly StockBalance $balance,
        private readonly DocumentNumbers $numbers,
        private readonly PeriodLock $periods,
    ) {}

    /**
     * Finalisasi dokumen draft: nomor final dibuat di sini.
     *
     * @param  string|null  $negativeReason  Alasan finalisasi yang membuat stok minus (hanya super user)
     */
    public function post(Model&MovesStock $document, User $user, ?string $negativeReason = null): void
    {
        DB::transaction(function () use ($document, $user, $negativeReason): void {
            $doc = $this->lockDocument($document);

            if (! $doc->isDraft()) {
                throw new StockException('Hanya dokumen draft yang bisa difinalkan.');
            }

            $this->authorizeWrite($user, $doc, posting: true);
            $doc->assertPostable();
            $this->periods->assertOpen($doc->warehouseIds(), $doc->doc_date);

            $doc->load('lines');
            $this->lockStock($doc->stockMovements());

            $docNo = $this->numbers->next($doc::documentType(), $doc->accessWarehouseId(), $doc->doc_date);
            $doc->doc_no = $docNo;

            $this->prepare($doc);

            $written = $this->writeMovements($doc, $user);
            $overridden = $this->assertNoNegative($written, $user, $negativeReason);

            $doc->forceFill([
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $user->id,
                'negative_override_reason' => $overridden ? $negativeReason : null,
            ])->save();

            AuditLog::record('post', $doc, ['status' => 'draft'], ['status' => 'posted', 'doc_no' => $docNo]);
        });

        $document->refresh();
    }

    /**
     * Edit dokumen final. `$apply` mengubah header dan baris di database; ledger lama dibalik
     * lalu ditulis ulang dari isi baru. Nomor dokumen tidak berubah.
     *
     * @param  Closure(Model&MovesStock): void  $apply
     */
    public function repost(Model&MovesStock $document, User $user, Closure $apply, ?string $negativeReason = null): void
    {
        DB::transaction(function () use ($document, $user, $apply, $negativeReason): void {
            $doc = $this->lockDocument($document);

            if (! $doc->isPosted()) {
                throw new StockException('Hanya dokumen final yang bisa diubah dengan jurnal pembalik.');
            }

            $this->authorizeWrite($user, $doc, posting: true);

            $oldWarehouses = $doc->warehouseIds();
            $oldDate = $doc->doc_date;
            $active = $this->activeEntries($doc->doc_no);

            $apply($doc);

            $doc->refresh()->load('lines');
            $this->authorizeWrite($user, $doc, posting: true);
            $doc->assertPostable();
            $this->periods->assertOpen($oldWarehouses, $oldDate);
            $this->periods->assertOpen($doc->warehouseIds(), $doc->doc_date);

            $this->lockStock($doc->stockMovements(), $active);

            $written = $this->reverseEntries($active, $user);
            $this->prepare($doc);
            $written = $written->concat($this->writeMovements($doc, $user));

            $overridden = $this->assertNoNegative($written, $user, $negativeReason);

            $doc->forceFill(['negative_override_reason' => $overridden ? $negativeReason : null])->save();

            AuditLog::record('repost', $doc, null, ['doc_no' => $doc->doc_no, 'reversed_entries' => $active->count()]);
        });

        $document->refresh();
    }

    /**
     * Batal dokumen final: ledger dibalik, status menjadi void.
     *
     * @param  bool  $allowNegative  Izinkan stok menjadi minus (super user, alasan batal ikut dicatat)
     */
    public function void(Model&MovesStock $document, User $user, string $reason, bool $allowNegative = false): void
    {
        if (! $user->can('trx.void')) {
            throw new StockException('Hanya super user dan administrator yang bisa membatalkan dokumen.');
        }

        if (blank($reason)) {
            throw new StockException('Alasan pembatalan wajib diisi.');
        }

        DB::transaction(function () use ($document, $user, $reason, $allowNegative): void {
            $doc = $this->lockDocument($document);

            if (! $doc->isPosted()) {
                throw new StockException('Hanya dokumen final yang bisa dibatalkan.');
            }

            $this->periods->assertOpen($doc->warehouseIds(), $doc->doc_date);

            $active = $this->activeEntries($doc->doc_no);
            $this->lockStock(collect(), $active);

            $written = $this->reverseEntries($active, $user);
            $overridden = $this->assertNoNegative($written, $user, $allowNegative ? $reason : null);

            $doc->forceFill([
                'status' => DocumentStatus::Void,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
                'negative_override_reason' => $overridden ? $reason : $doc->negative_override_reason,
            ])->save();

            AuditLog::record('void', $doc, ['status' => 'posted'], ['status' => 'void', 'reason' => $reason]);
        });

        $document->refresh();
    }

    private function lockDocument(Model&MovesStock $document): Model&MovesStock
    {
        return $document::query()->lockForUpdate()->findOrFail($document->getKey());
    }

    private function authorizeWrite(User $user, Model&MovesStock $doc, bool $posting): void
    {
        if ($posting && ! $user->can('trx.post')) {
            throw new StockException('Anda tidak punya hak untuk memfinalkan dokumen.');
        }

        if ($doc instanceof Adjustment && ! $user->can('adjustment.post')) {
            throw new StockException('Hanya super user dan administrator yang bisa memfinalkan opname dan koreksi.');
        }

        WarehouseAccess::assertCanWrite($user, $doc->accessWarehouseId());
    }

    private function prepare(Model&MovesStock $doc): void
    {
        if ($doc instanceof Adjustment) {
            $doc->prepareForPosting($this->balance);
        }

        if ($doc instanceof Conversion) {
            $doc->recalculateScrap();
        }
    }

    /**
     * Ambil advisory lock untuk semua gudang + bahan yang tersentuh, urut tetap.
     *
     * @param  Collection<int, StockMovement>  $movements
     * @param  Collection<int, StockLedgerEntry>|null  $entries
     */
    private function lockStock(Collection $movements, ?Collection $entries = null): void
    {
        $keys = $movements->map(fn (StockMovement $movement) => [$movement->warehouseId, $movement->materialId]);

        if ($entries !== null) {
            $keys = $keys->concat($entries->map(fn (StockLedgerEntry $entry) => [$entry->warehouse_id, $entry->material_id]));
        }

        $keys->unique(fn (array $key) => $key[0].':'.$key[1])
            ->sortBy(fn (array $key) => sprintf('%010d:%010d', $key[0], $key[1]))
            ->each(fn (array $key) => DB::select('SELECT pg_advisory_xact_lock(?::int, ?::int)', [$key[0], $key[1]]));
    }

    /**
     * Gerakan dokumen yang masih berlaku: bukan jurnal pembalik dan belum dibalik.
     *
     * @return Collection<int, StockLedgerEntry>
     */
    private function activeEntries(string $docNo): Collection
    {
        $reversed = StockLedgerEntry::query()
            ->where('ref_doc_no', $docNo)
            ->whereNotNull('reverses_ledger_id')
            ->select('reverses_ledger_id');

        return StockLedgerEntry::query()
            ->where('ref_doc_no', $docNo)
            ->where('is_reversal', false)
            ->whereNotIn('id', $reversed)
            ->get();
    }

    /**
     * @param  Collection<int, StockLedgerEntry>  $entries
     * @return Collection<int, StockLedgerEntry>
     */
    private function reverseEntries(Collection $entries, User $user): Collection
    {
        return $entries->map(fn (StockLedgerEntry $entry) => StockLedgerEntry::create([
            'txn_date' => $entry->txn_date,
            'warehouse_id' => $entry->warehouse_id,
            'material_id' => $entry->material_id,
            'stock_status' => $entry->stock_status,
            'qty_kg' => -1 * (float) $entry->qty_kg,
            'movement_type' => $entry->movement_type,
            'is_reversal' => true,
            'division_id' => $entry->division_id,
            'ref_table' => $entry->ref_table,
            'ref_line_id' => $entry->ref_line_id,
            'ref_doc_no' => $entry->ref_doc_no,
            'reverses_ledger_id' => $entry->id,
            'created_by' => $user->id,
        ]));
    }

    /**
     * @return Collection<int, StockLedgerEntry>
     */
    private function writeMovements(Model&MovesStock $doc, User $user): Collection
    {
        return $doc->stockMovements()
            ->reject(fn (StockMovement $movement) => abs($movement->qtyKg) < 0.0005)
            ->map(fn (StockMovement $movement) => StockLedgerEntry::create([
                'txn_date' => $doc->doc_date,
                'warehouse_id' => $movement->warehouseId,
                'material_id' => $movement->materialId,
                'stock_status' => $movement->status,
                'qty_kg' => $movement->qtyKg,
                'movement_type' => $movement->type,
                'is_reversal' => false,
                'division_id' => $movement->divisionId,
                'ref_table' => $movement->refTable,
                'ref_line_id' => $movement->refLineId,
                'ref_doc_no' => $doc->doc_no,
                'created_by' => $user->id,
            ]))
            ->values();
    }

    /**
     * Tolak operasi yang membuat saldo minus di tanggal mana pun sejak gerakan terawal.
     * Hanya kombinasi gudang + bahan + status yang saldonya diturunkan oleh operasi ini yang dicek,
     * sehingga penerimaan yang memperbaiki stok minus tidak ikut ditolak.
     *
     * @param  Collection<int, StockLedgerEntry>  $written
     * @return bool true bila stok minus dibiarkan karena alasan super user
     */
    private function assertNoNegative(Collection $written, User $user, ?string $negativeReason): bool
    {
        $violations = [];

        $written->groupBy(fn (StockLedgerEntry $entry) => $entry->warehouse_id.':'.$entry->material_id.':'.$entry->stock_status->value)
            ->each(function (Collection $entries) use (&$violations): void {
                $running = 0.0;
                $from = null;

                foreach ($entries->groupBy(fn (StockLedgerEntry $entry) => $entry->txn_date->toDateString())->sortKeys() as $date => $rows) {
                    $running += (float) $rows->sum(fn (StockLedgerEntry $entry) => (float) $entry->qty_kg);

                    if ($running < -0.0005 && $from === null) {
                        $from = $date;
                    }
                }

                if ($from === null) {
                    return;
                }

                $first = $entries->first();
                $hit = $this->balance->firstNegative($first->warehouse_id, $first->material_id, $first->stock_status, $from);

                if ($hit !== null) {
                    $violations[] = [
                        'warehouse' => Warehouse::withTrashed()->whereKey($first->warehouse_id)->value('code'),
                        'material' => Material::withTrashed()->whereKey($first->material_id)->value('display_name'),
                        'status' => $first->stock_status->label(),
                        'date' => $hit['date'],
                        'balance' => $hit['balance'],
                    ];
                }
            });

        if ($violations === []) {
            return false;
        }

        if ($negativeReason !== null && $user->can('trx.void')) {
            return true;
        }

        $details = collect($violations)->map(fn (array $row) => sprintf(
            '%s di gudang %s (%s) menjadi %s kg pada %s',
            $row['material'], $row['warehouse'], $row['status'],
            number_format($row['balance'], 0, ',', '.'), $row['date'],
        ))->implode('; ');

        throw new StockException('Stok tidak mencukupi: '.$details.'.');
    }
}
