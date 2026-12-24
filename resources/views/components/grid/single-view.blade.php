{{-- Single view: one image at a time over the grid, for every endless grid page. Lives inside the page's x-data="imageGrid(...)".
     It covers the page (inline position: fixed, never the class: see CLAUDE.md), so the grid below keeps its scroll place; closing it
     (Grid button, Escape, Back) shows the grid exactly as it was. A tap on the picture hides or shows the bars (the picture then has the whole screen). ← → and a swipe step, the picture of the next and the previous
     image is fetched ahead. The address carries ?image=<uuid>. --}}
<div x-show="single !== null" x-cloak data-testid="single-view" class="z-40 flex flex-col text-white bg-black" style="position: fixed; inset: 0"
     x-effect="document.body.style.overflow = single !== null ? 'hidden' : ''"
     x-on:keydown.left.window="onKey($event, 'previous')" x-on:keydown.right.window="onKey($event, 'next')" x-on:keydown.escape.window="onKey($event, 'close')"
     x-data="swipeNav()" x-on:touchstart.passive="touchStart($event)" x-on:touchend.passive="touchEnd($event, () => step(1), () => step(-1))">
    <div class="flex flex-row items-center justify-between gap-2 px-2 py-1 border-b border-white/20" x-show="singleChrome" data-testid="single-bar">
        <button type="button" data-testid="single-close" class="px-3 text-sm text-white border rounded h-11 md:h-8 border-white/40 bg-white/10 hover:bg-white/20" x-on:click="closeSingle()">← Grid View</button>
        <span class="text-sm opacity-80" data-testid="single-counter" x-text="single === null ? '' : (single + 1) + ' / ' + ids.length"></span>
        <button type="button" data-testid="single-details" class="px-3 text-sm text-white border rounded h-11 md:h-8 border-white/40 bg-white/10 hover:bg-white/20" x-on:click="openDetails({ uuid: singleUuid() })">Details</button>
    </div>
    <div class="relative flex items-center justify-center flex-1 min-h-0">
        <button type="button" data-testid="single-previous" x-show="singleChrome" aria-label="Previous image" class="absolute left-0 z-10 w-12 h-full text-2xl md:w-20 hover:bg-white/10 disabled:opacity-30" :disabled="single === 0" x-on:click="step(-1)">‹</button>
        <template x-if="single !== null">
            <img data-testid="single-image" class="object-contain max-w-full max-h-full cursor-pointer" alt="" x-on:click="singleChrome = !singleChrome" title="Tap to hide or show the buttons" :src="fullImageUrl(singleUuid())">
        </template>
        <button type="button" data-testid="single-next" x-show="singleChrome" aria-label="Next image" class="absolute right-0 z-10 w-12 h-full text-2xl md:w-20 hover:bg-white/10 disabled:opacity-30" :disabled="single === ids.length - 1" x-on:click="step(1)">›</button>
    </div>
</div>
