<div class="flex justify-center w-full h-full" x-data="multiSelect($wire.entangle('selectedImages'))"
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
                        <x-tool-button x-on:click="changeSelectMode" x-bind:class="$wire.editMode ? '!bg-accent !text-on-accent' : ''">Edit</x-tool-button>
                    </div>
                </form>
                <template x-if="$wire.editMode">
                    <div class="flex flex-row ml-3">
                        <x-button class="h-fit" x-on:click='selectAll(true)'  x-show="!allSelected">Select All</x-button>
                        <x-button class="h-fit" x-on:click='selectAll(false)' x-show="allSelected">Deselect All</x-button>
                        <x-dropdown class="ml-2" align="left">
                            <x-slot name="trigger">
                                <button type="button" class="p-1 mt-4 bg-control border rounded  hover:bg-control-hover ">Options</button>
                            </x-slot>
                            <x-slot name="content">
                                <div class="flex flex-col mx-0.5">
                                    <button type="button" data-testid="bulk-category" :disabled="selectedUuids().length === 0" class="p-1 bg-control border rounded border-line-strong  hover:bg-control-hover disabled:opacity-50"
                                            x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: {type: 'category', noOption: true, event: 'ImagesPage'}})">Change Category</button>
                                    <button type="button" data-testid="bulk-folder" :disabled="selectedUuids().length === 0" class="p-1 bg-control border rounded border-line-strong  hover:bg-control-hover disabled:opacity-50"
                                            x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: {type: 'album', event: 'ImagesPage'}})">Add To Folder</button>
                                    <button type="button" data-testid="bulk-delete" :disabled="selectedUuids().length === 0" class="p-1 text-white bg-red-700 border rounded border-line-strong hover:bg-red-400 disabled:opacity-50" x-on:click="confirm('Delete the selected images? Only your own images are deleted. They stay in Recently deleted for a day.') && $wire.deleteSelected(selectedUuids())">Delete</button>
                                </div>
                            </x-slot>
                        </x-dropdown>
                    </div>
                </template>
            </div>

        </x-slot>
        @foreach ($this->images as $image)
            <x-grid.image-card-button :image="$image" wire:model="selectedImages.{{ $image->uuid }}" x-on:click="onClick('{{ $image->uuid }}', () => Livewire.navigate('{{ route('image.show', $image->uuid) }}'))"
                owned="{{ $image->owner_id == Auth::user()->id }}" wire:key='grid-{{ $image->uuid }}' />
        @endforeach
        <div style="grid-column: 1 / -1">{{ $this->images->links('pagination.pages') }}</div>
    </x-grid>
    {{-- The picker for Change Category and Add To Folder (the same one the upload page uses). --}}
    <livewire:modal.upload.collection-selection />
</div>
