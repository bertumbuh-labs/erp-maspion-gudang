{{-- Piringan aluminium circle: ratusan lingkaran konsentris tipis seperti bekas bubut. Dekoratif. --}}
<svg viewBox="0 0 1000 1000" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" {{ $attributes }}>
    <circle cx="500" cy="500" r="498" class="fill-ingot stroke-rule" stroke-width="1" />
    <g fill="none">
        @for ($i = 0; $i < 196; $i++)
            @php
                $radius = 494 - $i * 2.5;
                $width = [0.5, 1, 0.75][$i % 3];
            @endphp
            <circle cx="500" cy="500" r="{{ $radius }}" stroke-width="{{ $width }}" @class(['stroke-rule' => $i % 2 === 0, 'stroke-sheet' => $i % 2 === 1]) />
        @endfor
    </g>
    <circle cx="500" cy="500" r="4" class="fill-rule" />
</svg>
