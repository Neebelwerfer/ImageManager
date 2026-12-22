@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full ps-3 pe-4 py-3 md:py-2 border-l-4 border-link text-start text-base font-medium text-ink bg-control-hover focus:outline-none focus:bg-control-hover focus:border-accent transition duration-150 ease-in-out'
            : 'block w-full ps-3 pe-4 py-3 md:py-2 border-l-4 border-transparent text-start text-base font-medium text-ink-muted hover:text-ink hover:bg-control-hover hover:border-line-strong focus:outline-none focus:text-ink focus:bg-control-hover focus:border-line-strong transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
