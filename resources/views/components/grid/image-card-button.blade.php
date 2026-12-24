@props(['image', 'owned' => true])

{{-- The card is a button (tick in Edit mode, open otherwise); the "i" next to it is a SIBLING, because a button cannot hold
     a button. wire:key goes on the wrapper, which is the item Livewire tracks in the list. --}}
<div class="relative group" {{ $attributes->only('wire:key') }}>
    <button class="relative block transition ease-in-out delay-75 image-card @if($owned) border-line-strong @else border-teal-600 @endif shadow-md shadow-black [@media(hover:hover)]:hover:scale-110"
        {{ $attributes->except('wire:key')->merge(['wire:click', 'x-on:click']) }} x-data="{ isSelected: false }" x-modelable="isSelected" :class="isSelected ? 'bg-accent' : 'bg-black text-white border'">
        @if ($image)
            <livewire:grid.image :image="$image" wire:key='image-{{ $image->uuid }}'/>
        @else
            <x-no-image />
        @endif
        {{ $slot }}
    </button>
    @if ($image)
        {{-- Details of this image (category, tags, folders, rating): the same modal as in the single-image view. Hover-only on a
             mouse screen, always visible on touch, like the "i" on the upload cards. --}}
        <button type="button" data-testid="card-details" title="Details" aria-label="Details"
                class="absolute z-10 flex items-center justify-center text-sm text-white border rounded-full top-1 right-1 w-11 h-11 md:w-7 md:h-7 border-white/60 bg-black/70 hover:bg-black opacity-0 group-hover:opacity-100 focus:opacity-100 [@media(hover:none)]:opacity-100"
                wire:click.stop="$dispatch('openModal', {component: 'modal.image.details', arguments: {imageUuid: '{{ $image->uuid }}'}})">i</button>
    @endif
</div>
