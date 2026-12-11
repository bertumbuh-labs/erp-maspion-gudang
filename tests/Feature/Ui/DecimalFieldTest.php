<?php

use App\Enums\Role;
use App\Livewire\Transaksi\AdjustmentForm;
use App\Livewire\Transaksi\ReceiptForm;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/** HTML tanpa komentar penanda Livewire supaya mudah dicocokkan. */
function decimalHtml(string $html): string
{
    return preg_replace('/<!--.*?-->/s', '', $html);
}

it('menyiapkan kolom angka berformat Indonesia dengan wire:model di pembungkus', function () {
    $html = Blade::render('<x-decimal-field id="f-berat" wire:model.blur="berat" class="h-10" />');

    expect($html)
        ->toContain('x-modelable="value"')
        ->toContain('wire:model.blur="berat"')
        ->toContain('type="text"')
        ->toContain('inputmode="decimal"')
        ->not->toContain('type="number"');

    // wire:model hanya di pembungkus, bukan di kolom yang terlihat
    expect(substr_count($html, 'wire:model'))->toBe(1);
});

it('menurunkan jumlah desimal dari step', function (?string $step, int $decimals, string $inputmode) {
    $html = Blade::render('<x-decimal-field :step="$step" wire:model="x" />', ['step' => $step]);

    expect($html)->toMatch('/(&quot;|\\\\u0022)decimals(&quot;|\\\\u0022):'.$decimals.'\b/')
        ->and($html)->toContain('inputmode="'.$inputmode.'"')
        ->and($html)->not->toContain('step=');
})->with([
    'tanpa step' => [null, 6, 'decimal'],
    'any' => ['any', 6, 'decimal'],
    'bilangan bulat' => ['1', 0, 'numeric'],
    '2 desimal' => ['0.01', 2, 'decimal'],
    '4 desimal' => ['0.0001', 4, 'decimal'],
]);

it('menolak nilai negatif bila min sudah 0 atau lebih', function () {
    $nonNegative = Blade::render('<x-decimal-field min="0" wire:model="x" />');
    $signed = Blade::render('<x-decimal-field wire:model="x" />');

    expect($nonNegative)->toMatch('/(&quot;|\\\\u0022)negative(&quot;|\\\\u0022):false/')
        ->and($signed)->toMatch('/(&quot;|\\\\u0022)negative(&quot;|\\\\u0022):true/');
});

it('memakai kolom angka berformat Indonesia di x-input bertipe number, kecuali diminta native', function () {
    $decimal = Blade::render('<x-input label="Buffer" name="buffer" type="number" step="any" wire:model="buffer" />');
    $native = Blade::render('<x-input label="ID" name="id" type="number" native wire:model="id" />');
    $text = Blade::render('<x-input label="Nama" name="nama" wire:model="nama" />');

    expect($decimal)->toContain('x-modelable="value"')->not->toContain('type="number"')
        ->and($native)->toContain('type="number"')->not->toContain('x-modelable')
        ->and($text)->toContain('type="text"')->not->toContain('x-modelable');
});

it('memakai kolom angka berformat Indonesia di form transaksi tanpa mengubah nilai yang disimpan', function () {
    actingAs(userWithRole(Role::SuperUser));

    $html = decimalHtml(Livewire::test(ReceiptForm::class)->html());

    expect($html)->toContain('x-modelable="value"')
        ->and($html)->not->toContain('type="number"');

    // Nilai di server tetap angka polos berformat titik desimal.
    Livewire::test(AdjustmentForm::class)
        ->set('header.counted_kg', '1245.5')
        ->assertSet('header.counted_kg', '1245.5');
});

it('menampilkan Catatan di header form transaksi pada satu baris penuh', function () {
    actingAs(userWithRole(Role::SuperUser));

    $html = decimalHtml(Livewire::test(ReceiptForm::class)->html());

    expect($html)->toMatch('/<div class="sm:col-span-2 lg:col-span-3">\s*<label[^>]*>\s*Catatan\b/');
});
