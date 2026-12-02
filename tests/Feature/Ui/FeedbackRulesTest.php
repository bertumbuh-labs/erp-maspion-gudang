<?php

use Illuminate\Support\Facades\Blade;

/*
 * Aturan baku (docs 02 bagian 7): konfirmasi memakai SweetAlert2 lewat <x-button confirm="...">,
 * pemberitahuan memakai toast. Dialog bawaan browser dan wire:confirm dilarang.
 */

it('tidak memakai dialog bawaan browser atau wire:confirm di view dan JavaScript', function () {
    $files = collect([
        ...glob(resource_path('views/**/*.blade.php')) ?: [],
        ...glob(resource_path('views/*/*/*.blade.php')) ?: [],
        ...glob(resource_path('views/*/*.blade.php')) ?: [],
        ...glob(resource_path('js/*.js')) ?: [],
        ...glob(resource_path('js/*/*.js')) ?: [],
    ])->unique();

    expect($files)->not->toBeEmpty();

    $violations = $files->filter(function (string $file) {
        $code = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
        $code = preg_replace('#\{\{--.*?--\}\}#s', '', $code);
        $code = preg_replace('#^\s*//.*$#m', '', $code);

        return preg_match('/wire:confirm|(?<![\w.])(window\.)?(confirm|alert|prompt)\s*\(/', $code) === 1;
    })->map(fn (string $file) => str_replace(base_path().'/', '', $file))->values()->all();

    expect($violations)->toBe([]);
});

it('menghasilkan atribut konfirmasi SweetAlert2 dari x-button', function () {
    $html = Blade::render('<x-button confirm="Hapus data?" confirm-title="Hapus" confirm-label="Hapus" confirm-danger wire:click="delete(1)">Hapus</x-button>');

    expect($html)
        ->toContain('data-confirm="Hapus data?"')
        ->toContain('data-confirm-title="Hapus"')
        ->toContain('data-confirm-label="Hapus"')
        ->toContain('data-confirm-danger="1"');
});

it('tidak menambah atribut konfirmasi bila tidak diminta', function () {
    expect(Blade::render('<x-button>Simpan</x-button>'))->not->toContain('data-confirm');
});
