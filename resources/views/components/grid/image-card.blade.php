@props(['image', 'route' => '#', 'owned' => true])

<a class="relative transition ease-in-out delay-75 image-card bg-black text-white border @if($owned) border-line-strong @else border-teal-600 @endif shadow-md shadow-black [@media(hover:hover)]:hover:scale-110"
    {{ $attributes->merge(['wire:click']) }} href={{ $route }} wire:navigate>
    @if ($image)
        <livewire:grid.image :image="$image" wire:key='image-{{ $image->uuid }}'/>
    @else
        <x-no-image />
    @endif
    {{ $slot }}
</a>
