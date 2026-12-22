@props(['variant' => 'default'])

@php
    $variantClasses = [
        'default' => 'bg-control text-ink border-line-strong hover:bg-control-hover',
        'primary' => 'bg-accent text-on-accent border-transparent hover:bg-accent-hover',
        'success' => 'bg-success text-on-accent border-transparent hover:opacity-90',
        'danger' => 'bg-danger text-on-accent border-transparent hover:bg-danger-hover',
    ][$variant] ?? '';
@endphp

<button {{ $attributes->merge(['type' => 'button', 'class' => 'p-1 mt-4 min-h-11 md:min-h-0 border rounded ' . $variantClasses]) }}>
    {{ $slot }}
</button>
