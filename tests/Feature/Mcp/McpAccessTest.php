<?php

use App\Enums\Role;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

/**
 * Pintu masuk /mcp/gudang (docs 06 bagian 2 dan 3): wajib token OAuth, user aktif, dan permission mcp.use.
 */
function mcpCall(array $body = []): TestResponse
{
    return test()->postJson('/mcp/gudang', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping', 'params' => [], ...$body,
    ], ['Accept' => 'application/json, text/event-stream']);
}

it('menolak permintaan tanpa token OAuth', function () {
    mcpCall()->assertUnauthorized();
});

it('menolak user yang tidak diberi mcp.use', function () {
    Passport::actingAs(userWithRole(Role::SuperUser), ['mcp:use']);

    mcpCall()->assertForbidden()->assertJsonPath('message', 'Akun ini tidak punya akses konektor Claude. Hubungi administrator ERP.');
});

it('menolak user nonaktif walau punya mcp.use', function () {
    $user = administrator(['is_active' => false]);
    Passport::actingAs($user, ['mcp:use']);

    mcpCall()->assertForbidden();
});

it('mengizinkan administrator dan user yang diberi mcp.use per orang', function () {
    Passport::actingAs(administrator(), ['mcp:use']);
    mcpCall()->assertOk();

    $granted = userWithRole(Role::User);
    $granted->givePermissionTo('mcp.use');
    Passport::actingAs($granted, ['mcp:use']);
    mcpCall()->assertOk();
});

it('menyediakan metadata OAuth untuk Claude', function () {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('code_challenge_methods_supported', ['S256'])
        ->assertJsonPath('scopes_supported', ['mcp:use']);

    $this->getJson('/.well-known/oauth-protected-resource/mcp/gudang')->assertOk();
});

it('menampilkan halaman persetujuan berbahasa Indonesia untuk user yang sudah login', function () {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Claude', ['https://claude.ai/api/mcp/auth_callback'], confidential: false,
    );

    $this->actingAs(administrator(['name' => 'Budi Gudang']))
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => $client->getKey(),
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'abc',
            'code_challenge' => str_repeat('a', 43),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->assertSee('Izinkan Claude membaca data ERP Gudang Bahan?')
        ->assertSee('Claude tidak bisa mengubah data apa pun.')
        ->assertSee('Budi Gudang');
});

it('mengarahkan tamu ke halaman login sebelum persetujuan', function () {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Claude', ['https://claude.ai/api/mcp/auth_callback'], confidential: false,
    );

    $this->get('/oauth/authorize?'.http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
    ]))->assertRedirectToRoute('login');
});

it('hanya menerima pendaftaran klien OAuth dengan redirect ke Claude', function () {
    $register = fn (string $redirect) => $this->postJson('/oauth/register', [
        'client_name' => 'Klien uji', 'redirect_uris' => [$redirect],
    ]);

    $register('https://claude.ai/api/mcp/auth_callback')->assertCreated();
    $register('https://claude.com/api/mcp/auth_callback')->assertCreated();
    $register('https://penyerang.example/callback')->assertStatus(400);
});
