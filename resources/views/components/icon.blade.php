@props(['name', 'size' => 16])
@php
    $path = resource_path('svg/lucide/'.$name.'.svg');
    $svg = is_file($path) ? file_get_contents($path) : '';
    $svg = preg_replace('/<!--.*?-->\s*/s', '', $svg);
    $svg = preg_replace('/\sclass="[^"]*"/', '', $svg, 1);
    $svg = preg_replace('/\swidth="\d+"/', ' width="'.(int) $size.'"', $svg, 1);
    $svg = preg_replace('/\sheight="\d+"/', ' height="'.(int) $size.'"', $svg, 1);
    $svg = str_replace('stroke-width="2"', 'stroke-width="1.5"', $svg);
    $svg = preg_replace('/<svg/', '<svg aria-hidden="true" focusable="false" '.$attributes->toHtml(), $svg, 1);
@endphp
{!! $svg !!}
