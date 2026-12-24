<div class="relative w-full h-full overflow-hidden" x-data="collectionShow($wire.entangle('count'), $wire.entangle('gridView'))">
    @if(isset($collectionName))
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-ink">
            @if($collectionType === 'albums')
                <nav class="flex items-center gap-1 overflow-x-auto whitespace-nowrap md:flex-wrap md:overflow-visible md:whitespace-normal" data-testid="breadcrumb" x-data x-init="$nextTick(() => $el.scrollLeft = $el.scrollWidth)">
                    <a class="inline-flex items-center hover:underline min-h-11 md:min-h-0" href="{{ route('collection.album') }}" wire:navigate>Folders</a>
                    @foreach($this->breadcrumb as $ancestor)
                        <span class="opacity-60">/</span>
                        <a class="inline-flex items-center hover:underline min-h-11 md:min-h-0" data-testid="breadcrumb-link" href="{{ route('collection.type.show', ['albums', $ancestor->id]) }}" wire:navigate>{{ $ancestor->name }}</a>
                    @endforeach
                    <span class="opacity-60">/</span>
                    <span data-testid="breadcrumb-current">{{ $collectionName }}</span>
                </nav>
            @else
                {{ $collectionName }}
            @endif
        </h2>
    </x-slot>
    @endif

    <div class="relative flex flex-col h-full" x-data="multiSelect($wire.entangle('selectedImages'))"
         x-on:category-images-page.camel.window="applyCategory($event.detail?.selection)"
         x-on:album-images-page.camel.window="applyAlbum($event.detail?.selection)">
        {{-- One top row: Back on the left, Grid | Single in the middle, the folder's own button (and Details in single mode) on the right. Search and selecting sit right above the grid. --}}
        <div class="grid items-center w-full grid-cols-[1fr_auto_1fr] gap-2 px-4 pt-2 pb-2 mx-auto md:w-10/12" data-testid="toolbar-images">
            <div class="flex justify-start">
                @if($collectionType === 'albums')
                    {{-- Up: the folder above (its name is on the button), or the Folders page from a root. --}}
                    @php($parentFolder = collect($this->breadcrumb)->last())
                    <x-tool-button wire:click="goBack()" data-testid="back-button" title="{{ $parentFolder ? 'Open ' . $parentFolder->name : 'Open the Folders page' }}">
                        <span aria-hidden="true" class="mr-1">↑</span><span class="truncate max-w-[7rem] md:max-w-[14rem]">{{ $parentFolder->name ?? 'Folders' }}</span>
                    </x-tool-button>
                @else
                    <x-tool-button wire:click="goBack()" data-testid="back-button">Back</x-tool-button>
                @endif
            </div>
            <div class="flex flex-row">
                <x-tool-button id="Grid" class="rounded-r-none" x-on:click="gridView = true" x-bind:class="gridView ? '!bg-accent !text-on-accent ' : ''">Grid</x-tool-button>
                <x-tool-button id="Single" class="rounded-l-none" x-on:click="gridView = false" x-bind:class="!gridView ? '!bg-accent !text-on-accent ' : ''">Single</x-tool-button>
            </div>
            <div class="flex flex-row justify-end gap-2" data-testid="toolbar-collection">
                @if(count($this->images) > 0)
                    <x-tool-button x-show="!gridView" x-cloak wire:click="$dispatch('openModal', {component: 'modal.image.details', arguments: {imageUuid: '{{ $this->images[$count]->uuid }}', source: '{{ $collectionType }}'}})" data-testid="details-button">Details</x-tool-button>
                @endif
                {{-- Everyone with access can open it: rename, move and delete only for those who may; the people (and Leave) for all. On a phone it makes room for Details in single mode. --}}
                @if($collectionType === 'categories')
                    <x-tool-button class="!px-2 md:!px-3" x-bind:class="!gridView ? 'max-md:hidden' : ''" data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'categories'} })">Edit category</x-tool-button>
                @else
                    <x-tool-button class="!px-2 md:!px-3" x-bind:class="!gridView ? 'max-md:hidden' : ''" data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'albums'} })">Manage folder</x-tool-button>
                @endif
            </div>
        </div>
        <div x-show="gridView" class="flex justify-center">
            <div class="flex flex-col justify-center w-full md:w-10/12 justify-items-center">
                <x-grid>
                    <x-slot name="header">
                        <div>
                            <form class="flex flex-row flex-wrap items-end gap-3 mx-3" wire:submit.prevent="filter" data-testid="toolbar-grid">
                                <div class="flex flex-col w-full max-w-xl md:flex-1">
                                    <label class="text-xs opacity-80">{{ $collectionType === 'albums' ? 'Search this folder and below' : 'Tags' }}</label>
                                    <div class="flex">
                                        <input class="flex-1 min-w-0 py-0 text-sm rounded-r-none h-11 md:h-8" type="text" wire:model='tags' data-testid="folder-search">
                                        <x-tool-button type="submit" class="-ml-px rounded-l-none">Search</x-tool-button>
                                    </div>
                                </div>
                                @if($collectionType === 'albums')
                                    {{-- Which images the page lists. Only that: the tree, the folder actions and the rights are the same in both views. A search always covers the whole tree. --}}
                                    <div class="flex flex-col" x-data="subfolderView({{ request()->has('view') ? 'true' : 'false' }})" data-testid="subfolder-view-switch">
                                        <span class="text-xs opacity-80">Show</span>
                                        <div class="flex flex-row">
                                            <x-tool-button class="rounded-r-none" data-testid="view-folder" x-on:click="choose('folder')" :class="$subfolderView !== 'all' ? '!bg-accent !text-on-accent' : ''">This folder</x-tool-button>
                                            <x-tool-button class="-ml-px rounded-l-none" data-testid="view-all" x-on:click="choose('all')" :class="$subfolderView === 'all' ? '!bg-accent !text-on-accent' : ''">With subfolders</x-tool-button>
                                        </div>
                                    </div>
                                    {{-- Phones have no left bar with the folder tree: this opens it as a modal where a tap opens the folder. --}}
                                    <x-tool-button class="md:hidden" data-testid="phone-folders" wire:click="$dispatch('openModal', {component: 'modal.album.folder-browser', arguments: {folderId: {{ $collectionID }}}})">Select Folder</x-tool-button>
                                @endif
                                <x-tool-button x-on:click="changeSelectMode" x-bind:class="$wire.editMode ? '!bg-accent !text-on-accent' : ''" data-testid="select-images">Select images</x-tool-button>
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

                    @if($this->showsSubfolderCards() && $this->subfolders->isNotEmpty())
                        <h2 class="col-span-full text-lg font-semibold text-ink" data-testid="subfolders-heading">Subfolders</h2>
                        @foreach ($this->subfolders->take(\App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX) as $subfolder)
                            <x-folder-card :album="$subfolder" wire:key="subfolder-{{ $subfolder->id }}" />
                        @endforeach
                        @if($this->subfolders->count() > \App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX)
                            <div class="col-span-full text-sm opacity-70" data-testid="subfolders-more">Showing the first {{ \App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX }} of {{ $this->subfolderTotal() }} subfolders. The rest are in the folder tree.</div>
                        @endif
                        @if($this->images->isNotEmpty())
                            <h2 class="col-span-full text-lg font-semibold text-ink" data-testid="images-heading">Images</h2>
                        @endif
                    @endif
                    @foreach ($this->images as $key => $image)
                        <x-grid.image-card-button :image="$image" wire:model="selectedImages.{{ $image->uuid }}" owned="{{ $image->owner_id == Auth::user()->id }}" wire:key='grid-{{ $image->uuid }}' x-on:click="onClick('{{ $image->uuid }}', () => $wire.show('{{ $key }}'))">
                            @if(isset($this->subfolderLabels[$image->uuid]))
                                <span class="absolute inset-x-0 bottom-0 px-1 text-xs text-left truncate border-t border-white/20 bg-black/70" data-testid="subfolder-label" title="In {{ $this->subfolderLabels[$image->uuid] }}">{{ $this->subfolderLabels[$image->uuid] }}</span>
                            @endif
                        </x-grid.image-card-button>
                    @endforeach
                    @if($this->images->isEmpty())
                        <div class="p-2 text-sm opacity-70" style="grid-column: 1 / -1" data-testid="no-images">
                            @if(trim((string) $tags) !== '')
                                No images match this search.
                            @elseif($this->showsSubfolderCards() && $this->subfolders->isNotEmpty())
                                This folder has no images of its own. Open a subfolder above, or choose "With subfolders" to see all images below it.
                            @elseif($this->hasSubfolders())
                                No images in this folder or below it yet.
                            @else
                                No images in this {{ $collectionType === 'albums' ? 'folder' : 'category' }} yet.
                            @endif
                        </div>
                    @endif
                    <div style="grid-column: 1 / -1">{{ $this->images->links('pagination.pages') }}</div>
                </x-grid>
            </div>
        </div>

        {{-- The picker for Change Category and Add To Folder (the same one the upload page uses). --}}
        <livewire:modal.upload.collection-selection />

        <div :class="!gridView ? '' : 'collapse'" class="h-full">
            <button wire:click="previousImage" class="absolute z-30 left-0 w-12 md:w-20 h-full @if(!$this->gotPrevious()) bg-control text-ink opacity-50 @else bg-page text-ink hover:bg-control-hover @endif border-l border-y"><</button>
            <button wire:click="nextImage" class="absolute z-30 right-0 w-12 md:w-20 h-full @if(!$this->gotNext()) bg-control text-ink opacity-50 @else bg-page text-ink hover:bg-control-hover @endif border-r border-y">></button>

            <div class="flex flex-col justify-center w-full h-full border-y"  x-on:keyup.left.window="$wire.previousImage()" x-on:keyup.right.window="$wire.nextImage()" x-on:touchstart.passive="touchStart($event)" x-on:touchend.passive="touchEnd($event, () => $wire.nextImage(), () => $wire.previousImage())">
                <div class="flex flex-row justify-center h-full">
                    <div class="flex justify-center flex-grow-0">
                        @if(count($this->images) > 0)
                            <livewire:image classes="flex justify-center h-full" vWidth="w-10/12" hWidth="w-3/4" :image="$this->images[$count]"/>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
