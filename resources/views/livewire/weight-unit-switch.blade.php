<div class="mt-3">
    <p id="weight-unit-label" class="sr-only">Satuan berat</p>
    <div class="flex" role="group" aria-labelledby="weight-unit-label">
        @foreach ($units as $unit)
            <button
                type="button"
                wire:click="choose('{{ $unit->value }}')"
                aria-pressed="{{ $unit === $current ? 'true' : 'false' }}"
                @class([
                    'h-8 flex-1 border type-small font-semibold',
                    'rounded-l-control' => $loop->first,
                    'rounded-r-control -ml-px' => $loop->last,
                    'border-anodize bg-anodize text-on-anodize' => $unit === $current,
                    'border-rule bg-sheet text-graphite' => $unit !== $current,
                ])
            >{{ $unit->label() }}</button>
        @endforeach
    </div>
</div>
