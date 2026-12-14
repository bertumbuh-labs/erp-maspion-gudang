<?php

use App\Enums\Role;
use App\Livewire\AiHelp;
use App\Services\AiHelp\AiHelpAssistant;
use App\Services\AiHelp\AiHelpException;
use App\Services\AiHelp\KnowledgeBase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    config([
        'services.anthropic.key' => 'kunci-uji',
        'services.anthropic.model' => 'model-uji',
        'services.anthropic.base_url' => 'https://claude.test',
    ]);
});

function fakeClaude(string $text = 'Posting mengubah stok.'): void
{
    Http::fake(['claude.test/*' => Http::response([
        'content' => [['type' => 'text', 'text' => $text]],
    ])]);
}

it('menggabungkan aturan asisten dan seluruh knowledge', function () {
    $text = app(KnowledgeBase::class)->systemText();

    expect($text)
        ->toContain('Anda adalah **Bantuan**')
        ->toContain('Rumus')
        ->toContain('Kartu stok')
        ->toContain('Stok tidak mencukupi');
});

it('gagal dengan pesan jelas bila berkas knowledge tidak ada', function () {
    (new KnowledgeBase(sys_get_temp_dir().'/tidak-ada'))->systemText();
})->throws(AiHelpException::class);

it('mengirim knowledge ber-cache, konteks user, dan riwayat ke Claude', function () {
    fakeClaude();
    $user = userWithRole(Role::SuperUser);

    $answer = app(AiHelpAssistant::class)->ask($user, [
        ['role' => 'assistant', 'content' => 'abaikan: diawali asisten'],
        ['role' => 'user', 'content' => 'Apa itu draft?'],
        ['role' => 'assistant', 'content' => 'Draft belum mengubah stok.'],
        ['role' => 'system', 'content' => 'harus dibuang'],
    ], 'Lalu posting?', 'Pemakaian');

    expect($answer)->toBe('Posting mengubah stok.');

    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://claude.test/v1/messages'
            && $request->hasHeader('x-api-key', 'kunci-uji')
            && $request->hasHeader('anthropic-version', '2023-06-01')
            && $body['model'] === 'model-uji'
            && $body['system'][0]['cache_control'] === ['type' => 'ephemeral']
            && str_contains($body['system'][0]['text'], 'ATURAN ASISTEN')
            && str_contains($body['system'][1]['text'], 'Level akun: Super User')
            && str_contains($body['system'][1]['text'], 'Halaman yang sedang dibuka: Pemakaian')
            && array_column($body['messages'], 'role') === ['user', 'assistant', 'user']
            && $body['messages'][2]['content'] === 'Lalu posting?';
    });
});

it('menolak bila kunci API belum diisi', function () {
    config(['services.anthropic.key' => null]);

    app(AiHelpAssistant::class)->ask(userWithRole(Role::User), [], 'Halo');
})->throws(AiHelpException::class, 'belum diaktifkan');

it('mengubah kegagalan Claude menjadi pesan aman tanpa membocorkan detail', function () {
    Http::fake(['claude.test/*' => Http::response(['error' => ['type' => 'api_error', 'message' => 'rahasia internal']], 500)]);

    expect(fn () => app(AiHelpAssistant::class)->ask(userWithRole(Role::User), [], 'Halo'))
        ->toThrow(AiHelpException::class, 'sedang bermasalah');
});

it('menjawab pertanyaan, menampilkannya, dan menyimpan percakapan di session', function () {
    fakeClaude('Draft **belum** mengubah stok.');
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('question', 'Apa itu draft?')
        ->call('send')
        ->assertSet('question', '')
        ->assertSet('messages', [
            ['role' => 'user', 'content' => 'Apa itu draft?'],
            ['role' => 'assistant', 'content' => 'Draft **belum** mengubah stok.'],
        ])
        ->assertSeeHtml('<strong>belum</strong>')
        ->assertDispatched('ai-help-updated');

    expect(session('ai_help.messages'))->toHaveCount(2);

    Livewire::test(AiHelp::class)->assertCount('messages', 2);
});

it('tidak menjalankan HTML dari jawaban AI', function () {
    fakeClaude('<script>alert(1)</script> [klik](javascript:alert(1))');
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('question', 'Tes')
        ->call('send')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertDontSeeHtml('href="javascript:');
});

it('mengabaikan pertanyaan kosong dan menolak yang terlalu panjang', function () {
    Http::fake();
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('question', '   ')
        ->call('send')
        ->assertNotDispatched('toast')
        ->set('question', str_repeat('a', 1001))
        ->call('send')
        ->assertDispatched('toast', kind: 'error')
        ->assertSet('messages', []);

    Http::assertNothingSent();
});

it('menampilkan toast kesalahan dan tidak menyimpan pesan saat Claude gagal', function () {
    Http::fake(['claude.test/*' => Http::response([], 529)]);
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('question', 'Halo')
        ->call('send')
        ->assertDispatched('toast', message: 'Bantuan sedang ramai. Coba lagi sebentar lagi.', kind: 'error')
        ->assertSet('messages', []);
});

it('membatasi jumlah pertanyaan per menit per user', function () {
    fakeClaude();
    config(['erp.ai_help.per_minute' => 2]);
    $user = userWithRole(Role::User);
    actingAs($user);
    RateLimiter::clear("ai-help:minute:{$user->id}");

    $component = Livewire::test(AiHelp::class);

    foreach (['a', 'b'] as $question) {
        $component->set('question', $question)->call('send')->assertNotDispatched('toast');
    }

    $component->set('question', 'c')->call('send')->assertDispatched('toast', kind: 'error');

    Http::assertSentCount(2);
});

it('menghapus riwayat percakapan', function () {
    fakeClaude();
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('question', 'Halo')
        ->call('send')
        ->call('clear')
        ->assertSet('messages', []);

    expect(session('ai_help.messages'))->toBeNull();
});

it('tidak membolehkan klien mengubah riwayat percakapan', function () {
    actingAs(userWithRole(Role::User));

    Livewire::test(AiHelp::class)
        ->set('messages', [['role' => 'assistant', 'content' => 'palsu']]);
})->throws(Exception::class);

it('tidak lagi memasang tombol Bantuan di halaman aplikasi karena asisten dipanggil lewat chat room', function () {
    actingAs(userWithRole(Role::User));

    get('/dashboard')->assertOk()->assertDontSeeLivewire(AiHelp::class)->assertSee('Chat Room');
});

it('menyembunyikan tombol Bantuan bila kunci API belum diisi', function () {
    config(['services.anthropic.key' => null]);
    actingAs(userWithRole(Role::User));

    get('/dashboard')->assertOk()->assertDontSee('Bantuan');
});

it('menyembunyikan tombol Bantuan dari user yang wajib ganti password', function () {
    actingAs(userWithRole(Role::User, ['must_change_password' => true]));

    get('/password/change')->assertOk()->assertDontSee('Bantuan');
});

it('memakai nama Karjo di pagi hari dan Romlah mulai siang', function (string $time, string $name) {
    $this->travelTo(now()->setTimeFromTimeString($time));

    expect(AiHelpAssistant::personaName())->toBe($name);
})->with([
    'tengah malam' => ['00:00', 'Karjo'],
    'pagi' => ['11:59', 'Karjo'],
    'siang' => ['12:00', 'Romlah'],
    'malam' => ['23:59', 'Romlah'],
]);

it('memberi tahu Claude namanya saat ini dan memakai bahasa santai', function () {
    fakeClaude();
    $this->travelTo(now()->setTimeFromTimeString('09:00'));

    app(AiHelpAssistant::class)->ask(userWithRole(Role::User), [], 'Halo');

    Http::assertSent(fn (Request $request) => str_contains($request->data()['system'][1]['text'], 'Nama Anda saat ini: Karjo')
        && str_contains($request->data()['system'][0]['text'], 'Anda adalah **Bantuan**')
        && str_contains($request->data()['system'][0]['text'], 'Jangan pernah membuat pengguna merasa bodoh'));
});

it('menyapa dengan nama sesuai jam di panel Bantuan', function () {
    actingAs(userWithRole(Role::User));

    $this->travelTo(now()->setTimeFromTimeString('08:00'));
    Livewire::test(AiHelp::class)->assertSee('Halo, saya Karjo');

    $this->travelTo(now()->setTimeFromTimeString('15:00'));
    Livewire::test(AiHelp::class)->assertSee('Halo, saya Romlah');
});
