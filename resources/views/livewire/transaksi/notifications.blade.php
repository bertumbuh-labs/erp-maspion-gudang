<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="type-page-title">Notifikasi</h1>
        <div class="flex flex-wrap gap-2">
            <x-refresh-button />
            <x-button wire:click="markAllRead">Tandai semua sudah dibaca</x-button>
        </div>
    </header>

    <x-panel>
        <ul class="flex flex-col divide-y divide-rule">
            @forelse ($notifications as $notification)
                <li wire:key="notif-{{ $notification->id }}" class="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div class="min-w-0 flex-1">
                        <p @class(['type-body', 'font-semibold' => $notification->read_at === null])>{{ $notification->message }}</p>
                        <p class="type-small">{{ $notification->created_at->format('d-m-Y H:i') }}</p>
                    </div>
                    @if ($notification->read_at === null)
                        <x-button wire:click="markRead({{ $notification->id }})" class="h-8 px-3">Tandai dibaca</x-button>
                    @else
                        <span class="type-small">Sudah dibaca</span>
                    @endif
                </li>
            @empty
                <li class="type-body text-mill">Belum ada notifikasi.</li>
            @endforelse
        </ul>

        <div class="mt-4">{{ $notifications->links() }}</div>
    </x-panel>
</div>
