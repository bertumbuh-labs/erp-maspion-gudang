<div class="relative flex min-h-dvh flex-col overflow-hidden bg-ingot md:justify-center">
    {{-- Piringan: potongan setengah lingkaran setinggi 160 px di HP, elemen besar di sisi kanan pada layar lebar --}}
    <div class="relative h-40 shrink-0 overflow-hidden md:pointer-events-none md:absolute md:inset-y-0 md:right-0 md:h-auto md:w-[68vw]">
        <x-aluminium-disc class="absolute top-0 left-1/2 h-80 w-80 max-w-none -translate-x-1/2 md:inset-auto md:top-1/2 md:left-[18%] md:h-[min(120vh,1100px)] md:w-[min(120vh,1100px)] md:-translate-y-1/2 md:translate-x-0" />
    </div>

    <main class="relative flex flex-1 items-start md:flex-none md:items-center md:pl-[max(24px,8vw)]">
        <section class="w-full border-t border-rule bg-sheet p-6 md:w-auth md:rounded-panel md:border" aria-labelledby="login-title">
            <x-brand size="lg" />

            {{-- Judul disembunyikan secara visual, tetap dibaca pembaca layar. --}}
            <h1 id="login-title" class="sr-only">Masuk ke ERP Logam Jawa</h1>

            <form wire:submit="login" class="mt-6 flex flex-col gap-4" novalidate>
                <x-input
                    label="Username"
                    name="username"
                    wire:model="username"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    autofocus
                    :error="$errors->first('username')"
                />

                <x-input
                    label="Password"
                    name="password"
                    type="password"
                    wire:model="password"
                    autocomplete="current-password"
                    :error="$errors->first('password')"
                />

                <label class="flex min-h-10 items-center gap-3 type-body">
                    <input type="checkbox" wire:model="remember" class="size-4 accent-anodize">
                    <span>Ingat saya selama 30 hari</span>
                </label>

                @if ($error !== '')
                    <p class="flex items-start gap-2 type-body font-semibold text-critical" role="alert">
                        <x-icon name="circle-alert" :size="20" class="shrink-0" />
                        <span>{{ $error }}</span>
                    </p>
                @endif

                <x-button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="login">
                    <span wire:loading.remove wire:target="login">Masuk</span>
                    <span wire:loading wire:target="login">Memeriksa…</span>
                </x-button>
            </form>

            <div x-data="pwaInstall" x-show="available" x-cloak class="mt-4 border-t border-rule pt-4">
                <x-button variant="secondary" class="w-full" x-on:click="install()">
                    <x-icon name="download" :size="20" />
                    <span>Pasang aplikasi</span>
                </x-button>
            </div>

            <p class="mt-6 type-small">Lupa password? Hubungi administrator.</p>
        </section>
    </main>
</div>
