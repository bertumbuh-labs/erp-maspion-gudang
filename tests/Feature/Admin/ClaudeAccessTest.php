<?php

use App\Enums\Role;
use App\Livewire\Admin\ClaudeAccess;
use App\Models\McpLog;
use App\Models\User;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function claudeSession(User $user, bool $revoked = false): string
{
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], confidential: false);

    $token = Passport::token()->newInstance();
    $token->forceFill([
        'id' => bin2hex(random_bytes(40)), 'user_id' => $user->id, 'client_id' => $client->getKey(),
        'scopes' => ['mcp:use'], 'revoked' => $revoked, 'expires_at' => now()->addDay(),
    ])->save();

    return $token->id;
}

it('hanya administrator yang bisa membuka Akses Claude', function () {
    get('/admin/claude')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/admin/claude')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/claude')->assertForbidden();

    actingAs(administrator());
    get('/admin/claude')->assertOk()->assertSee('Akses Claude');
});

it('menu Akses Claude hanya terlihat oleh administrator', function () {
    actingAs(userWithRole(Role::SuperUser));
    get('/dashboard')->assertOk()->assertDontSee('Akses Claude');

    actingAs(administrator());
    get('/dashboard')->assertOk()->assertSee('Akses Claude');
});

it('menampilkan akses, sesi aktif, dan pemakaian per user', function () {
    $granted = userWithRole(Role::User, ['name' => 'Budi Gudang']);
    $granted->givePermissionTo('mcp.use');
    claudeSession($granted);
    claudeSession($granted, revoked: true);
    userWithRole(Role::User, ['name' => 'Citra Tanpa Akses']);

    McpLog::factory()->count(3)->create(['user_id' => $granted->id]);
    McpLog::factory()->denied()->create(['user_id' => $granted->id]);

    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)
        ->assertSee(['Budi Gudang', 'Diberi akses', '1 sesi', 'Citra Tanpa Akses', 'Tidak ada', 'Otomatis'])
        ->assertViewHas('usage', fn ($usage) => (int) $usage[$granted->id]->calls_30d === 3);
});

it('memberi akses Claude kepada user aktif', function () {
    $user = userWithRole(Role::User);
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->call('grant', $user->id)->assertDispatched('toast');

    expect($user->fresh()->can('mcp.use'))->toBeTrue();
});

it('tidak memberi akses kepada user nonaktif', function () {
    $user = userWithRole(Role::User, ['is_active' => false]);
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->call('grant', $user->id)->assertDispatched('toast', kind: 'error');

    expect($user->fresh()->can('mcp.use'))->toBeFalse();
});

it('mencabut akses sekaligus memutus semua sesi user itu', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');
    $first = claudeSession($user);
    $second = claudeSession($user);
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->call('revokeAccess', $user->id)->assertDispatched('toast');

    expect($user->fresh()->can('mcp.use'))->toBeFalse()
        ->and(Passport::token()->newQuery()->whereIn('id', [$first, $second])->where('revoked', true)->count())->toBe(2);
});

it('tidak mencabut akses administrator karena berasal dari levelnya', function () {
    $other = administrator();
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->call('revokeAccess', $other->id)->assertDispatched('toast', kind: 'error');

    expect($other->fresh()->can('mcp.use'))->toBeTrue();
});

it('memutus sesi tanpa mengubah izin, dan token yang dicabut ditolak konektor', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');
    $id = claudeSession($user);
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->call('revokeSessions', $user->id)->assertDispatched('toast');

    expect($user->fresh()->can('mcp.use'))->toBeTrue()
        ->and(Passport::token()->newQuery()->find($id)->revoked)->toBeTrue();
});

it('semua aksi menolak user tanpa mcp.manage', function () {
    $target = userWithRole(Role::User);
    $superUser = userWithRole(Role::SuperUser);

    foreach (['grant', 'revokeAccess', 'revokeSessions'] as $action) {
        actingAs(administrator());
        $component = Livewire::test(ClaudeAccess::class);

        actingAs($superUser);
        $component->call($action, $target->id)->assertForbidden();
    }

    Livewire::test(ClaudeAccess::class)->assertForbidden();

    expect($target->fresh()->can('mcp.use'))->toBeFalse();
});

it('menyaring log berdasarkan user dan status', function () {
    $budi = userWithRole(Role::User, ['name' => 'Budi Gudang']);
    $citra = userWithRole(Role::User, ['name' => 'Citra Gudang']);
    McpLog::factory()->create(['user_id' => $budi->id, 'tool' => 'check_stock']);
    McpLog::factory()->denied()->create(['user_id' => $citra->id, 'tool' => 'open_orders']);
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)
        ->assertSee(['check_stock', 'open_orders'])
        ->set('logUser', (string) $budi->id)
        ->assertSee('check_stock')->assertDontSee('open_orders')
        ->set('logUser', '')->set('logStatus', 'denied')
        ->assertSee('open_orders')->assertDontSee('check_stock');
});

it('menampilkan pesan bila belum ada panggilan', function () {
    actingAs(administrator());

    Livewire::test(ClaudeAccess::class)->assertSee('Belum ada panggilan dari Claude.');
});
