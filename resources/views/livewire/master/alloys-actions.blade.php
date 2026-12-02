@if (auth()->user()?->isAdministrator())
    <x-button wire:click="recalculateWeights({{ $row->id }})" confirm="Hitung ulang berat semua bahan {{ $row->code }} dari density {{ $row->density }}? Bahan dengan berat manual tidak diubah." confirm-title="Hitung ulang berat" confirm-label="Hitung ulang" class="h-8 px-3">
        Hitung ulang berat
        <span class="sr-only">{{ $row->code }}</span>
    </x-button>
@endif
