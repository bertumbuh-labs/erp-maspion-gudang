@php
    $user = auth()->user();
    $impersonating = \App\Services\Impersonation::isActive();
    $impersonator = $impersonating ? app(\App\Services\Impersonation::class)->impersonator() : null;
    // Administrator yang menyamar tidak ikut terkunci oleh kewajiban ganti password milik user itu.
    $locked = $user?->must_change_password && ! $impersonating;
    $unreadNotifications = $locked || ! $user ? 0 : \App\Models\AppNotification::query()
        ->whereNull('read_at')
        ->where(fn ($query) => $query->where('user_id', $user->id)->orWhereIn('role', $user->getRoleNames()->all()))
        ->count();
    $items = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
        ['label' => 'Stok', 'route' => 'trx.stock', 'active' => 'trx.stock', 'keywords' => 'saldo persediaan runway'],
        ['label' => 'Kartu stok', 'route' => 'trx.stock-card', 'active' => 'trx.stock-card', 'keywords' => 'mutasi riwayat gerakan'],
        ['label' => 'Order (PO)', 'route' => 'trx.orders.index', 'active' => 'trx.orders.*', 'keywords' => 'purchase order pesanan kontrak'],
        ['label' => 'Kiriman', 'route' => 'trx.shipments.index', 'active' => 'trx.shipments.*', 'keywords' => 'shipment impor packing list'],
        ['label' => 'Penerimaan', 'route' => 'trx.receipts.index', 'active' => 'trx.receipts.*', 'keywords' => 'terima barang masuk gr'],
        ['label' => 'Pemakaian', 'route' => 'trx.issues.index', 'active' => 'trx.issues.*', 'keywords' => 'keluar produksi issue'],
        ['label' => 'Retur produksi', 'route' => 'trx.returns.index', 'active' => 'trx.returns.*', 'keywords' => 'kembali dari produksi'],
        ['label' => 'Transfer', 'route' => 'trx.transfers.index', 'active' => 'trx.transfers.*', 'keywords' => 'pindah antar gudang'],
        ['label' => 'Konversi bahan', 'route' => 'trx.conversions.index', 'active' => 'trx.conversions.*', 'keywords' => 'plong potong afalan scrap'],
        ['label' => 'Opname & koreksi', 'route' => 'trx.adjustments.index', 'active' => 'trx.adjustments.*', 'keywords' => 'penyesuaian saldo awal reject adjustment'],
        ['label' => 'Master data', 'route' => 'master.index', 'active' => 'master.*', 'keywords' => 'bahan supplier gudang divisi mesin alloy temper produk kelompok'],
    ];
    $linkBase = 'flex h-10 items-center border-l-[3px] px-4 type-body';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}ERP Logam Jawa</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" href="{{ asset('favicon-96x96.png') }}" sizes="96x96">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1f4f86">
    {{-- Zoom tampilan pilihan user dipasang sebelum halaman digambar supaya tidak berkedip. --}}
    <script>
        try {
            var pageZoom = parseInt(localStorage.getItem('erp.zoom'), 10);

            if (pageZoom >= 50 && pageZoom <= 200 && pageZoom !== 100) {
                document.documentElement.style.zoom = pageZoom / 100;
                document.documentElement.style.setProperty('--page-zoom', pageZoom / 100);
            }
        } catch (error) {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-ingot text-graphite antialiased" x-data="{ nav: false }" x-on:keydown.escape.window="nav = false">
    {{-- Bilah atas untuk layar kecil --}}
    <div class="flex h-14 items-center gap-3 border-b border-rule bg-sheet px-4 lg:hidden">
        @unless ($locked)
            <button type="button" class="-ml-2 flex size-10 items-center justify-center rounded-control" x-on:click="nav = true" aria-label="Buka menu" x-bind:aria-expanded="nav.toString()" aria-controls="sidebar">
                <x-icon name="menu" :size="20" />
            </button>
        @endunless
        <x-brand />
    </div>

    <div x-show="nav" x-cloak class="fixed inset-0 z-30 bg-graphite/40 lg:hidden" x-on:click="nav = false" aria-hidden="true"></div>

    <aside
        id="sidebar"
        class="fixed inset-y-0 left-0 z-40 flex w-sidebar flex-col border-r border-rule bg-sheet transition-transform max-lg:invisible max-lg:-translate-x-full"
        x-bind:class="{ 'max-lg:visible!': nav, 'max-lg:translate-x-0!': nav }"
        x-data="{
            query: '',
            noResult: false,
            matches(text) {
                const term = this.query.trim().toLowerCase();
                return term === '' || text.toLowerCase().includes(term);
            },
        }"
        x-effect="query; $nextTick(() => noResult = query.trim() !== '' && Array.from($refs.menuNav.querySelectorAll('li')).every((item) => item.style.display === 'none'))"
        aria-label="Menu utama"
    >
        <div class="flex h-14 items-center justify-between px-4">
            <x-brand />
            <button type="button" class="-mr-2 flex size-10 items-center justify-center rounded-control lg:hidden" x-on:click="nav = false" aria-label="Tutup menu">
                <x-icon name="x" :size="20" />
            </button>
        </div>

        @unless ($locked)
            <div class="shrink-0 border-b border-rule px-4 pb-3">
                <label for="menu-search" class="sr-only">Cari menu</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-mill"><x-icon name="search" /></span>
                    <input
                        id="menu-search"
                        type="search"
                        x-ref="menuSearch"
                        x-model="query"
                        placeholder="Cari menu"
                        autocomplete="off"
                        class="h-10 w-full rounded-control border border-rule bg-sheet pr-3 pl-9 type-body text-graphite"
                        x-on:keydown.escape.stop="query = ''"
                        x-on:keydown.enter.prevent="$refs.menuNav.querySelector('li:not([style*=\'display: none\']) a')?.click()"
                    >
                </div>
            </div>
        @endunless

        <nav x-ref="menuNav" class="flex-1 overflow-y-auto pt-2">
            @unless ($locked)
                <p x-show="noResult" x-cloak class="px-4 py-2 type-small text-mill">Menu tidak ditemukan.</p>
                <ul>
                    @foreach ($items as $item)
                        <li x-show="matches(@js($item['label'].' '.($item['keywords'] ?? '')))">
                            @if ($item['route'])
                                @php $active = request()->routeIs($item['active']); @endphp
                                <a
                                    href="{{ route($item['route']) }}"
                                    @if ($active) aria-current="page" @endif
                                    @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => $active, 'border-transparent' => ! $active])
                                >{{ $item['label'] }}</a>
                            @else
                                {{-- Modul belum dibuat pada phase 1 --}}
                                <span class="{{ $linkBase }} cursor-not-allowed border-transparent text-mill" aria-disabled="true">{{ $item['label'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div x-show="query.trim() === ''" class="mx-4 my-2 border-t border-rule"></div>
                <ul>
                    @can('period.close')
                        <li x-show="matches('kunci periode tutup bulan')">
                            <a
                                href="{{ route('trx.periods') }}"
                                @if (request()->routeIs('trx.periods')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('trx.periods'), 'border-transparent' => ! request()->routeIs('trx.periods')])
                            >Kunci periode</a>
                        </li>
                    @endcan
                    <li x-show="matches('notifikasi pemberitahuan')">
                        <a
                            href="{{ route('trx.notifications') }}"
                            @if (request()->routeIs('trx.notifications')) aria-current="page" @endif
                            @class([$linkBase, 'justify-between', 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('trx.notifications'), 'border-transparent' => ! request()->routeIs('trx.notifications')])
                        >
                            Notifikasi
                            @if ($unreadNotifications > 0)
                                <span class="type-small font-semibold text-critical">{{ $unreadNotifications }} baru</span>
                            @endif
                        </a>
                    </li>
                    @can('user.manage')
                        <li x-show="matches('kelola user pengguna akun')">
                            <a
                                href="{{ route('admin.users') }}"
                                @if (request()->routeIs('admin.users')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.users'), 'border-transparent' => ! request()->routeIs('admin.users')])
                            >Kelola user</a>
                        </li>
                    @endcan
                    @can('audit.view')
                        <li x-show="matches('log audit riwayat perubahan')">
                            <a
                                href="{{ route('admin.audit') }}"
                                @if (request()->routeIs('admin.audit')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.audit'), 'border-transparent' => ! request()->routeIs('admin.audit')])
                            >Log audit</a>
                        </li>
                    @endcan
                    @if (\App\Services\EditLocks::canManage(auth()->user()))
                        <li x-show="matches('kunci edit sedang diedit dokumen')">
                            <a
                                href="{{ route('admin.edit-locks') }}"
                                @if (request()->routeIs('admin.edit-locks')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.edit-locks'), 'border-transparent' => ! request()->routeIs('admin.edit-locks')])
                            >Kunci edit</a>
                        </li>
                    @endif
                    @can('settings.manage')
                        <li x-show="matches('pengaturan setting kop dokumen perusahaan')">
                            <a
                                href="{{ route('admin.settings') }}"
                                @if (request()->routeIs('admin.settings')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.settings'), 'border-transparent' => ! request()->routeIs('admin.settings')])
                            >Pengaturan</a>
                        </li>
                    @endcan
                    @can('mcp.manage')
                        <li x-show="matches('akses claude mcp konektor')">
                            <a
                                href="{{ route('admin.claude') }}"
                                @if (request()->routeIs('admin.claude')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.claude'), 'border-transparent' => ! request()->routeIs('admin.claude')])
                            >Akses Claude</a>
                        </li>
                    @endcan
                </ul>
            @endunless
        </nav>

        <div class="border-t border-rule p-4">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="truncate type-body font-semibold">{{ $user?->name }}</p>
                    <p class="truncate type-small">{{ $user?->roleLabel() }}</p>
                </div>
                <div class="-mr-2 flex shrink-0 items-center">
                    @unless ($locked || $impersonating)
                        <a
                            href="{{ route('password.change') }}"
                            title="Ganti password"
                            aria-label="Ganti password"
                            @if (request()->routeIs('password.change')) aria-current="page" @endif
                            class="flex size-10 items-center justify-center rounded-control text-mill"
                        >
                            <x-icon name="cog" :size="20" />
                        </a>
                    @endunless

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            title="Keluar"
                            aria-label="Keluar"
                            class="flex size-10 items-center justify-center rounded-control text-critical"
                        >
                            <x-icon name="log-out" :size="20" />
                        </button>
                    </form>
                </div>
            </div>

            @unless ($locked)
                <livewire:weight-unit-switch />
            @endunless

            <div
                class="mt-3 flex items-center"
                x-data="pageZoom"
                role="group"
                aria-label="Zoom tampilan"
            >
                <button
                    type="button"
                    class="flex h-8 w-9 items-center justify-center rounded-l-control border border-rule bg-sheet text-graphite disabled:text-mill"
                    x-on:click="zoomOut()"
                    x-bind:disabled="percent <= min"
                    title="Perkecil tampilan"
                    aria-label="Perkecil tampilan"
                >
                    <x-icon name="minus" :size="16" />
                </button>
                <button
                    type="button"
                    class="-mx-px h-8 flex-1 border border-rule bg-sheet type-small font-semibold text-graphite"
                    x-on:click="reset()"
                    x-bind:title="percent === 100 ? 'Ukuran normal' : 'Kembalikan ke 100%'"
                    x-bind:aria-label="'Zoom ' + percent + ' persen. Klik untuk kembali ke 100 persen'"
                    x-text="percent + '%'"
                >100%</button>
                <button
                    type="button"
                    class="flex h-8 w-9 items-center justify-center rounded-r-control border border-rule bg-sheet text-graphite disabled:text-mill"
                    x-on:click="zoomIn()"
                    x-bind:disabled="percent >= max"
                    title="Perbesar tampilan"
                    aria-label="Perbesar tampilan"
                >
                    <x-icon name="plus" :size="16" />
                </button>
            </div>
        </div>
    </aside>

    @if ($impersonating)
        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-critical px-4 py-2 text-center type-body font-semibold text-on-anodize lg:pl-sidebar" role="status">
            <span>Anda sedang masuk sebagai {{ $user?->name }}{{ $impersonator ? ' (administrator: '.$impersonator->name.')' : '' }}. Semua tindakan tercatat di log audit.</span>
            <form method="POST" action="{{ route('impersonate.stop') }}">
                @csrf
                <button type="submit" class="h-8 rounded-control border border-on-anodize px-3 type-body font-semibold">Kembali ke akun saya</button>
            </form>
        </div>
    @endif

    @if (config('database.connections.pgsql.database') !== config('erp.databases.prod'))
        <div class="bg-watch px-4 py-2 text-center type-body font-semibold text-on-anodize lg:pl-sidebar" role="status">
            Mode percobaan: data di sini bukan data asli.
        </div>
    @endif

    <main class="lg:pl-sidebar">
        <div class="mx-auto w-full max-w-content p-4 pb-20 sm:p-6">
            {{ $slot }}
        </div>
    </main>

    {{-- Asisten Bantuan sekarang dipanggil lewat chat room (@ai / @bantuan), jadi jendela Bantuan tidak dipasang lagi. --}}
    @if ($user && ! $locked && ! $impersonating)
        <livewire:chat-panel />
    @endif

    <x-loading-jokes />

    <x-toaster />

    @livewireScripts
</body>
</html>
