@props(['image', 'route' => '#', 'owned' => true])

<a class="relative transition ease-in-out delay-75 image-card bg-black text-white border @if($owned) border-line-strong @else border-teal-600 @endif shadow-md shadow-black [@media(hover:hover)]:hover:scale-110"
    {{ $attributes }} href={{ $route }} wire:navigate>
    @if ($image)
        {{-- The browser loads the cover when the card comes into view; no Livewire round trip (and no spinner) per card. --}}
        <div>
            <img class="object-scale-down px-1 mt-1 image-card-thumb" loading="lazy" decoding="async" src="{{ url('thumbnail/' . $image->uuid) }}">
        </div>
    @else
        <x-no-image />
    @endif
    {{ $slot }}
</a>
