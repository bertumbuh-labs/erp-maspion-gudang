@props(['size' => 'sm'])

{{-- Taruh logo resmi di public/images/logo.svg untuk menggantikan teks ini. --}}
@if (is_file(public_path('images/logo.svg')))
    <img src="{{ asset('images/logo.svg') }}" alt="Maspion Logam Jawa" {{ $attributes->class('h-8 w-auto') }}>
@else
    <span {{ $attributes->class(['block font-semibold whitespace-nowrap', 'type-body' => $size === 'sm', 'type-section-title' => $size === 'lg']) }} style="font-stretch: 112%">Maspion Logam Jawa</span>
@endif
