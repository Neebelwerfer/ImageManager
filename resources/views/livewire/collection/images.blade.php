<div class="flex justify-center w-full h-full" x-data="imageGrid({{ \Illuminate\Support\Js::from($gridConfig) }})"
     x-on:grid-reload.window="reload($event.detail?.params ?? null, { keepExtent: !!$event.detail?.keepExtent, clearSelection: !!$event.detail?.clearSelection })"
     x-on:category-images-page.camel.window="applyCategory($event.detail?.selection)"
     x-on:album-images-page.camel.window="applyAlbum($event.detail?.selection)">
    <x-grid class="w-full md:w-10/12">
        <x-slot name="header">
            <div>
                <form class="flex flex-col gap-2 mx-3" wire:submit.prevent="filter">
                    <div class="flex flex-col w-full max-w-xl">
                        <label class="text-xs opacity-80">Tags</label>
                        <div class="flex">
                            <input class="flex-1 min-w-0 py-0 text-sm rounded-r-none h-11 md:h-8" type="text" wire:model='tags'>
                            <x-tool-button type="submit" class="-ml-px rounded-l-none">Search</x-tool-button>
                        </div>
                    </div>
                    <div class="flex flex-row flex-wrap gap-x-5">
                        <label class="flex items-center gap-1 min-h-11 md:min-h-0"><input type="checkbox" wire:model='unsorted'> Unsorted only (not in any folder)</label>
                        <label class="flex items-center gap-1 min-h-11 md:min-h-0"><input type="checkbox" wire:model='includeShared'> Include shared images</label>
                    </div>
                    <div class="flex flex-row flex-wrap items-center gap-2">
                        <a href="{{ route('collection.deleted') }}" wire:navigate class="inline-flex items-center h-11 px-3 text-sm border rounded md:h-8 whitespace-nowrap bg-control text-ink border-line-strong hover:bg-control-hover" data-testid="recently-deleted-link">Recently deleted</a>
                        <x-grid.selection-bar button-label="Edit" />
                        <x-tool-button x-on:click="openFirstVisible()" x-show="listReady && ids.length > 0" x-cloak data-testid="open-single">Single View</x-tool-button>
                        <span class="ml-auto text-sm opacity-80" data-testid="grid-total" x-show="listReady" x-cloak x-text="total + (total === 1 ? ' image' : ' images')"></span>
                    </div>
                </form>
            </div>
        </x-slot>
        <x-grid.endless-cards empty="No images found." />
    </x-grid>
    <x-grid.single-view />
    {{-- The picker for Change Category and Add To Folder (the same one the upload page uses). --}}
    <livewire:modal.upload.collection-selection />
</div>
