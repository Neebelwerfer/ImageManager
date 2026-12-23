@props(['image', 'owned' => true])

<button class="relative transition ease-in-out delay-75 image-card @if($owned) border-line-strong @else border-teal-600 @endif shadow-md shadow-black [@media(hover:hover)]:hover:scale-110"
    {{ $attributes->merge(['wire:click', 'x-on:click']) }} x-data="{ isSelected: false }" x-modelable="isSelected" :class="isSelected ? 'bg-accent' : 'bg-black text-white border'">
    @if ($image)
        <livewire:grid.image :image="$image" wire:key='image-{{ $image->uuid }}'/>
    @else
        <x-no-image />
    @endif
    {{ $slot }}
</button>
