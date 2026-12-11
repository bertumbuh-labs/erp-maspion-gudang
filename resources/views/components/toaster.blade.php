@php
    $initial = array_values(array_filter([session('status')]));
@endphp

<div
    x-data="toaster(@js($initial))"
    x-on:toast.window="push($event.detail.message, $event.detail.kind ?? 'info')"
    class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-[calc(100%-32px)] max-w-sm flex-col gap-3"
>
    <template x-for="item in items" :key="item.id">
        <div
            x-data="{ shown: false }"
            x-init="$nextTick(() => shown = true)"
            x-show="shown"
            x-transition:enter="transition duration-300 ease-out"
            x-transition:enter-start="translate-x-8 opacity-0"
            x-transition:enter-end="translate-x-0 opacity-100"
            x-on:mouseenter="pause(item)"
            x-on:mouseleave="resume(item)"
            x-on:focusin="pause(item)"
            x-on:focusout="resume(item)"
            class="pointer-events-auto relative overflow-hidden rounded-panel bg-graphite text-on-anodize shadow-overlay"
            :role="item.kind === 'error' ? 'alert' : 'status'"
        >
            {{-- Kepala berwarna sesuai jenis: hijau berhasil, merah gagal, oranye perhatian, biru info. --}}
            <div
                class="flex items-center gap-2 py-1 pr-1 pl-3 text-on-anodize"
                :class="{
                    'bg-ok': item.kind === 'success',
                    'bg-critical': item.kind === 'error',
                    'bg-watch-vivid': item.kind === 'warning',
                    'bg-anodize': item.kind === 'info',
                }"
            >
                <span x-show="item.kind === 'success'"><x-icon name="circle-check" :size="16" /></span>
                <span x-show="item.kind === 'error'"><x-icon name="circle-alert" :size="16" /></span>
                <span x-show="item.kind === 'warning'"><x-icon name="triangle-alert" :size="16" /></span>
                <span x-show="item.kind === 'info'"><x-icon name="info" :size="16" /></span>
                <p class="type-small min-w-0 flex-1 font-semibold tracking-wide text-on-anodize uppercase" x-text="{ success: 'Berhasil', error: 'Gagal', warning: 'Perhatian', info: 'Info' }[item.kind]"></p>
                <button type="button" class="flex size-8 shrink-0 items-center justify-center rounded-control text-on-anodize opacity-80 hover:opacity-100 focus-visible:opacity-100" x-on:click="dismiss(item.id)" aria-label="Tutup notifikasi">
                    <x-icon name="x" :size="16" />
                </button>
            </div>
            <p class="type-body px-3 py-3" x-text="item.message"></p>
            <div class="h-1 bg-on-anodize/15" aria-hidden="true">
                <div
                    class="toast-progress h-full"
                    :class="{
                        'bg-ok': item.kind === 'success',
                        'bg-critical': item.kind === 'error',
                        'bg-watch-vivid': item.kind === 'warning',
                        'bg-anodize': item.kind === 'info',
                    }"
                    :style="`animation-duration: ${item.duration}ms; animation-play-state: ${item.paused ? 'paused' : 'running'}`"
                ></div>
            </div>
        </div>
    </template>
</div>
