<?php

use App\Enums\Role;
use App\Livewire\Transaksi\IssueForm;
use App\Livewire\Transaksi\PurchaseOrderForm;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    actingAs(userWithRole(Role::User));
});

it('tidak error saat seluruh daftar baris diganti sekaligus', function (string $form) {
    $page = Livewire::test($form);
    $first = $page->get('lines.0');

    $page->set('lines', [array_merge($first, ['pieces' => '25'])])
        ->assertHasNoErrors()
        ->assertSet('lines.0.pieces', '25')
        ->assertSet('lines.0._key', $first['_key']);
})->with([
    'pemakaian' => [IssueForm::class],
    'order' => [PurchaseOrderForm::class],
]);

it('melengkapi kolom dan _key yang hilang pada baris yang dikirim', function () {
    $page = Livewire::test(IssueForm::class);
    $blank = $page->get('lines.0');

    $page->set('lines', [['pieces' => '7'], 'bukan baris'])
        ->assertCount('lines', 1)
        ->assertSet('lines.0.pieces', '7');

    expect($page->get('lines.0._key'))->toBeString()->not->toBeEmpty()
        ->and(array_keys($page->get('lines.0')))->toEqualCanonicalizing(array_keys($blank));
});

it('menyisakan satu baris kosong bila daftar baris dikosongkan', function () {
    Livewire::test(IssueForm::class)
        ->set('lines', [])
        ->assertCount('lines', 1)
        ->assertHasNoErrors();
});

it('tetap menangani perubahan satu kolom seperti biasa', function () {
    Livewire::test(IssueForm::class)
        ->set('lines.0.pieces', '12')
        ->assertSet('lines.0.pieces', '12');
});
