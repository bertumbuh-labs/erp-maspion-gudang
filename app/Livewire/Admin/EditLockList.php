<?php

namespace App\Livewire\Admin;

use App\Models\EditLock;
use App\Services\EditLocks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Kunci edit → daftar dokumen dan master yang sedang diedit, untuk Administrator dan Super User.
 * Di sini kunci yang macet (misalnya pemegangnya pulang dengan tab terbuka) dilepas paksa.
 * Pelepasan paksa dicatat di log audit.
 */
#[Layout('layouts.app')]
#[Title('Kunci edit')]
class EditLockList extends Component
{
    /** @var array<string, string> */
    public const TABLE_LABELS = [
        'trx_purchase_orders' => 'Purchase order',
        'trx_shipments' => 'Kiriman',
        'trx_receipts' => 'Penerimaan',
        'trx_issues' => 'Pemakaian',
        'trx_transfers' => 'Transfer',
        'trx_production_returns' => 'Retur produksi',
        'trx_conversions' => 'Konversi',
        'trx_adjustments' => 'Opname',
        'md_alloys' => 'Paduan',
        'md_coatings' => 'Coating',
        'md_divisions' => 'Divisi',
        'md_machines' => 'Mesin',
        'md_materials' => 'Bahan',
        'md_material_stock_params' => 'Parameter stok',
        'md_products' => 'Produk',
        'md_product_categories' => 'Kategori produk',
        'md_product_components' => 'Komponen produk',
        'md_suppliers' => 'Supplier',
        'md_tempers' => 'Temper',
        'md_warehouses' => 'Gudang',
    ];

    public function mount(): void
    {
        abort_unless(EditLocks::canManage(auth()->user()), 403);
    }

    /**
     * Dipanggil setelah pengguna menyetujui dialog konfirmasi di browser.
     */
    public function release(int $id, EditLocks $locks): void
    {
        abort_unless(EditLocks::canManage(auth()->user()), 403);

        $lock = EditLock::query()->find($id);

        if ($lock === null) {
            $this->dispatch('toast', message: 'Kunci ini sudah lepas.');

            return;
        }

        $locks->forceRelease($lock, auth()->user());
        $this->dispatch('toast', message: 'Kunci edit dilepas. Pemegang sebelumnya tidak bisa menyimpan lagi.');
    }

    public function render()
    {
        abort_unless(EditLocks::canManage(auth()->user()), 403);

        $locks = EditLock::query()->with('user:id,name')->orderByDesc('heartbeat_at')->get();

        return view('livewire.admin.edit-locks', [
            'rows' => $this->describe($locks),
            'ttl' => EditLocks::TTL_SECONDS,
        ]);
    }

    /**
     * @param  Collection<int, EditLock>  $locks
     * @return Collection<int, array{lock: EditLock, type: string, label: string}>
     */
    private function describe(Collection $locks): Collection
    {
        return $locks->map(fn (EditLock $lock): array => [
            'lock' => $lock,
            'type' => self::TABLE_LABELS[$lock->lockable_type] ?? $lock->lockable_type,
            'label' => $this->recordLabel($lock),
        ]);
    }

    private function recordLabel(EditLock $lock): string
    {
        if (! isset(self::TABLE_LABELS[$lock->lockable_type])) {
            return '#'.$lock->lockable_id;
        }

        $record = DB::table($lock->lockable_type)->where('id', $lock->lockable_id)->first();

        foreach (['doc_no', 'code', 'name'] as $column) {
            if (filled($record?->{$column} ?? null)) {
                return (string) $record->{$column};
            }
        }

        return '#'.$lock->lockable_id;
    }
}
