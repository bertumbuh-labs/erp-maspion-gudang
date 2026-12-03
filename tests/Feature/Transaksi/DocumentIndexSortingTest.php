<?php

use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderIndex;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * Daftar dokumen: bawaannya terbaru diinput di atas, dan header kolom yang diizinkan bisa dipakai mengurutkan.
 */
beforeEach(function () {
    $supplier = Supplier::factory()->create(['code' => 'YOTO', 'currency' => 'USD']);

    $make = fn (string $contract, string $docDate, string $createdAt): PurchaseOrder => tap(
        PurchaseOrder::create(['supplier_id' => $supplier->id, 'contract_no' => $contract, 'doc_date' => $docDate, 'currency' => 'USD']),
        fn (PurchaseOrder $order) => $order->forceFill(['created_at' => $createdAt])->saveQuietly(),
    );

    $this->first = $make('K-B', '2026-12-01', '2026-12-03 08:00:00');
    $this->second = $make('K-A', '2026-12-10', '2026-12-03 09:00:00');
    $this->third = $make('K-C', '2026-11-01', '2026-12-03 10:00:00');

    actingAs(userWithRole(Role::User));
});

function listedDocNos($component): array
{
    return $component->viewData('documents')->pluck('doc_no')->all();
}

it('mengurutkan waktu input terbaru dulu secara bawaan', function () {
    $list = Livewire::test(PurchaseOrderIndex::class);

    expect(listedDocNos($list))->toBe([$this->third->doc_no, $this->second->doc_no, $this->first->doc_no]);
});

it('mengurutkan lewat header tanggal dokumen dan membalik arah saat diklik lagi', function () {
    $list = Livewire::test(PurchaseOrderIndex::class)->call('sort', 'doc_date');

    expect(listedDocNos($list))->toBe([$this->second->doc_no, $this->first->doc_no, $this->third->doc_no]);

    $list->call('sort', 'doc_date');

    expect(listedDocNos($list))->toBe([$this->third->doc_no, $this->first->doc_no, $this->second->doc_no]);
});

it('mengurutkan teks naik lewat kolom khusus dokumen', function () {
    $list = Livewire::test(PurchaseOrderIndex::class)->call('sort', 'contract_no');

    expect(listedDocNos($list))->toBe([$this->second->doc_no, $this->first->doc_no, $this->third->doc_no]);
});

it('menolak kolom yang tidak diizinkan dan kembali ke bawaan', function () {
    $list = Livewire::test(PurchaseOrderIndex::class)->call('sort', 'password; drop table x')->assertSet('sortBy', 'created_at');

    expect(listedDocNos($list))->toBe([$this->third->doc_no, $this->second->doc_no, $this->first->doc_no]);

    $tampered = Livewire::withQueryParams(['urut' => 'id; select 1', 'arah' => 'sideways'])->test(PurchaseOrderIndex::class);

    expect(listedDocNos($tampered))->toBe([$this->third->doc_no, $this->second->doc_no, $this->first->doc_no]);
});

it('menampilkan kolom Diinput dengan jam', function () {
    Livewire::test(PurchaseOrderIndex::class)->assertSee('Diinput')->assertSee('03-12-2026 10:00');
});
