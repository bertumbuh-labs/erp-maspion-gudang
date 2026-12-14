<?php

use App\Enums\Role;
use App\Jobs\AnswerChatQuestion;
use App\Livewire\ChatPanel;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Services\AiHelp\AiHelpAssistant;
use App\Services\Chat\ChatMessages;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    config([
        'services.anthropic.key' => 'kunci-uji',
        'services.anthropic.model' => 'model-uji',
        'services.anthropic.base_url' => 'https://claude.test',
    ]);
});

function fakeAssistant(string $text = 'Posting mengubah stok.'): void
{
    Http::fake(['claude.test/*' => Http::response(['content' => [['type' => 'text', 'text' => $text]]])]);
}

it('mengenali sebutan @bantuan dan @ai tanpa salah mengenali kata lain', function (string $body, bool $expected) {
    expect(app(ChatMessages::class)->mentionsAssistant($body))->toBe($expected);
})->with([
    ['@ai apa itu draft?', true],
    ['Tolong @Bantuan jelaskan', true],
    ['halo @AI', true],
    ['(@ai) bisa?', true],
    ['email saya a@ai.com', false],
    ['@airport ramai', false],
    ['@bantuanku', false],
    ['tanpa sebutan', false],
]);

it('membuang sebutan dari teks pertanyaan', function () {
    expect(app(ChatMessages::class)->questionText("@ai   apa itu\ndraft? @bantuan"))->toBe("apa itu\ndraft?");
});

it('menjawab di chat room sebagai asisten saat disebut dan terlihat oleh semua user', function () {
    fakeAssistant();
    $asker = userWithRole(Role::User, ['name' => 'Staff Gudang']);
    $other = userWithRole(Role::SuperUser);

    actingAs($asker);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->set('body', '@ai apa itu draft?')
        ->call('send')
        ->assertSee('@ai apa itu draft?')
        ->assertSee('Posting mengubah stok.')
        ->assertSee('Asisten');

    $question = ChatMessage::query()->where('asks_assistant', true)->sole();
    $reply = ChatMessage::query()->whereNotNull('assistant_name')->sole();

    expect($reply->user_id)->toBeNull()
        ->and($reply->reply_to_id)->toBe($question->id)
        ->and($reply->assistant_name)->toBeIn(['Karjo', 'Romlah'])
        ->and($reply->body)->toBe('Posting mengubah stok.');

    Http::assertSent(fn (Request $request) => $request->data()['messages'] === [['role' => 'user', 'content' => 'apa itu draft?']]
        && str_contains($request->data()['system'][1]['text'], 'Halaman yang sedang dibuka: Chat room'));

    actingAs($other);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->assertSee('Posting mengubah stok.')
        ->assertSee($reply->assistant_name);
});

it('tidak memanggil asisten untuk pesan biasa', function () {
    Queue::fake();
    Http::fake();
    actingAs(userWithRole(Role::User));

    Livewire::test(ChatPanel::class)->set('body', 'Truk sudah sampai')->call('send');

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    expect(ChatMessage::query()->sole()->asks_assistant)->toBeFalse();
});

it('hanya mengirim percakapan user itu sendiri ke asisten, bukan obrolan orang lain', function () {
    fakeAssistant('Jawaban kedua');
    $asker = userWithRole(Role::User);
    $other = userWithRole(Role::SuperUser);
    $chat = app(ChatMessages::class);
    $roomId = ChatRoom::general()->id;

    $chat->post($other, $roomId, 'rahasia gudang B');
    $first = $chat->post($asker, $roomId, '@ai pertanyaan pertama', true);
    $chat->postAssistantReply($first, 'Karjo', 'Jawaban pertama');
    $otherQuestion = $chat->post($other, $roomId, '@ai pertanyaan orang lain', true);
    $chat->postAssistantReply($otherQuestion, 'Karjo', 'Jawaban orang lain');

    actingAs($asker);
    Livewire::test(ChatPanel::class)->set('body', '@bantuan lanjutannya?')->call('send');

    Http::assertSent(function (Request $request) {
        $messages = $request->data()['messages'];

        return array_column($messages, 'role') === ['user', 'assistant', 'user']
            && $messages[0]['content'] === 'pertanyaan pertama'
            && $messages[1]['content'] === 'Jawaban pertama'
            && $messages[2]['content'] === 'lanjutannya?'
            && ! str_contains(json_encode($messages), 'rahasia')
            && ! str_contains(json_encode($messages), 'orang lain');
    });
});

it('menampilkan "sedang mengetik" selama pertanyaan belum dijawab', function () {
    $asker = userWithRole(Role::User);
    $question = app(ChatMessages::class)->post($asker, ChatRoom::general()->id, '@ai halo', true);

    actingAs($asker);
    $component = Livewire::test(ChatPanel::class)->call('setOpen', true)->assertSee('sedang mengetik');

    app(ChatMessages::class)->postAssistantReply($question, 'Karjo', 'Halo juga');

    $component->call('refresh')->assertDontSee('sedang mengetik')->assertSee('Halo juga');
});

it('tidak lagi menunggu pertanyaan yang sudah lewat batas waktu', function () {
    $asker = userWithRole(Role::User);
    ChatMessage::factory()->create(['user_id' => $asker->id, 'asks_assistant' => true, 'created_at' => now()->subMinutes(10)]);

    expect(app(ChatMessages::class)->assistantIsAnswering(ChatRoom::general()->id))->toBeFalse();
});

it('menampilkan pesan Claude yang gagal sebagai balasan asisten tanpa membocorkan detail', function () {
    Http::fake(['claude.test/*' => Http::response(['error' => ['type' => 'overloaded_error', 'message' => 'rahasia']], 529)]);
    actingAs(userWithRole(Role::User));

    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->set('body', '@ai halo')
        ->call('send')
        ->assertSee('Bantuan sedang ramai')
        ->assertDontSee('rahasia');
});

it('memberi balasan darurat bila job gagal tak terduga', function () {
    $asker = userWithRole(Role::User);
    $question = app(ChatMessages::class)->post($asker, ChatRoom::general()->id, '@ai halo', true);

    (new AnswerChatQuestion($question->id))->failed(new RuntimeException('boom'));

    expect(ChatMessage::query()->whereNotNull('assistant_name')->sole()->body)->toContain('gagal menjawab');
});

it('tidak menjawab dua kali untuk pertanyaan yang sama', function () {
    fakeAssistant();
    $asker = userWithRole(Role::User);
    $question = app(ChatMessages::class)->post($asker, ChatRoom::general()->id, '@ai halo', true);

    dispatch_sync(new AnswerChatQuestion($question->id));
    dispatch_sync(new AnswerChatQuestion($question->id));

    expect(ChatMessage::query()->whereNotNull('assistant_name')->count())->toBe(1);
});

it('tetap mengirim pesan tapi tidak menjawab bila kunci API belum diisi', function () {
    config(['services.anthropic.key' => null]);
    Http::fake();
    actingAs(userWithRole(Role::User));

    Livewire::test(ChatPanel::class)
        ->set('body', '@ai halo')
        ->call('send')
        ->assertDispatched('toast', message: 'Bantuan belum diaktifkan. Hubungi administrator.', kind: 'error');

    Http::assertNothingSent();
    expect(ChatMessage::query()->sole()->asks_assistant)->toBeFalse();
});

it('memakai batas pertanyaan yang sama dengan jendela Bantuan', function () {
    fakeAssistant();
    config(['erp.ai_help.per_minute' => 1]);
    $user = userWithRole(Role::User);
    actingAs($user);

    Livewire::test(ChatPanel::class)
        ->set('body', '@ai satu')->call('send')
        ->set('body', '@ai dua')->call('send')
        ->assertDispatched('toast', message: 'Terlalu cepat. Tunggu sebentar lalu tanya lagi.', kind: 'error');

    expect(ChatMessage::query()->whereNotNull('assistant_name')->count())->toBe(1)
        ->and(ChatMessage::query()->where('user_id', $user->id)->count())->toBe(2);

    RateLimiter::clear("ai-help:minute:{$user->id}");
});

it('menghitung balasan asisten sebagai pesan belum dibaca', function () {
    $me = userWithRole(Role::User);
    $chat = app(ChatMessages::class);
    $roomId = ChatRoom::general()->id;

    actingAs($me);
    $component = Livewire::test(ChatPanel::class);

    $question = $chat->post($me, $roomId, '@ai halo', true);
    $chat->postAssistantReply($question, 'Karjo', 'Halo juga');

    $component->call('refresh')->assertSeeHtml('Belum dibaca: </span>1');
});

it('menjawab tetap bisa dilihat di tab Tersimpan dengan nama asisten', function () {
    $me = userWithRole(Role::User);
    $reply = ChatMessage::factory()->fromAssistant('Romlah')->create(['body' => 'Rumus berat circle']);
    $me->savedChatMessages()->attach($reply->id);

    actingAs($me);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->call('showTab', 'tersimpan')
        ->assertSee('Rumus berat circle')
        ->assertSee('Romlah');
});

it('masih menjawab lewat jendela Bantuan dengan batas yang sama', function () {
    expect(app(AiHelpAssistant::class)->throttle(1))->toBeNull();
    RateLimiter::clear('ai-help:minute:1');
    RateLimiter::clear('ai-help:day:1');
});
