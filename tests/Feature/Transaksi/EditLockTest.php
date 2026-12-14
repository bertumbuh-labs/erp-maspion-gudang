<?php

use App\Enums\Role;
use App\Livewire\Transaksi\ReceiptForm;
use App\Livewire\Transaksi\ReceiptIndex;
use App\Models\AuditLog;
use App\Models\EditLock;
use App\Models\Material;
use App\Models\Receipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\EditLocks;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

/**
 * Kunci edit dokumen: satu draft dibuka satu orang, yang lain hanya melihat dan tidak bisa menimpa.
 */
beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->receipt = draftReceipt($this->warehouse, Material::factory()->create(), 100);
    $this->budi = userWithRole(Role::User, ['name' => 'Budi']);
    $this->sari = userWithRole(Role::User, ['name' => 'Sari']);
});

function openReceipt(User $user, int $id): Testable
{
    actingAs($user);

    return Livewire::test(ReceiptForm::class, ['document' => $id]);
}

/** Livewire memakai user yang sedang login saat tiap panggilan, jadi pilih user sebelum memakai halamannya. */
function asUser(User $user, Testable $page): Testable
{
    actingAs($user);

    return $page;
}

it('memberi kunci kepada pembuka pertama dan menjadikan pembuka kedua hanya-baca', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);
    $sari = openReceipt($this->sari, $this->receipt->id);

    $budi->assertDontSee('Sedang dibuka oleh')->assertSeeHtml('wire:poll.keep-alive.30s="keepEditLock"');
    $sari->assertSeeHtml('wire:poll.keep-alive.10s="keepEditLock"')->assertSee('Sedang dibuka oleh Budi')->assertSee('Anda hanya bisa melihat');

    expect(EditLock::query()->count())->toBe(1)
        ->and(EditLock::query()->first()->user_id)->toBe($this->budi->id);
});

it('menolak simpan, hapus, dan tambah baris dari pembuka kedua walau dipanggil langsung', function () {
    openReceipt($this->budi, $this->receipt->id);
    $sari = openReceipt($this->sari, $this->receipt->id);

    $sari->set('lines.0.received_kg', '999')->call('save')->assertDispatched('toast', kind: 'error');
    $sari->call('discard')->assertDispatched('toast', kind: 'error');
    $sari->call('addLine')->assertForbidden();

    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(100.0)
        ->and(Receipt::query()->whereKey($this->receipt->id)->exists())->toBeTrue();
});

it('membiarkan pemegang kunci menyimpan seperti biasa', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);

    $budi->set('lines.0.received_kg', '150')->call('save')->assertHasNoErrors()->assertDispatched('toast');

    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(150.0);
});

it('mengizinkan user yang sama membuka ulang dokumennya tanpa terkunci oleh tab lamanya', function () {
    openReceipt($this->budi, $this->receipt->id);
    $again = openReceipt($this->budi, $this->receipt->id);

    $again->assertDontSee('Sedang dibuka oleh')->set('lines.0.received_kg', '120')->call('save')->assertHasNoErrors();

    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(120.0)
        ->and(EditLock::query()->count())->toBe(1);
});

it('membuat tab lama user yang sama hanya-baca setelah tab barunya mengambil kunci', function () {
    $old = openReceipt($this->budi, $this->receipt->id);
    openReceipt($this->budi, $this->receipt->id);

    $old->call('keepEditLock')->assertSet('lockLost', true)->assertSee('Kunci edit Anda sudah lepas');
    $old->set('lines.0.received_kg', '777')->call('save')->assertDispatched('toast', kind: 'error');

    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(100.0);
});

it('mengambil alih kunci yang pemegangnya berhenti mengirim denyut', function () {
    EditLock::factory()->expired()->create([
        'lockable_type' => 'trx_receipts', 'lockable_id' => $this->receipt->id, 'user_id' => $this->budi->id,
    ]);

    openReceipt($this->sari, $this->receipt->id)->assertDontSee('Sedang dibuka oleh');

    expect(EditLock::query()->first()->user_id)->toBe($this->sari->id);
});

it('memperpanjang kunci lewat denyut dan menolak pemegang lama yang kuncinya sudah diambil', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);
    EditLock::query()->update(['heartbeat_at' => now()->subSeconds(90)]);

    $budi->call('keepEditLock');

    expect(EditLock::query()->first()->heartbeat_at->greaterThan(now()->subSeconds(5)))->toBeTrue();

    EditLock::query()->update(['user_id' => $this->sari->id, 'token' => 'milik-sari']);

    asUser($this->budi, $budi)->set('lines.0.received_kg', '555')->call('save')->assertDispatched('toast', kind: 'error');
    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(100.0);
});

it('memberi kunci dan memuat ulang isi bagi yang menunggu begitu pemegangnya selesai', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);
    $sari = openReceipt($this->sari, $this->receipt->id);

    asUser($this->budi, $budi)->set('lines.0.received_kg', '175')->call('save');

    asUser($this->sari, $sari)->call('keepEditLock')->assertSee('Sedang dibuka oleh Budi');

    actingAs($this->budi);
    post(route('edit-locks.release'), ['token' => $budi->get('editLockToken')]);

    asUser($this->sari, $sari)->call('keepEditLock')
        ->assertDontSee('Sedang dibuka oleh')
        ->assertDispatched('toast')
        ->assertSet('lines.0.received_kg', '175');

    $sari->set('lines.0.received_kg', '180')->call('save')->assertHasNoErrors();
    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(180.0);
});

it('hanya melepas kunci milik token dan user yang mengirim permintaan lepas', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);

    actingAs($this->sari);
    post(route('edit-locks.release'), ['token' => $budi->get('editLockToken')])->assertNoContent();
    expect(EditLock::query()->count())->toBe(1);

    actingAs($this->budi);
    post(route('edit-locks.release'), ['token' => 'bukan-token-budi'])->assertNoContent();
    expect(EditLock::query()->count())->toBe(1);

    post(route('edit-locks.release'), ['token' => $budi->get('editLockToken')])->assertNoContent();
    expect(EditLock::query()->count())->toBe(0);
});

it('melepas kunci saat draft dihapus', function () {
    $budi = openReceipt($this->budi, $this->receipt->id);

    $budi->call('discard');

    expect(Receipt::query()->whereKey($this->receipt->id)->exists())->toBeFalse()
        ->and(EditLock::query()->count())->toBe(0);
});

it('tidak memberi kunci pada dokumen baru', function () {
    actingAs($this->budi);
    Livewire::test(ReceiptForm::class);

    expect(EditLock::query()->count())->toBe(0);
});

it('membiarkan Administrator mengambil alih kunci, dan pemegang lama tidak bisa menyimpan lagi', function () {
    $admin = administrator();
    $budi = openReceipt($this->budi, $this->receipt->id);
    $page = openReceipt($admin, $this->receipt->id);

    $page->assertSee('Ambil alih')->call('takeOverEditLock')->assertDontSee('Sedang dibuka oleh');

    asUser($this->budi, $budi)->set('lines.0.received_kg', '321')->call('save')->assertDispatched('toast', kind: 'error');
    asUser($admin, $page)->set('lines.0.received_kg', '130')->call('save')->assertHasNoErrors();

    expect((float) $this->receipt->lines()->first()->received_kg)->toBe(130.0)
        ->and(AuditLog::query()->where('action', 'lock_takeover')->count())->toBe(1);
});

it('menolak user biasa mengambil alih kunci dan tidak menampilkan tombolnya', function () {
    openReceipt($this->budi, $this->receipt->id);
    $sari = openReceipt($this->sari, $this->receipt->id);

    $sari->assertDontSee('Ambil alih')->call('takeOverEditLock')->assertForbidden();

    expect(EditLock::query()->first()->user_id)->toBe($this->budi->id);
});

it('menandai dokumen yang sedang dibuka di daftar dokumen', function () {
    openReceipt($this->budi, $this->receipt->id);

    actingAs($this->sari);
    Livewire::test(ReceiptIndex::class)->assertSee('Sedang dibuka oleh Budi');
});

it('menolak pembatalan dokumen final yang sedang dibuka orang lain', function () {
    stockPoster()->post($this->receipt, $this->budi);
    $admin = administrator();
    $superUser = userWithRole(Role::SuperUser);

    openReceipt($superUser, $this->receipt->id);
    $page = openReceipt($admin, $this->receipt->id);

    $page->set('reason', 'Salah input')->call('void')->assertDispatched('toast', kind: 'error');

    expect($this->receipt->fresh()->isPosted())->toBeTrue();
});

it('memperlakukan kunci kedaluwarsa sebagai bebas di daftar penanda', function () {
    EditLock::factory()->expired()->create(['lockable_type' => 'trx_receipts', 'lockable_id' => $this->receipt->id]);

    expect(app(EditLocks::class)->activeFor('trx_receipts', [$this->receipt->id]))->toBeEmpty();
});
