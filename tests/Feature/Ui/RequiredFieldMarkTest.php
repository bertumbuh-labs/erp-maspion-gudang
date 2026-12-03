<?php

use App\Enums\Role;
use App\Livewire\Admin\Users;
use App\Livewire\Master\Materials;
use App\Livewire\Master\Warehouses;
use App\Livewire\Transaksi\AdjustmentForm;
use App\Livewire\Transaksi\ReceiptForm;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/** HTML tanpa komentar penanda Livewire supaya mudah dicocokkan. */
function plainHtml(string $html): string
{
    return preg_replace('/<!--.*?-->/s', '', $html);
}

/** Isi label (teks sampai </label>) terakhir dengan nama tampil itu, atau null. Form ada di bawah filter, jadi yang terakhir. */
function labelHtml(string $html, string $text): ?string
{
    preg_match_all('/<label[^>]*>\s*'.preg_quote($text, '/').'(.*?)<\/label>/s', $html, $matches);

    return $matches[1] === [] ? null : end($matches[1]);
}

it('mengenali aturan yang membuat isian wajib', function () {
    expect(FieldRules::isRequired(['required', 'string']))->toBeTrue()
        ->and(FieldRules::isRequired('required|string'))->toBeTrue()
        ->and(FieldRules::isRequired(['nullable', 'string']))->toBeFalse()
        ->and(FieldRules::isRequired(['required_if:type,reclass']))->toBeFalse()
        ->and(FieldRules::isRequired(fn () => ['required']))->toBeFalse()
        ->and(FieldRules::isRequired(null))->toBeFalse();
});

it('memberi bintang merah dan aria-required pada input dan select wajib saja', function () {
    $required = Blade::render('<x-input label="Nama" name="nama" required />');
    $optional = Blade::render('<x-input label="Catatan" name="catatan" />');
    $select = Blade::render('<x-select label="Level" name="level" required><option>A</option></x-select>');

    expect($required)->toContain('text-critical')->toContain('(wajib diisi)')->toContain('aria-required="true"')
        ->and($optional)->not->toContain('(wajib diisi)')->not->toContain('aria-required')
        ->and($select)->toContain('(wajib diisi)')->toContain('aria-required="true"');
});

it('menandai isian wajib di dialog master data sesuai aturan validasinya', function () {
    actingAs(userWithRole(Role::SuperUser));

    $html = Livewire::test(Warehouses::class)->call('create')->html();

    expect($html)->toContain('wajib diisi.')
        ->and(labelHtml($html, 'Kode'))->toContain('(wajib diisi)')
        ->and(labelHtml($html, 'Nama'))->toContain('(wajib diisi)')
        ->and(labelHtml($html, 'Lokasi'))->not->toContain('(wajib diisi)')
        ->and(labelHtml($html, 'Catatan'))->not->toContain('(wajib diisi)');
});

it('menandai isian wajib di form bahan dan form user', function () {
    actingAs(administrator());

    $materials = Livewire::test(Materials::class)->call('create')->html();

    expect(labelHtml($materials, 'Alloy'))->toContain('(wajib diisi)')
        ->and(labelHtml($materials, 'Tebal (mm)'))->toContain('(wajib diisi)')
        ->and(labelHtml($materials, 'Jenis cor (opsional)'))->not->toContain('(wajib diisi)')
        ->and(labelHtml($materials, 'Kode lama gudang (opsional)'))->not->toContain('(wajib diisi)');

    $users = Livewire::test(Users::class)->call('create')->html();

    expect(labelHtml($users, 'Nama lengkap'))->toContain('(wajib diisi)')
        ->and(labelHtml($users, 'Username'))->toContain('(wajib diisi)')
        ->and(labelHtml($users, 'Email (opsional)'))->not->toContain('(wajib diisi)')
        ->and(labelHtml($users, 'Gudang'))->not->toContain('(wajib diisi)');
});

it('menandai isian wajib di form dokumen, termasuk judul kolom baris', function () {
    actingAs(userWithRole(Role::User));

    $html = plainHtml(Livewire::test(ReceiptForm::class)->html());

    expect($html)->toContain('wajib diisi.')
        ->and(labelHtml($html, 'Tanggal'))->toContain('(wajib diisi)')
        ->and(labelHtml($html, 'Catatan'))->not->toContain('(wajib diisi)')
        ->and($html)->toMatch('/<th scope="col"[^>]*>\s*Bahan\s*<span[^>]*>\*<\/span>/')
        ->and($html)->not->toMatch('/<th scope="col"[^>]*>\s*Catatan kualitas\s*<span/');
});

it('mengikuti aturan yang berubah menurut isian lain pada form dokumen', function () {
    actingAs(userWithRole(Role::User));

    $page = Livewire::test(AdjustmentForm::class);

    $reasonMarked = '/<th scope="col"[^>]*>\s*Alasan\s*<span[^>]*>\*<\/span>/';

    expect(labelHtml($page->html(), 'Jenis'))->toContain('(wajib diisi)')
        ->and(plainHtml($page->html()))->not->toMatch($reasonMarked);

    $page->set('header.type', 'correction');

    expect(plainHtml($page->html()))->toMatch($reasonMarked);
});
