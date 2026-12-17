@props(['variant' => 'default'])

@php
    $variantClasses = [
        'default' => 'bg-gray-700 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500',
        'primary' => 'bg-teal-700 text-white hover:bg-teal-500',
        'success' => 'bg-green-700 text-white hover:bg-green-500',
        'danger' => 'bg-red-700 text-white hover:bg-red-500',
    ][$variant] ?? '';
@endphp

<button {{ $attributes->merge(['type' => 'button', 'class' => 'p-1 mt-4 border rounded ' . $variantClasses]) }}>
    {{ $slot }}
</button>
