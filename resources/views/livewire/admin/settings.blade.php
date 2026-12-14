<div class="flex flex-col gap-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Pengaturan</h1>
            <p class="mt-1 type-body">Berlaku untuk semua user. Setiap perubahan tercatat di log audit.</p>
        </div>
        <x-refresh-button />
    </header>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        @foreach ($catalog as $group => $items)
            <x-panel :title="$group">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($items as $key => $item)
                        @if ($item['type'] === 'boolean')
                            <div class="sm:col-span-2">
                                <label class="flex items-start gap-2 type-body">
                                    <input type="checkbox" wire:model="values.{{ $key }}" class="mt-1 size-4">
                                    <span>
                                        <span class="font-semibold">{{ $item['label'] }}</span>
                                        <span class="block type-small">{{ $item['hint'] }}</span>
                                    </span>
                                </label>
                            </div>
                        @else
                            <x-input
                                :label="$item['label']"
                                :name="'values.'.$key"
                                :type="$item['type'] === 'number' ? 'number' : ($key === 'company_email' ? 'email' : 'text')"
                                :hint="$item['hint']"
                                :error="$errors->first('values.'.$key)"
                                wire:model="values.{{ $key }}"
                                :class="$key === 'company_address' ? 'sm:col-span-2' : ''"
                                required
                                autocomplete="off"
                            />
                        @endif
                    @endforeach
                </div>
            </x-panel>
        @endforeach

        <div class="flex justify-end">
            <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan pengaturan</x-button>
        </div>
    </form>
</div>
