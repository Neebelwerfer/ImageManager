@props(['empty' => 'No images.'])

{{-- The cards of an endless grid. Goes inside the page's `.image-grid` (via <x-grid>) and inside an element with
     x-data="imageGrid(...)" (resources/js/Images/ImageGrid.js), which supplies `cards`, `selected`, `activate`, ...
     A card is a button; the round "i" next to it is a SIBLING (a button cannot hold a button). The picture is
     drawn from the id alone; nothing here asks the server per card. Tailwind reads classes from Blade only, so every class
     the grid uses is written here. --}}
<template x-for="card in cards" :key="card.uuid">
    <div class="relative group" data-testid="grid-card" data-grid-card :data-grid-index="card.index">
        <button type="button"
                class="relative block transition ease-in-out delay-75 image-card shadow-md shadow-black [@media(hover:hover)]:hover:scale-110"
                :class="[card.owned ? 'border-line-strong' : 'border-teal-600', selected[card.uuid] ? 'bg-accent' : 'bg-black text-white border']"
                :title="card.hint" x-on:click="activate(card)">
            <img class="object-scale-down px-1 mt-1 image-card-thumb" loading="lazy" decoding="async" alt="" :src="thumbnailUrl(card.uuid)">
            <span x-show="card.label" x-cloak class="absolute inset-x-0 bottom-0 px-1 text-xs text-left truncate border-t border-white/20 bg-black/70 text-white" data-testid="subfolder-label" :title="card.hint ?? ('In ' + card.label)" x-text="card.label"></span>
        </button>
        {{-- Hover-only on a mouse screen, always visible on touch, 44 px on a phone. --}}
        <button type="button" x-show="config_details" x-cloak data-testid="card-details" title="Details" aria-label="Details"
                class="absolute z-10 flex items-center justify-center text-sm text-white border rounded-full top-1 right-1 w-11 h-11 md:w-7 md:h-7 border-white/60 bg-black/70 hover:bg-black opacity-0 group-hover:opacity-100 focus:opacity-100 [@media(hover:none)]:opacity-100"
                x-on:click.stop="openDetails(card)">i</button>
    </div>
</template>

{{-- The bottom marker: asks for the next cards when it nears the screen; shows loading, an error with a retry, or the empty message. --}}
<div x-ref="sentinel" style="grid-column: 1 / -1" class="py-2 text-sm text-center" data-testid="grid-sentinel">
    <span x-show="loading" x-cloak class="opacity-70" data-testid="grid-loading">Loading...</span>
    <span x-show="error" x-cloak class="text-red-500" data-testid="grid-error"><span x-text="error"></span> <button type="button" class="underline tap-compact" x-on:click="retry()">Try again</button></span>
    <span x-show="listReady && !loading && !error && ids.length === 0" x-cloak class="opacity-70" data-testid="grid-empty">{{ $empty }}</span>
    <span x-show="truncated" x-cloak class="opacity-70" data-testid="grid-truncated">Only the newest images are listed.</span>
</div>
