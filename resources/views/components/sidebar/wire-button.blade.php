@props(['active' => false])

@php

    $classes =
        $active ?? false
            ? 'w-full p-1 border-t border-b border-line hover:bg-control-hover bg-control-hover'
            : 'w-full p-1 border-t border-b border-line hover:bg-control-hover';

@endphp

<li><button {{ $attributes->merge(['class' => $classes]) }}
        {{ $attributes->merge(['wire:click' => '']) }}>{{ $slot }}</button></li>
