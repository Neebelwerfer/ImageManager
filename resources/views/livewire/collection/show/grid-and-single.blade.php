<div class="relative w-full">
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

    <div class="relative flex flex-col" x-data="imageGrid({{ \Illuminate\Support\Js::from($gridConfig) }})"
         x-on:grid-reload.window="reload($event.detail?.params ?? null, { keepExtent: !!$event.detail?.keepExtent, clearSelection: !!$event.detail?.clearSelection })"
         x-on:category-images-page.camel.window="applyCategory($event.detail?.selection)"
         x-on:album-images-page.camel.window="applyAlbum($event.detail?.selection)">
        {{-- One top row: Up (or Back) on the left, the folder's own button on the right. Search, the views and selecting sit in the sticky bar right above the grid. --}}
        <div class="flex flex-row items-center justify-between w-full gap-2 px-4 pt-2 pb-2 mx-auto md:w-10/12" data-testid="toolbar-images">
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
            <div class="flex flex-row justify-end gap-2" data-testid="toolbar-collection">
                {{-- Everyone with access can open it: rename, move and delete only for those who may; the people (and Leave) for all. --}}
                @if($collectionType === 'categories')
                    <x-tool-button class="!px-2 md:!px-3" data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'categories'} })">Edit category</x-tool-button>
                @else
                    <x-tool-button class="!px-2 md:!px-3" data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'albums'} })">Manage folder</x-tool-button>
                @endif
            </div>
        </div>
        <div class="flex justify-center">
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
                                <x-grid.selection-bar />
                                <x-tool-button x-on:click="openFirstVisible()" x-show="listReady && ids.length > 0" x-cloak data-testid="open-single">Single View</x-tool-button>
                                <span class="ml-auto text-sm opacity-80" data-testid="grid-total" x-show="listReady" x-cloak x-text="total + (total === 1 ? ' image' : ' images')"></span>
                            </form>
                        </div>
                    </x-slot>

                    @if($this->showsSubfolderCards() && $this->subfolders->isNotEmpty())
                        <h2 class="text-lg font-semibold col-span-full text-ink" data-testid="subfolders-heading">Subfolders</h2>
                        @foreach ($this->subfolders->take(\App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX) as $subfolder)
                            <x-folder-card :album="$subfolder" wire:key="subfolder-{{ $subfolder->id }}" />
                        @endforeach
                        @if($this->subfolders->count() > \App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX)
                            <div class="text-sm col-span-full opacity-70" data-testid="subfolders-more">Showing the first {{ \App\Livewire\Collection\Show\Collection::SUBFOLDER_CARDS_MAX }} of {{ $this->subfolderTotal() }} subfolders. The rest are in the folder tree.</div>
                        @endif
                        <h2 class="text-lg font-semibold col-span-full text-ink" data-testid="images-heading" x-show="ids.length > 0" x-cloak>Images</h2>
                    @endif
                    <x-grid.endless-cards :empty="$this->emptyMessage()" />
                </x-grid>
            </div>
        </div>

        {{-- The picker for Change Category and Add To Folder (the same one the upload page uses). --}}
        <livewire:modal.upload.collection-selection />
        <x-grid.single-view />
    </div>
</div>
