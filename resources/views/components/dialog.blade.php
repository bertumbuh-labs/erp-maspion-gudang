@props(['title', 'show' => false, 'closeAction' => 'closeDialog', 'size' => 'max-w-md'])

@if ($show)
    <div
        class="fixed inset-0 z-40 flex items-end justify-center bg-graphite/40 p-4 sm:items-center"
        x-data
        x-on:keydown.escape.window="$wire.{{ $closeAction }}()"
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="dialog-title"
            x-trap.noscroll="true"
            class="max-h-full w-full {{ $size }} overflow-y-auto rounded-panel border border-rule bg-sheet p-6 shadow-overlay"
        >
            <div class="mb-4 flex items-start justify-between gap-4">
                <h2 id="dialog-title" class="type-section-title">{{ $title }}</h2>
                <button type="button" class="-m-2 flex size-10 items-center justify-center rounded-control text-mill" wire:click="{{ $closeAction }}" aria-label="Tutup dialog">
                    <x-icon name="x" :size="20" />
                </button>
            </div>

            {{ $slot }}
        </div>
    </div>
@endif
