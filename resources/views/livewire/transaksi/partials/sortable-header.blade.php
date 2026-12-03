@php
    $numeric ??= false;
    $active = $sortBy === $key;
@endphp
<th
    scope="col"
    @class(['text-right' => $numeric])
    @if ($active) aria-sort="{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}" @endif
>
    <button type="button" wire:click="sort('{{ $key }}')" class="inline-flex h-8 items-center gap-1 rounded-control font-semibold">
        {{ $label }}
        @if ($active)
            <x-icon :name="$sortDir === 'asc' ? 'chevron-up' : 'chevron-down'" />
        @endif
    </button>
</th>
