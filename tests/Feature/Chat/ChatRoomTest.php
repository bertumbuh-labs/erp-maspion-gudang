<?php

use App\Enums\Role;
use App\Livewire\AiHelp;
use App\Livewire\ChatPanel;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Services\Chat\ChatMessages;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

it('menampilkan tombol Chat di halaman untuk user yang sudah masuk', function () {
    actingAs(userWithRole(Role::User));

    get(route('dashboard'))->assertOk()->assertSeeLivewire(ChatPanel::class);
});

it('menampilkan tombol Chat Room dan tidak lagi memasang jendela Bantuan', function () {
    config(['services.anthropic.key' => 'kunci-uji']);
    actingAs(userWithRole(Role::User));

    get(route('dashboard'))
        ->assertOk()
        ->assertSee('Chat Room')
        ->assertDontSeeLivewire(AiHelp::class);
});

it('tidak menampilkan Chat bagi user yang belum ganti password', function () {
    actingAs(userWithRole(Role::User, ['must_change_password' => true]));

    get(route('password.change'))->assertOk()->assertDontSeeLivewire(ChatPanel::class);
});

it('mengirim pesan yang terlihat oleh user lain di room yang sama', function () {
    $sender = userWithRole(Role::User, ['name' => 'Staff Gudang']);
    $reader = userWithRole(Role::SuperUser);

    actingAs($sender);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->set('body', '  Truk sudah sampai.  ')
        ->call('send')
        ->assertSet('body', '')
        ->assertSee('Truk sudah sampai.');

    expect(ChatMessage::query()->sole()->body)->toBe('Truk sudah sampai.');

    actingAs($reader);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->assertSee('Staff Gudang')
        ->assertSee('Truk sudah sampai.');
});

it('menolak pesan kosong, terlalu panjang, dan terlalu sering', function () {
    actingAs(userWithRole(Role::User));
    config(['erp.chat.max_message_length' => 10, 'erp.chat.per_minute' => 2]);

    Livewire::test(ChatPanel::class)
        ->set('body', '   ')
        ->call('send')
        ->set('body', str_repeat('a', 11))
        ->call('send')
        ->assertDispatched('toast', message: 'Pesan terlalu panjang. Maksimal 10 karakter.', kind: 'error')
        ->set('body', 'satu')->call('send')
        ->set('body', 'dua')->call('send')
        ->set('body', 'tiga')->call('send')
        ->assertDispatched('toast', message: 'Terlalu cepat. Tunggu sebentar lalu kirim lagi.', kind: 'error');

    expect(ChatMessage::query()->count())->toBe(2);
});

it('menghitung pesan belum dibaca dan menandai terbaca saat panel dibuka', function () {
    $me = userWithRole(Role::User);
    $other = userWithRole(Role::SuperUser);

    actingAs($me);
    $component = Livewire::test(ChatPanel::class)->assertDontSee('Belum dibaca');

    $chat = app(ChatMessages::class);
    $roomId = ChatRoom::general()->id;
    $chat->post($other, $roomId, 'satu');
    $chat->post($other, $roomId, 'dua');
    $chat->post($me, $roomId, 'milik saya');

    $component->call('refresh')->assertSeeHtml('Belum dibaca: </span>2');

    $component->call('setOpen', true)->assertDontSee('Belum dibaca');
    $component->call('setOpen', false)->call('refresh')->assertDontSee('Belum dibaca');

    expect((int) DB::table('chat_reads')->where('user_id', $me->id)->value('last_read_message_id'))
        ->toBe(ChatMessage::query()->max('id'));
});

it('user baru tidak punya pesan belum dibaca dari riwayat sebelum ia bergabung', function () {
    ChatMessage::factory()->count(3)->create();

    actingAs(userWithRole(Role::User));

    Livewire::test(ChatPanel::class)->assertDontSee('Belum dibaca');
});

it('tidak merender ulang saat polling bila belum ada pesan baru, lalu merender saat ada', function () {
    $other = userWithRole(Role::SuperUser);
    actingAs(userWithRole(Role::User));

    $component = Livewire::test(ChatPanel::class)->call('setOpen', true)->call('refresh');

    expect($component->effects['html'] ?? null)->toBeNull();

    app(ChatMessages::class)->post($other, ChatRoom::general()->id, 'pesan baru');

    $component->call('refresh')->assertSee('pesan baru');
});

it('menyimpan pesan secara pribadi dan tidak terlihat oleh user lain', function () {
    $me = userWithRole(Role::User);
    $other = userWithRole(Role::SuperUser);
    $message = ChatMessage::factory()->create(['user_id' => $other->id, 'body' => 'Nomor PO penting']);

    actingAs($me);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->call('toggleSaved', $message->id)
        ->call('showTab', 'tersimpan')
        ->assertSee('Nomor PO penting')
        ->assertSeeHtml('aria-pressed="true"');

    expect($me->savedChatMessages()->count())->toBe(1)
        ->and($other->savedChatMessages()->count())->toBe(0);

    actingAs($other);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->assertSeeHtml('aria-pressed="false"')
        ->assertDontSeeHtml('aria-pressed="true"')
        ->call('showTab', 'tersimpan')
        ->assertSee('Belum ada pesan tersimpan');
});

it('melepas simpan bila pesan yang sama ditekan lagi', function () {
    $me = userWithRole(Role::User);
    $message = ChatMessage::factory()->create();

    actingAs($me);
    Livewire::test(ChatPanel::class)->call('toggleSaved', $message->id)->call('toggleSaved', $message->id);

    expect($me->savedChatMessages()->count())->toBe(0);
});

it('memberi tahu bila pesan yang mau disimpan sudah dihapus', function () {
    actingAs(userWithRole(Role::User));

    Livewire::test(ChatPanel::class)
        ->call('toggleSaved', 999999)
        ->assertDispatched('toast', message: 'Pesan itu sudah dihapus.', kind: 'error');
});

it('tetap menampilkan pesan tersimpan yang lebih lama dari batas riwayat di tab Tersimpan', function () {
    $me = userWithRole(Role::User);
    $saved = ChatMessage::factory()->oldDays(30)->create(['body' => 'Pesan lawas yang disimpan']);
    $me->savedChatMessages()->attach($saved->id);
    config(['erp.chat.history_limit' => 2]);
    ChatMessage::factory()->count(3)->create();

    actingAs($me);
    Livewire::test(ChatPanel::class)
        ->call('setOpen', true)
        ->assertDontSee('Pesan lawas yang disimpan')
        ->call('showTab', 'tersimpan')
        ->assertSee('Pesan lawas yang disimpan');
});

it('menghapus pesan lebih dari 7 hari kecuali yang disimpan seseorang', function () {
    $saver = userWithRole(Role::User);
    $oldUnsaved = ChatMessage::factory()->oldDays(8)->create();
    $oldSaved = ChatMessage::factory()->oldDays(30)->create();
    $recent = ChatMessage::factory()->oldDays(6)->create();
    $saver->savedChatMessages()->attach($oldSaved->id);

    artisan('chat:prune')->expectsOutput('1 pesan chat dihapus.')->assertSuccessful();

    expect(ChatMessage::query()->pluck('id')->all())
        ->toEqualCanonicalizing([$oldSaved->id, $recent->id])
        ->and(ChatMessage::query()->whereKey($oldUnsaved->id)->exists())->toBeFalse();
});

it('menghapus pesan lama setelah penandanya dilepas', function () {
    $saver = userWithRole(Role::User);
    $old = ChatMessage::factory()->oldDays(30)->create();
    $saver->savedChatMessages()->attach($old->id);

    app(ChatMessages::class)->prune();
    expect(ChatMessage::query()->count())->toBe(1);

    $saver->savedChatMessages()->detach($old->id);
    app(ChatMessages::class)->prune();

    expect(ChatMessage::query()->count())->toBe(0);
});

it('mendaftarkan pembersihan chat di scheduler harian', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command, 'chat:prune'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('30 2 * * *');
});

it('hanya punya satu room umum yang dipakai semua user', function () {
    expect(ChatRoom::general()->id)->toBe(ChatRoom::general()->id)
        ->and(ChatRoom::query()->count())->toBe(1);
});
