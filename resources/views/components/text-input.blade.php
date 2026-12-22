@props(['disabled' => false])

<input {{ $disabled ? 'disabled' : '' }} {!! $attributes->merge(['class' => 'bg-control text-ink border-line-strong focus:border-link focus:ring-link rounded-md shadow-sm']) !!}>
