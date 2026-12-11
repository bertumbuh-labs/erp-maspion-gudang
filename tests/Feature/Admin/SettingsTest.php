<?php

use App\Enums\Role;
use App\Livewire\Admin\Settings;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\CompanyProfile;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('hanya administrator yang bisa membuka Pengaturan', function () {
    get('/admin/pengaturan')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/admin/pengaturan')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/pengaturan')->assertForbidden();
    get('/dashboard')->assertDontSee('/admin/pengaturan');

    actingAs(administrator());
    get('/admin/pengaturan')->assertOk()->assertSee('Identitas di kop dokumen');
    get('/dashboard')->assertSee('/admin/pengaturan');
});

it('menampilkan nilai saat ini dan nilai awal dari migrasi', function () {
    actingAs(administrator());

    Livewire::test(Settings::class)
        ->assertSet('values.company_name', config('erp.company.name'))
        ->assertSet('values.show_pre_golive_received', true)
        ->assertSet('values.receipt_variance_pct', '1');
});

it('menyimpan perubahan, mencatat log audit, dan dipakai di kop dokumen', function () {
    $admin = administrator();
    actingAs($admin);

    Livewire::test(Settings::class)
        ->set('values.company_name', 'PT Logam Jawa')
        ->set('values.company_phone', '(031) 1234567')
        ->set('values.watch_factor', '1.5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(CompanyProfile::name())->toBe('PT Logam Jawa')
        ->and(CompanyProfile::phone())->toBe('(031) 1234567')
        ->and(Setting::number('watch_factor', 1.25))->toBe(1.5)
        ->and(Setting::find('company_name')->updated_by)->toBe($admin->id);

    $log = AuditLog::where('table_name', 'app_settings')->latest('id')->first();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->new_values)->toMatchArray(['company_name' => 'PT Logam Jawa', 'company_phone' => '(031) 1234567', 'watch_factor' => '1.5'])
        ->and($log->old_values)->toHaveKey('company_name');
});

it('tidak membuat log bila tidak ada yang berubah', function () {
    actingAs(administrator());

    Livewire::test(Settings::class)->call('save')->assertDispatched('toast', message: 'Tidak ada perubahan.', kind: 'info');

    expect(AuditLog::where('table_name', 'app_settings')->count())->toBe(0);
});

it('menolak isian yang tidak sah', function (string $key, string $value) {
    actingAs(administrator());

    Livewire::test(Settings::class)->set('values.'.$key, $value)->call('save')->assertHasErrors('values.'.$key);
})->with([
    'nama kosong' => ['company_name', ''],
    'email salah' => ['company_email', 'bukan-email'],
    'pengali di bawah 1' => ['watch_factor', '0.5'],
    'toleransi lebih dari 100' => ['receipt_variance_pct', '150'],
    'lead time bukan angka' => ['default_lead_time_days', 'abc'],
]);

it('menolak user biasa menyimpan pengaturan', function () {
    actingAs(userWithRole(Role::SuperUser));

    Livewire::test(Settings::class)->assertForbidden();
});

it('memakai nilai config bila pengaturan kop dikosongkan di database', function () {
    Setting::put('company_name', '   ');

    expect(CompanyProfile::name())->toBe((string) config('erp.company.name'));
});

it('menyembunyikan kolom sebelum go-live di form PO tanpa menghapus nilainya', function () {
    $po = PurchaseOrder::create(['supplier_id' => Supplier::factory()->create()->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19', 'currency' => 'USD']);
    $line = $po->lines()->create([
        'line_no' => 1,
        'division_id' => Division::factory()->create(['warehouse_id' => Warehouse::factory()->create()->id])->id,
        'material_id' => Material::factory()->create()->id,
        'ordered_kg' => 30000,
        'received_before_golive_kg' => 5000,
    ]);

    actingAs(userWithRole(Role::SuperUser));

    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])->assertSee('Sudah diterima sebelum go-live');

    Setting::put('show_pre_golive_received', '0');

    Livewire::test(PurchaseOrderForm::class, ['document' => $po->id])
        ->assertDontSee('Sudah diterima sebelum go-live')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $line->fresh()->received_before_golive_kg)->toBe(5000.0);
});
