<?php

use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Support\StockException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $division = Division::factory()->create(['warehouse_id' => $warehouse->id]);
    $material = Material::factory()->create();

    $this->po = PurchaseOrder::create([
        'supplier_id' => Supplier::factory()->create()->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19', 'currency' => 'USD',
    ]);
    $this->lineOne = $this->po->lines()->create(['line_no' => 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 30000]);
    $this->lineTwo = $this->po->lines()->create(['line_no' => 2, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => 10000]);

    $this->superUser = userWithRole(Role::SuperUser);
    $this->admin = administrator();
    $this->ordinaryUser = userWithRole(Role::User);
});

function editLockedPo(): Testable
{
    return Livewire::test(PurchaseOrderForm::class, ['document' => test()->po->id]);
}

it('memberi izin kunci baris hanya kepada super user dan administrator', function () {
    expect($this->superUser->can('po.lock'))->toBeTrue()
        ->and($this->admin->can('po.lock'))->toBeTrue()
        ->and($this->ordinaryUser->can('po.lock'))->toBeFalse();
});

it('membiarkan super user dan administrator mengunci lalu membuka kunci baris draft', function (string $role) {
    actingAs($role === 'admin' ? $this->admin : $this->superUser);

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->assertDispatched('toast', message: 'Baris 1 dikunci.');

    $locked = $this->lineOne->refresh();
    expect($locked->isLocked())->toBeTrue()
        ->and($locked->locked_by)->toBe(auth()->id());
    expect($this->lineTwo->refresh()->isLocked())->toBeFalse();

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->assertDispatched('toast', message: 'Kunci baris 1 dibuka.');

    expect($this->lineOne->refresh()->isLocked())->toBeFalse()
        ->and($this->lineOne->locked_by)->toBeNull();
})->with(['super user' => 'super', 'administrator' => 'admin']);

it('menolak user biasa mengunci atau membuka kunci baris', function () {
    actingAs($this->ordinaryUser);

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->assertForbidden();

    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->assertForbidden();

    expect($this->lineOne->refresh()->isLocked())->toBeTrue();
});

it('hanya menampilkan tombol kunci untuk yang berhak', function () {
    actingAs($this->superUser);
    expect(editLockedPo()->html())->toContain('toggleLineLock('.$this->lineOne->id.')');

    actingAs($this->ordinaryUser);
    expect(editLockedPo()->html())->not->toContain('toggleLineLock');
});

it('tidak mengubah dan tidak menghapus baris terkunci, apa pun yang dikirim browser', function () {
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();

    foreach ([$this->superUser, $this->admin] as $user) {
        actingAs($user);

        editLockedPo()->set('lines.0.ordered_kg', '1')->call('save');
        editLockedPo()->set('lines', [editLockedPo()->get('lines.1')])->call('save');
        editLockedPo()->call('removeLine', 0)->assertForbidden();
    }

    expect((float) $this->lineOne->refresh()->ordered_kg)->toBe(30000.0)
        ->and($this->po->lines()->whereKey($this->lineOne->id)->exists())->toBeTrue();
});

it('tetap menyimpan baris lain yang tidak terkunci', function () {
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();
    actingAs($this->superUser);

    editLockedPo()->set('lines.1.ordered_kg', '12000')->call('save')->assertHasNoErrors();

    expect((float) $this->lineTwo->refresh()->ordered_kg)->toBe(12000.0)
        ->and((float) $this->lineOne->refresh()->ordered_kg)->toBe(30000.0);
});

it('bisa diubah lagi setelah kuncinya dibuka', function () {
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();
    actingAs($this->superUser);

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)
        ->set('lines.0.ordered_kg', '31000')->call('save')->assertHasNoErrors();

    expect((float) $this->lineOne->refresh()->ordered_kg)->toBe(31000.0);
});

it('membuang isian yang belum disimpan pada baris yang baru dikunci', function () {
    actingAs($this->superUser);

    editLockedPo()->set('lines.0.ordered_kg', '99')->call('toggleLineLock', $this->lineOne->id)
        ->assertSet('lines.0.ordered_kg', '30000')
        ->call('save');

    expect((float) $this->lineOne->refresh()->ordered_kg)->toBe(30000.0);
});

it('menolak menghapus draft yang masih punya baris terkunci', function () {
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();
    actingAs($this->superUser);

    editLockedPo()->call('discard')->assertDispatched('toast', kind: 'error');

    expect(PurchaseOrder::query()->whereKey($this->po->id)->exists())->toBeTrue();

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->call('discard');

    expect(PurchaseOrder::query()->whereKey($this->po->id)->exists())->toBeFalse();
});

it('tidak mengizinkan kunci pada PO yang sudah final, dan kunci lama tidak menghalangi koreksinya', function () {
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();
    app(OrderDocuments::class)->post($this->po->refresh(), $this->superUser);
    actingAs($this->superUser);

    editLockedPo()->call('toggleLineLock', $this->lineTwo->id)
        ->assertDispatched('toast', message: 'Kunci baris hanya untuk PO yang masih draft.', kind: 'error');

    expect($this->lineTwo->refresh()->isLocked())->toBeFalse();

    editLockedPo()->set('lines.0.ordered_kg', '29000')->call('save')->assertHasNoErrors();

    expect((float) $this->lineOne->refresh()->ordered_kg)->toBe(29000.0);
});

it('mencatat kunci dan buka kunci di audit log', function () {
    actingAs($this->superUser);

    editLockedPo()->call('toggleLineLock', $this->lineOne->id)->call('toggleLineLock', $this->lineOne->id);

    $entries = AuditLog::query()->where('table_name', 'trx_purchase_order_lines')->where('record_id', $this->lineOne->id)
        ->where('action', 'update')->orderBy('id')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->user_id)->toBe($this->superUser->id)
        ->and($entries[0]->new_values['locked_by'])->toBe($this->superUser->id)
        ->and($entries[1]->new_values['locked_by'])->toBeNull();
});

it('menolak perubahan dan penghapusan baris terkunci lewat tool MCP', function () {
    $this->po->forceFill(['mcp_draft' => true])->save();
    $this->lineOne->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();

    $drafts = app(PurchaseOrderDrafts::class);
    $line = fn ($model, array $override = []): array => [
        'id' => $model->id, 'line_no' => $model->line_no, 'division_id' => $model->division_id, 'material_id' => $model->material_id,
        'ordered_kg' => (float) $model->ordered_kg, 'unit_price_per_ton' => null, ...$override,
    ];

    expect(fn () => $drafts->update($this->po, [], [$line($this->lineOne, ['ordered_kg' => 1.0]), $line($this->lineTwo)]))
        ->toThrow(StockException::class, 'Baris 1 dikunci');

    expect(fn () => $drafts->update($this->po, [], [$line($this->lineTwo)]))
        ->toThrow(StockException::class, 'tidak bisa dihapus');

    expect(fn () => $drafts->delete($this->po))->toThrow(StockException::class, 'baris yang dikunci');

    expect((float) $this->lineOne->refresh()->ordered_kg)->toBe(30000.0);

    $drafts->update($this->po, [], [$line($this->lineOne), $line($this->lineTwo, ['ordered_kg' => 11000.0])]);

    expect((float) $this->lineTwo->refresh()->ordered_kg)->toBe(11000.0);
});

it('menghapus baris di tengah yang tidak terkunci, walau baris di atas dan bawahnya terkunci', function () {
    $material = $this->lineOne->material_id;
    $lineThree = $this->po->lines()->create(['line_no' => 3, 'division_id' => $this->lineOne->division_id, 'material_id' => $material, 'ordered_kg' => 5000]);

    foreach ([$this->lineOne, $lineThree] as $line) {
        $line->forceFill(['locked_at' => now(), 'locked_by' => $this->admin->id])->save();
    }

    actingAs($this->superUser);

    editLockedPo()->call('removeLine', 1)->assertHasNoErrors()->call('save')->assertHasNoErrors();

    expect($this->po->lines()->orderBy('line_no')->pluck('line_no')->all())->toBe([1, 3]);
});

it('tidak menghapus baris yang ditambah user lain sesudah halaman dimuat', function () {
    actingAs($this->superUser);

    $page = editLockedPo();
    $added = $this->po->lines()->create(['line_no' => 3, 'division_id' => $this->lineOne->division_id, 'material_id' => $this->lineOne->material_id, 'ordered_kg' => 5000]);

    $page->call('removeLine', 1)->set('lines.0.ordered_kg', '31000')->call('save');

    expect($this->po->lines()->orderBy('line_no')->pluck('line_no')->all())->toBe([1, 3])
        ->and($this->po->lines()->whereKey($added->id)->exists())->toBeTrue()
        ->and((float) $this->lineOne->refresh()->ordered_kg)->toBe(31000.0);
});

it('membersihkan pesan galat saat baris dihapus supaya tidak pindah ke baris lain', function () {
    actingAs($this->superUser);

    editLockedPo()->set('lines.1.ordered_kg', '')->call('save')->assertHasErrors(['lines.1.ordered_kg'])
        ->call('removeLine', 0)->assertHasNoErrors();
});

it('memberi kunci DOM baris yang memuat nomor urutnya, supaya baris di bawah baris yang dihapus dibuat ulang', function () {
    actingAs($this->superUser);

    $page = editLockedPo();
    $key = $page->get('lines.1._key');

    expect($page->html())->toContain('wire:key="line-'.$key.'-1"');

    $page->call('removeLine', 0);

    expect($page->html())->toContain('wire:key="line-'.$key.'-0"')->not->toContain('wire:key="line-'.$key.'-1"');
});
