<div class="flex justify-center w-full h-full" x-data="imageGrid({{ \Illuminate\Support\Js::from($gridConfig) }})"
     x-on:grid-reload.window="reload($event.detail?.params ?? null, { keepExtent: !!$event.detail?.keepExtent, clearSelection: !!$event.detail?.clearSelection })">
    <x-grid class="w-full md:w-10/12">
        <x-slot name="header">
            <div class="mx-3">
                <div class="flex items-center justify-between">
                    <h1 class="text-xl font-semibold">Recently deleted</h1>
                    <a href="{{ route('collection') }}" wire:navigate class="inline-flex items-center p-1 border rounded min-h-11 md:min-h-0 hover:bg-control-hover ">Back to Images</a>
                </div>
                <p class="my-2">Deleted images are removed for good after {{ \App\Models\Image::SOFT_DELETE_GRACE_DAYS }} day. Until then you can restore them.</p>

                @if ($notice !== '')
                    <div class="flex items-start justify-between gap-3 p-2 my-2 bg-control border rounded" data-testid="deleted-notice">
                        <span>{{ $notice }}</span>
                        <button type="button" class="px-2 border rounded hover:bg-control-hover" wire:click="dismissNotice" aria-label="Dismiss">Dismiss</button>
                    </div>
                @endif

                <div class="flex flex-row flex-wrap items-center gap-2" x-show="ids.length > 0" x-cloak>
                    <x-tool-button type="button" x-show="!allSelected()" x-on:click="selectAllMatching()" data-testid="deleted-select-all"><span x-text="'Select all ' + ids.length"></span></x-tool-button>
                    <x-tool-button type="button" x-show="allSelected()" x-on:click="clearSelection()" data-testid="deleted-deselect-all">Deselect all</x-tool-button>
                    <x-tool-button type="button" x-bind:disabled="selectedCount === 0" x-on:click="$wire.restore(selectedUuids())" data-testid="deleted-restore">Restore</x-tool-button>
                    <button type="button" class="px-3 text-sm text-white bg-red-700 border rounded h-11 md:h-8 border-line-strong hover:bg-red-400 disabled:opacity-50" x-bind:disabled="selectedCount === 0"
                        x-on:click="if (window.confirm('Delete the selected images for good? This cannot be undone.')) $wire.deleteNow(selectedUuids())" data-testid="deleted-delete-now">Delete now</button>
                    <span class="text-sm" data-testid="deleted-selected-count" x-text="selectedCount + ' selected'"></span>
                </div>
            </div>
        </x-slot>

        <x-grid.endless-cards empty="Nothing deleted recently." />
    </x-grid>
</div>