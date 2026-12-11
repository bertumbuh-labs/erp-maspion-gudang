{{--
    Daftar hasil memakai posisi fixed, dihitung dari kotak pencarian. Dengan begitu daftar tidak terpotong
    oleh tabel baris yang digulir (overflow) dan tidak menimpa baris di bawahnya. Bila ruang di bawah sempit,
    daftar membuka ke atas.
--}}
<div
    class="relative"
    x-data="{
        active: 0,
        box: {},
        place() {
            const field = this.$refs.field;
            if (! field) { return; }
            const rect = field.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            const openUp = below < 220 && rect.top > below;
            this.box = {
                left: rect.left + 'px',
                width: Math.max(rect.width, 288) + 'px',
                maxHeight: Math.max(120, Math.min(288, (openUp ? rect.top : below) - 12)) + 'px',
                ...(openUp ? { bottom: (window.innerHeight - rect.top + 4) + 'px' } : { top: (rect.bottom + 4) + 'px' }),
            };
        },
        options() { return Array.from(this.$refs.list?.querySelectorAll('[data-option]') ?? []); },
        move(step) {
            const total = this.options().length;
            if (total === 0) { return; }
            this.active = (this.active + step + total) % total;
            this.options()[this.active]?.scrollIntoView({ block: 'nearest' });
        },
        pick() { this.options()[this.active]?.click(); },
    }"
    x-on:keydown.escape="$wire.set('open', false)"
    x-on:click.outside="$wire.set('open', false)"
    x-on:scroll.window.capture="$wire.open && place()"
    x-on:resize.window="$wire.open && place()"
>
    @if ($selected)
        <div @class(['flex min-h-10 items-center justify-between gap-2 rounded-control border bg-sheet px-3 py-1', 'border-critical' => $error, 'border-rule' => ! $error])>
            <span class="min-w-0 type-body">
                <span class="font-semibold">{{ $selected->display_name }}</span>
                <span class="type-small">{{ $selected->code_without_cast_type }}</span>
            </span>
            @unless ($disabled)
                <button type="button" wire:click="clear" class="-mr-2 flex size-8 shrink-0 items-center justify-center rounded-control text-mill" aria-label="Ganti bahan">
                    <x-icon name="x" />
                </button>
            @endunless
        </div>
    @else
        <input
            x-ref="field"
            type="search"
            wire:model.live.debounce.250ms="search"
            x-on:input="active = 0; place()"
            x-on:focus="$wire.open && place()"
            x-on:keydown.arrow-down.prevent="place(); move(1)"
            x-on:keydown.arrow-up.prevent="move(-1)"
            x-on:keydown.enter="if ($wire.open) { $event.preventDefault(); pick(); }"
            @disabled($disabled)
            placeholder="Cari bahan: kode atau ukuran"
            autocomplete="off"
            role="combobox"
            aria-expanded="{{ $open ? 'true' : 'false' }}"
            aria-label="Cari bahan"
            @if ($error) aria-invalid="true" @endif
            @class(['h-10 w-full rounded-control border bg-sheet px-3 type-body text-graphite', 'border-critical' => $error, 'border-rule' => ! $error])
        >

        @if ($open)
            <ul
                x-ref="list"
                x-init="place()"
                x-bind:style="box"
                class="fixed z-50 overflow-y-auto rounded-panel border border-rule bg-sheet shadow-overlay"
                role="listbox"
            >
                @forelse ($results as $material)
                    <li role="option" wire:key="pick-{{ $material->id }}">
                        <button
                            type="button"
                            data-option
                            wire:click="choose({{ $material->id }})"
                            x-on:mouseenter="active = options().indexOf($el)"
                            x-bind:class="options().indexOf($el) === active ? 'bg-anodize-soft' : ''"
                            class="flex w-full flex-col items-start px-3 py-2 text-left type-body hover:bg-anodize-soft"
                        >
                            <span class="font-semibold">{{ $material->display_name }}</span>
                            <span class="type-small">{{ $material->code_without_cast_type }}</span>
                        </button>
                    </li>
                @empty
                    <li class="px-3 py-2 type-small">Bahan tidak ditemukan.</li>
                @endforelse
            </ul>
        @endif
    @endif
</div>
