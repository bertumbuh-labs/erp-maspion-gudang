@php
    $initial = array_values(array_filter([session('status')]));
@endphp

<div
    x-data="toaster(@js($initial))"
    x-on:toast.window="push($event.detail.message, $event.detail.kind ?? 'info')"
    class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-[calc(100%-32px)] max-w-sm flex-col gap-2"
>
    <template x-for="item in items" :key="item.id">
        <div
            class="pointer-events-auto flex items-start gap-3 rounded-panel border border-rule bg-sheet p-3 shadow-overlay"
            :role="item.kind === 'error' ? 'alert' : 'status'"
        >
            <span class="min-w-0 flex-1 type-body" x-text="item.message"></span>
            <button type="button" class="-m-1 flex size-8 shrink-0 items-center justify-center rounded-control text-mill" x-on:click="dismiss(item.id)" aria-label="Tutup notifikasi">
                <x-icon name="x" />
            </button>
        </div>
    </template>
</div>
