@props(['token', 'interval' => 30])
{{--
    Penjaga kunci edit di dalam komponen Livewire: mengirim denyut ke keepEditLock() supaya kunci tetap
    dipegang selama halaman terbuka, dan melepas kunci saat tab ditutup atau halaman ditinggalkan.
    `.keep-alive` menjaga denyut tetap jalan walau tab berada di latar belakang.
--}}
<div
    class="hidden"
    wire:poll.keep-alive.{{ (int) $interval }}s="keepEditLock"
    x-data
    x-on:pagehide.window="navigator.sendBeacon(@js(route('edit-locks.release')), new URLSearchParams({ _token: @js(csrf_token()), token: @js($token) }))"
></div>
