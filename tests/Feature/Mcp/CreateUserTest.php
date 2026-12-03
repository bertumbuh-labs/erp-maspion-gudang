<?php

use App\Enums\Role;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatUserTool;
use App\Models\AuditLog;
use App\Models\McpLog;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

/**
 * create_user (docs 06): satu-satunya tool tulis, hanya untuk administrator, hanya role user dan super_user.
 */
function userToolCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    $this->admin = administrator();
    Warehouse::factory()->create(['code' => 'AA']);
    RateLimiter::clear('mcp-create-user:'.$this->admin->id);
});

it('membuat user baru dengan password sementara dan wajib ganti password', function () {
    GudangServer::actingAs($this->admin)
        ->tool(BuatUserTool::class, ['name' => 'Budi Santoso', 'username' => 'Budi.S', 'email' => 'budi@example.test', 'warehouse' => 'AA'])
        ->assertOk()
        ->assertSee('temporary_password');

    $user = User::where('username', 'budi.s')->sole();

    expect($user->name)->toBe('Budi Santoso')
        ->and($user->email)->toBe('budi@example.test')
        ->and($user->is_active)->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->role())->toBe(Role::User)
        ->and($user->warehouse->code)->toBe('AA');
});

it('mengembalikan password yang benar-benar bisa dipakai login pertama', function () {
    Passport::actingAs($this->admin, ['mcp:use']);

    $result = userToolCall('tools/call', ['name' => 'create_user', 'arguments' => ['name' => 'Sari', 'username' => 'sari', 'role' => 'super_user']])
        ->assertOk()
        ->json('result.structuredContent');

    $user = User::where('username', 'sari')->sole();

    expect($result['username'])->toBe('sari')
        ->and($result['must_change_password'])->toBeTrue()
        ->and(strlen($result['temporary_password']))->toBe(12)
        ->and(Hash::check($result['temporary_password'], $user->password))->toBeTrue()
        ->and($user->role())->toBe(Role::SuperUser);

    // Password tidak boleh tersimpan di log MCP maupun log audit.
    expect(json_encode(McpLog::all()->toArray()))->not->toContain($result['temporary_password'])
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain($result['temporary_password']);
});

it('mencatat pembuatan user di log audit dan log MCP', function () {
    Passport::actingAs($this->admin, ['mcp:use']);

    userToolCall('tools/call', ['name' => 'create_user', 'arguments' => ['name' => 'Sari', 'username' => 'sari']])->assertOk();

    $user = User::where('username', 'sari')->sole();
    $audit = AuditLog::where('table_name', 'users')->where('record_id', $user->id)->sole();

    expect($audit->action)->toBe('create')
        ->and($audit->user_id)->toBe($this->admin->id)
        ->and($audit->new_values['via'])->toBe('mcp')
        ->and($audit->new_values['role'])->toBe('user')
        ->and($audit->new_values)->not->toHaveKey('password');

    $log = McpLog::sole();

    expect($log->tool)->toBe('create_user')
        ->and($log->status)->toBe('ok')
        ->and($log->arguments)->toBe(['name' => 'Sari', 'username' => 'sari']);
});

it('menolak role administrator dan input yang tidak valid', function (array $input, string $message) {
    GudangServer::actingAs($this->admin)
        ->tool(BuatUserTool::class, $input)
        ->assertHasErrors([$message]);

    expect(User::where('username', $input['username'] ?? '')->exists())->toBeFalse();
})->with([
    'role administrator' => [['name' => 'X', 'username' => 'xadmin', 'role' => 'administrator'], 'tidak bisa dibuat lewat Claude'],
    'role asing' => [['name' => 'X', 'username' => 'xrole', 'role' => 'dewa'], 'tidak bisa dibuat lewat Claude'],
    'username berspasi' => [['name' => 'X', 'username' => 'budi santoso'], 'Username hanya boleh berisi'],
    'username terlalu pendek' => [['name' => 'X', 'username' => 'ab'], 'Username minimal 3 karakter'],
    'gudang tidak ada' => [['name' => 'X', 'username' => 'xgudang', 'warehouse' => 'ZZ'], "Gudang 'ZZ' tidak ada"],
    'email salah' => [['name' => 'X', 'username' => 'xemail', 'email' => 'bukan-email'], 'Format email tidak valid'],
    'tanpa nama' => [['username' => 'tanpanama'], 'Nama wajib diisi'],
]);

it('menolak username dan email yang sudah dipakai', function () {
    User::factory()->create(['username' => 'dobel', 'email' => 'dobel@example.test']);

    GudangServer::actingAs($this->admin)
        ->tool(BuatUserTool::class, ['name' => 'X', 'username' => 'DOBEL'])
        ->assertHasErrors(["Username 'dobel' sudah dipakai"]);

    GudangServer::actingAs($this->admin)
        ->tool(BuatUserTool::class, ['name' => 'X', 'username' => 'baru', 'email' => 'dobel@example.test'])
        ->assertHasErrors(["Email 'dobel@example.test' sudah dipakai"]);
});

it('hanya terlihat dan bisa dipakai administrator', function () {
    foreach ([Role::User, Role::SuperUser] as $role) {
        $user = userWithRole($role);
        $user->givePermissionTo('mcp.use');

        Passport::actingAs($user, ['mcp:use']);

        $names = collect(userToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name');
        expect($names)->not->toContain('create_user');

        userToolCall('tools/call', ['name' => 'create_user', 'arguments' => ['name' => 'X', 'username' => 'penyusup']])->assertStatus(400);
    }

    expect(User::where('username', 'penyusup')->exists())->toBeFalse();

    Passport::actingAs($this->admin, ['mcp:use']);
    expect(collect(userToolCall('tools/list')->json('result.tools'))->pluck('name'))->toContain('create_user');
});

it('membatasi 10 akun per jam per administrator', function () {
    for ($i = 1; $i <= 10; $i++) {
        GudangServer::actingAs($this->admin)
            ->tool(BuatUserTool::class, ['name' => "User {$i}", 'username' => "user{$i}"])
            ->assertOk();
    }

    GudangServer::actingAs($this->admin)
        ->tool(BuatUserTool::class, ['name' => 'Kelebihan', 'username' => 'kelebihan'])
        ->assertHasErrors(['Batas 10 akun per jam']);

    expect(User::where('username', 'kelebihan')->exists())->toBeFalse();
});

it('menandai dirinya sebagai tool tulis dan semua tool lain tetap hanya-baca', function () {
    $definition = (new BuatUserTool)->toArray();

    expect($definition['annotations']['readOnlyHint'])->toBeFalse()
        ->and($definition['annotations']['destructiveHint'])->toBeFalse()
        ->and($definition['annotations']['idempotentHint'])->toBeFalse();

    foreach (glob(app_path('Mcp/Tools/*Tool.php')) as $file) {
        $class = 'App\\Mcp\\Tools\\'.basename($file, '.php');

        if ((new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        expect((new $class)->toArray()['annotations']['readOnlyHint'] ?? null)->toBeTrue($class);
    }

    expect(array_map('basename', glob(app_path('Mcp/Tools/Tulis/*.php'))))->toBe(['BuatDraftKirimanTool.php', 'BuatDraftOrderTool.php', 'BuatUserTool.php', 'DaftarDraftTool.php', 'HapusDraftTool.php', 'UbahDraftKirimanTool.php', 'UbahDraftOrderTool.php']);
});
