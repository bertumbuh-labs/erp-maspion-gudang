@php
    $user = auth()->user();
    $locked = $user?->must_change_password;
    $unreadNotifications = $locked || ! $user ? 0 : \App\Models\AppNotification::query()
        ->whereNull('read_at')
        ->where(fn ($query) => $query->where('user_id', $user->id)->orWhereIn('role', $user->getRoleNames()->all()))
        ->count();
    $items = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
        ['label' => 'Stok', 'route' => 'trx.stock', 'active' => 'trx.stock'],
        ['label' => 'Kartu stok', 'route' => 'trx.stock-card', 'active' => 'trx.stock-card'],
        ['label' => 'Order (PO)', 'route' => 'trx.orders.index', 'active' => 'trx.orders.*'],
        ['label' => 'Kiriman', 'route' => 'trx.shipments.index', 'active' => 'trx.shipments.*'],
        ['label' => 'Penerimaan', 'route' => 'trx.receipts.index', 'active' => 'trx.receipts.*'],
        ['label' => 'Pemakaian', 'route' => 'trx.issues.index', 'active' => 'trx.issues.*'],
        ['label' => 'Transfer', 'route' => 'trx.transfers.index', 'active' => 'trx.transfers.*'],
        ['label' => 'Opname & koreksi', 'route' => 'trx.adjustments.index', 'active' => 'trx.adjustments.*'],
        ['label' => 'Master data', 'route' => 'master.index', 'active' => 'master.*'],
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
    <title>{{ isset($title) ? $title.' · ' : '' }}ERP Gudang Bahan</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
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
        aria-label="Menu utama"
    >
        <div class="flex h-14 items-center justify-between px-4">
            <x-brand />
            <button type="button" class="-mr-2 flex size-10 items-center justify-center rounded-control lg:hidden" x-on:click="nav = false" aria-label="Tutup menu">
                <x-icon name="x" :size="20" />
            </button>
        </div>

        <nav class="mt-2 flex-1 overflow-y-auto">
            @unless ($locked)
                <ul>
                    @foreach ($items as $item)
                        <li>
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

                <div class="mx-4 my-2 border-t border-rule"></div>
                <ul>
                    @can('period.close')
                        <li>
                            <a
                                href="{{ route('trx.periods') }}"
                                @if (request()->routeIs('trx.periods')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('trx.periods'), 'border-transparent' => ! request()->routeIs('trx.periods')])
                            >Kunci periode</a>
                        </li>
                    @endcan
                    <li>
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
                        <li>
                            <a
                                href="{{ route('admin.users') }}"
                                @if (request()->routeIs('admin.users')) aria-current="page" @endif
                                @class([$linkBase, 'border-anodize bg-anodize-soft font-semibold text-anodize' => request()->routeIs('admin.users'), 'border-transparent' => ! request()->routeIs('admin.users')])
                            >Kelola user</a>
                        </li>
                    @endcan
                </ul>
            @endunless
        </nav>

        <div class="border-t border-rule p-4">
            <p class="type-body font-semibold">{{ $user?->name }}</p>
            <p class="type-small">{{ $user?->roleLabel() }}</p>

            @unless ($locked)
                <a href="{{ route('password.change') }}" class="mt-2 inline-flex h-8 items-center type-small text-anodize underline">Ganti password</a>
            @endunless

            <form method="POST" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <x-button type="submit" class="w-full">
                    <x-icon name="log-out" />
                    Keluar
                </x-button>
            </form>
        </div>
    </aside>

    <main class="lg:pl-sidebar">
        <div class="mx-auto w-full max-w-content p-4 sm:p-6">
            {{ $slot }}
        </div>
    </main>

    @if ($user && ! $locked && filled(config('services.anthropic.key')))
        <livewire:ai-help :page="$title ?? null" />
    @endif

    <x-toaster />

    @livewireScripts
</body>
</html>
