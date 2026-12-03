<?php

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Enums\WeightUnit;
use App\Livewire\Master\MaterialDetail;
use App\Livewire\Transaksi\IssueForm;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Livewire\Transaksi\StockOverview;
use App\Livewire\WeightUnitSwitch;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $this->machine = Machine::factory()->create(['division_id' => $this->division->id]);
    $this->supplier = Supplier::factory()->create(['currency' => 'USD']);
    $this->material = Material::factory()->create();
    $this->user = userWithRole(Role::User, ['weight_unit' => WeightUnit::Ton]);
    $this->superUser = userWithRole(Role::SuperUser);
});

it('memakai kg sebagai satuan awal user baru', function () {
    expect(userWithRole(Role::User)->fresh()->weight_unit)->toBe(WeightUnit::Kg);
});

it('menyimpan pilihan satuan user dan memberi tahu halaman lain', function () {
    $user = userWithRole(Role::User);
    actingAs($user);

    Livewire::test(WeightUnitSwitch::class)
        ->call('choose', 'ton')
        ->assertDispatched('weight-unit-changed');

    expect($user->fresh()->weight_unit)->toBe(WeightUnit::Ton);

    Livewire::test(WeightUnitSwitch::class)->call('choose', 'kg');

    expect($user->fresh()->weight_unit)->toBe(WeightUnit::Kg);
});

it('menolak satuan yang tidak dikenal', function () {
    actingAs($this->user);

    Livewire::test(WeightUnitSwitch::class)->call('choose', 'pound')->assertForbidden();

    expect($this->user->fresh()->weight_unit)->toBe(WeightUnit::Ton);
});

it('menampilkan pilihan satuan di menu samping', function () {
    actingAs($this->user);

    get('/stok')->assertOk()->assertSee('Satuan berat');
});

it('menampilkan stok dalam ton atau kg sesuai pilihan user, database tetap kg', function () {
    stockPoster()->post(draftReceipt($this->aa, $this->material, 24500), $this->superUser);

    actingAs($this->user);
    Livewire::test(StockOverview::class)
        ->assertSee('Stok good (ton)')
        ->assertSee('24,500');

    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();
    Livewire::test(StockOverview::class)
        ->assertSee('Stok good (kg)')
        ->assertSee('24.500');

    expect(stockOf($this->aa, $this->material))->toBe(24500.0);
});

it('menyimpan pemakaian yang diisi dalam ton sebagai kg', function () {
    stockPoster()->post(draftReceipt($this->aa, $this->material, 5000), $this->superUser);
    actingAs($this->user);

    Livewire::test(IssueForm::class)
        ->assertSet('weightUnit', 'ton')
        ->set('header.doc_date', '2026-12-02')
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->division->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.issued_kg', '1.2345')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) Issue::firstOrFail()->lines()->first()->issued_kg)->toBe(1234.5);
});

it('membaca ulang dokumen tersimpan dalam ton, dan menolak angka melebihi batas dalam ton', function () {
    $issue = draftIssue($this->aa, $this->division, $this->material, 400);
    actingAs($this->user);

    Livewire::test(IssueForm::class, ['document' => $issue->id])
        ->assertSet('lines.0.issued_kg', '0.4')
        ->set('lines.0.issued_kg', '100000')
        ->call('save')
        ->assertHasErrors(['lines.0.issued_kg']);
});

it('memindahkan isian form ke satuan baru tanpa mengubah beratnya saat user pindah satuan', function () {
    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();
    actingAs($this->user);

    $page = Livewire::test(IssueForm::class)
        ->set('lines.0.issued_kg', '400')
        ->assertSet('weightUnit', 'kg');

    $this->user->forceFill(['weight_unit' => WeightUnit::Ton])->save();

    $page->dispatch('weight-unit-changed')
        ->assertSet('weightUnit', 'ton')
        ->assertSet('lines.0.issued_kg', '0.4');

    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();

    $page->dispatch('weight-unit-changed')
        ->assertSet('lines.0.issued_kg', '400');
});

it('membuat PO dalam ton dan menutup sisa dalam ton', function () {
    actingAs($this->user);

    Livewire::test(PurchaseOrderForm::class)
        ->set('header.supplier_id', (string) $this->supplier->id)
        ->set('header.contract_no', 'SLPT260915')
        ->set('lines.0.division_id', (string) $this->division->id)
        ->set('lines.0.material_id', $this->material->id)
        ->set('lines.0.ordered_kg', '30')
        ->call('post')
        ->assertHasNoErrors();

    $po = PurchaseOrder::firstOrFail();
    $line = $po->lines()->firstOrFail();

    expect((float) $line->ordered_kg)->toBe(30000.0)
        ->and((float) $line->received_before_golive_kg)->toBe(0.0)
        ->and($po->status)->toBe(DocumentStatus::Posted);

    $this->superUser->forceFill(['weight_unit' => WeightUnit::Ton])->save();
    actingAs($this->superUser);

    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])
        ->call('openClose', $line->id)
        ->assertSet('closeKg', '30')
        ->set('closeKg', '12.5')
        ->set('closeReason', 'supplier tidak sanggup kirim')
        ->call('saveClose')
        ->assertHasNoErrors();

    expect((float) $line->refresh()->closed_short_kg)->toBe(12500.0);
});

it('menyimpan buffer stok bahan yang diisi dalam ton sebagai kg', function () {
    $param = MaterialStockParam::create([
        'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id,
        'movement_class' => 'normal', 'buffer_kg' => 2500, 'order_multiple_kg' => 500,
    ]);

    $this->superUser->forceFill(['weight_unit' => WeightUnit::Ton])->save();
    actingAs($this->superUser);

    Livewire::test(MaterialDetail::class, ['material' => $this->material])
        ->call('edit', $param->id)
        ->assertSet('buffer_kg', '2.5')
        ->assertSet('order_multiple_kg', '0.5')
        ->set('buffer_kg', '3')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $param->refresh()->buffer_kg)->toBe(3000.0)
        ->and((float) $param->order_multiple_kg)->toBe(500.0);
});
