<div class="mx-auto max-w-auth">
    <header class="mb-6">
        <h1 class="type-page-title">Ganti password</h1>
    </header>

    <x-panel>
        @if ($forced)
            <p class="mb-4 flex items-start gap-2 type-body" role="status">
                <x-icon name="info" :size="20" class="shrink-0 text-anodize" />
                <span>Anda harus mengganti password sebelum memakai aplikasi.</span>
            </p>
        @endif

        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-required-note />

            <x-input
                label="Password saat ini"
                name="current_password"
                required
                type="password"
                wire:model="current_password"
                autocomplete="current-password"
                autofocus
                :error="$errors->first('current_password')"
            />

            <x-input
                label="Password baru"
                name="new_password"
                required
                type="password"
                wire:model="new_password"
                autocomplete="new-password"
                hint="Minimal {{ config('erp.password.min_length') }} karakter, kombinasi huruf dan angka."
                :error="$errors->first('new_password')"
            />

            <x-input
                label="Ulangi password baru"
                name="new_password_confirmation"
                required
                type="password"
                wire:model="new_password_confirmation"
                autocomplete="new-password"
                :error="$errors->first('new_password_confirmation')"
            />

            <x-button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Simpan password</span>
                <span wire:loading wire:target="save">Menyimpan…</span>
            </x-button>
        </form>
    </x-panel>
</div>
