<?php

use App\Enums\Role;
use App\Livewire\Admin\EditLockList;
use App\Livewire\Master\Coatings;
use App\Livewire\Master\MaterialDetail;
use App\Livewire\Master\Materials;
use App\Livewire\Master\ProductDetail;
use App\Models\AuditLog;
use App\Models\Coating;
use App\Models\EditLock;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\User;
use App\Models\Warehouse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Kunci edit pada dialog edit master: satu record diedit satu orang pada satu waktu.
 */
beforeEach(function () {
    $this->budi = userWithRole(Role::User, ['name' => 'Budi']);
    $this->sari = userWithRole(Role::User, ['name' => 'Sari']);
    $this->material = Material::factory()->create();
});

function masterPage(User $user, string $component, array $params = []): Testable
{
    actingAs($user);

    return Livewire::test($component, $params);
}

function masterAs(User $user, Testable $page): Testable
{
    actingAs($user);

    return $page;
}

it('menolak membuka dialog edit bahan yang sedang diedit orang lain', function () {
    $budi = masterPage($this->budi, Materials::class);
    $sari = masterPage($this->sari, Materials::class);

    masterAs($this->budi, $budi)->call('edit', $this->material->id)->assertSet('showForm', true);
    masterAs($this->sari, $sari)->call('edit', $this->material->id)
        ->assertSet('showForm', false)
        ->assertDispatched('toast', kind: 'error');

    expect(EditLock::query()->count())->toBe(1);
});

it('menolak nonaktifkan dan hapus bahan yang sedang diedit orang lain', function () {
    $lead = userWithRole(Role::SuperUser, ['name' => 'Lead']);
    $budi = masterPage($this->budi, Materials::class);
    $leadPage = masterPage($lead, Materials::class);
    masterAs($this->budi, $budi)->call('edit', $this->material->id);

    masterAs($lead, $leadPage)
        ->call('toggleActive', $this->material->id)->assertDispatched('toast', kind: 'error')
        ->call('delete', $this->material->id)->assertDispatched('toast', kind: 'error');

    expect($this->material->fresh()->is_active)->toBeTrue()
        ->and(Material::query()->whereKey($this->material->id)->exists())->toBeTrue();
});

it('memberi kunci kepada orang berikutnya setelah dialog ditutup atau disimpan', function () {
    $budi = masterPage($this->budi, Materials::class);
    $sari = masterPage($this->sari, Materials::class);

    masterAs($this->budi, $budi)->call('edit', $this->material->id)->call('closeDialog');
    expect(EditLock::query()->count())->toBe(0);

    masterAs($this->sari, $sari)->call('edit', $this->material->id)->assertSet('showForm', true);
    expect(EditLock::query()->first()->user_id)->toBe($this->sari->id);

    masterAs($this->sari, $sari)->call('save')->assertHasNoErrors()->assertSet('showForm', false);
    expect(EditLock::query()->count())->toBe(0);
});

it('menutup dialog dan menolak simpan bila kunci sudah diambil orang lain', function () {
    $budi = masterPage($this->budi, Materials::class);
    masterAs($this->budi, $budi)->call('edit', $this->material->id);

    EditLock::query()->update(['user_id' => $this->sari->id, 'token' => 'milik-sari']);

    masterAs($this->budi, $budi)->call('save')->assertSet('showForm', false)->assertDispatched('toast', kind: 'error');
    masterAs($this->budi, $budi)->call('edit', $this->material->id)->assertSet('showForm', false);
});

it('menutup dialog saat denyut mendapati kunci sudah lepas', function () {
    $budi = masterPage($this->budi, Materials::class);
    masterAs($this->budi, $budi)->call('edit', $this->material->id);

    EditLock::query()->delete();

    masterAs($this->budi, $budi)->call('keepEditLock')->assertSet('showForm', false)->assertDispatched('toast', kind: 'error');
});

it('berlaku juga pada halaman master umum seperti coating', function () {
    $coating = Coating::factory()->create();
    $budi = masterPage($this->budi, Coatings::class);
    $sari = masterPage($this->sari, Coatings::class);

    masterAs($this->budi, $budi)->call('edit', $coating->id)->assertSet('showForm', true);
    masterAs($this->sari, $sari)->call('edit', $coating->id)->assertSet('showForm', false);
    masterAs($this->sari, $sari)->call('toggleActive', $coating->id)->assertDispatched('toast', kind: 'error');

    expect($coating->fresh()->is_active)->toBeTrue();
});

it('berlaku pada komponen BOM dan parameter stok', function () {
    $component = ProductComponent::factory()->create();
    $param = MaterialStockParam::factory()->create(['material_id' => $this->material->id, 'warehouse_id' => Warehouse::factory()]);

    $bomBudi = masterPage($this->budi, ProductDetail::class, ['product' => Product::find($component->product_id)]);
    $bomBudi->call('edit', $component->id)->assertSet('showForm', true);
    $bomSari = masterPage($this->sari, ProductDetail::class, ['product' => Product::find($component->product_id)]);
    $bomSari->call('edit', $component->id)->assertSet('showForm', false);
    $bomSari->call('remove', $component->id)->assertDispatched('toast', kind: 'error');

    $paramBudi = masterPage($this->budi, MaterialDetail::class, ['material' => $this->material]);
    $paramBudi->call('edit', $param->id)->assertSet('showForm', true);
    $paramSari = masterPage($this->sari, MaterialDetail::class, ['material' => $this->material]);
    $paramSari->call('edit', $param->id)->assertSet('showForm', false);
    $paramSari->call('remove', $param->id)->assertDispatched('toast', kind: 'error');

    expect(ProductComponent::query()->whereKey($component->id)->exists())->toBeTrue()
        ->and(MaterialStockParam::query()->whereKey($param->id)->exists())->toBeTrue();
});

it('hanya menampilkan halaman Kunci edit kepada Administrator dan Super User', function () {
    get('/admin/kunci-edit')->assertRedirect('/login');

    actingAs($this->budi);
    get('/admin/kunci-edit')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/kunci-edit')->assertOk();
});

it('membiarkan Administrator melepas paksa kunci dan mencatatnya di log audit', function () {
    masterPage($this->budi, Materials::class)->call('edit', $this->material->id);
    $lock = EditLock::query()->first();

    $admin = administrator();
    actingAs($admin);
    Livewire::test(EditLockList::class)
        ->assertSee('Budi')->assertSee($this->material->code)
        ->call('release', $lock->id)->assertDispatched('toast');

    expect(EditLock::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'lock_takeover')->where('user_id', $admin->id)->count())->toBe(1);

    masterPage($this->sari, Materials::class)->call('edit', $this->material->id)->assertSet('showForm', true);
});

it('menolak user biasa melepas paksa kunci', function () {
    masterPage($this->budi, Materials::class)->call('edit', $this->material->id);

    actingAs($this->sari);
    Livewire::test(EditLockList::class)->assertForbidden();

    expect(EditLock::query()->count())->toBe(1);
});
