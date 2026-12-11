@props(['size' => 'sm'])

{{-- Logo resmi di public/images/logo.svg menggantikan seluruh merek bila ada. --}}
@if (is_file(public_path('images/logo.svg')))
    <img src="{{ asset('images/logo.svg') }}" alt="ERP Logam Jawa" {{ $attributes->class('h-8 w-auto') }}>
@else
    <span {{ $attributes->class(['flex items-center whitespace-nowrap', 'gap-2' => $size === 'sm', 'gap-3' => $size === 'lg']) }}>
        {{-- Logo dihias saja: namanya sudah tertulis di sebelahnya. --}}
        <img src="{{ asset('brand-maspion.png') }}" alt="" aria-hidden="true" @class(['w-auto shrink-0', 'h-7' => $size === 'sm', 'h-10' => $size === 'lg'])>
        <span @class(['font-semibold', 'type-body' => $size === 'sm', 'type-section-title' => $size === 'lg']) style="font-stretch: 112%">ERP Logam Jawa</span>
    </span>
@endif
