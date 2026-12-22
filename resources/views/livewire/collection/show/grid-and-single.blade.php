<div class="relative w-full h-full overflow-hidden" x-data="collectionShow($wire.entangle('count'), $wire.entangle('gridView'))">
    @if(isset($collectionName))
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
            @if($collectionType === 'albums')
                <nav class="flex flex-wrap items-center gap-1" data-testid="breadcrumb">
                    <a class="hover:underline" href="{{ route('collection.album') }}" wire:navigate>Folders</a>
                    @foreach($this->breadcrumb as $ancestor)
                        <span class="opacity-60">/</span>
                        <a class="hover:underline" data-testid="breadcrumb-link" href="{{ route('collection.type.show', ['albums', $ancestor->id]) }}" wire:navigate>{{ $ancestor->name }}</a>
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

    <div class="relative flex flex-col h-full" x-data="multiSelect($wire.entangle('selectedImages'))">
        {{-- Row 1: how to look (back, grid or single, Details). Row 2: the folder or category. Search and selecting sit right above the grid. --}}
        <div class="flex flex-row flex-wrap items-end gap-3 px-4 pt-2" data-testid="toolbar-images">
            <x-tool-button wire:click="goBack()" data-testid="back-button">Back</x-tool-button>
            <div class="flex flex-row">
                <x-tool-button id="Grid" class="rounded-r-none" x-on:click="gridView = true" x-bind:class="gridView ? '!bg-slate-400 dark:!bg-gray-500' : ''">Grid</x-tool-button>
                <x-tool-button id="Single" class="rounded-l-none" x-on:click="gridView = false" x-bind:class="!gridView ? '!bg-slate-400 dark:!bg-gray-500' : ''">Single</x-tool-button>
            </div>
            <div class="flex-1"></div>
            {{-- Details sits at the right of this row in single mode; the search and selecting live right above the grid. --}}
            @if(count($this->images) > 0)
                <x-tool-button x-show="!gridView" x-cloak wire:click="$dispatch('openModal', {component: 'modal.image.details', arguments: {imageUuid: '{{ $this->images[$count]->uuid }}', source: '{{ $collectionType }}'}})" data-testid="details-button">Details</x-tool-button>
            @endif
        </div>

        <div class="flex flex-row flex-wrap items-center gap-2 px-4 pt-2 pb-2" data-testid="toolbar-collection">
            <span class="text-sm opacity-70">{{ $collectionType === 'albums' ? 'Folder' : 'Category' }}</span>
            {{-- Everyone with access can open it: rename, move and delete only for those who may; the people (and Leave) for all. --}}
            @if($collectionType === 'categories')
                <x-tool-button data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'categories'} })">Edit category</x-tool-button>
            @else
                <x-tool-button data-testid="edit-folder" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionId': '{{ $collectionID }}', 'collectionType': 'albums'} })">Manage folder</x-tool-button>
            @endif        </div>
        <div x-show="gridView" class="flex justify-center">
            <div class="flex flex-col justify-center w-10/12 justify-items-center">
                <x-grid>
                    <x-slot name="header">
                        <div>
                            <form class="flex flex-row items-end gap-2 mx-3" wire:submit.prevent="filter" data-testid="toolbar-grid">
                                <div class="flex flex-col flex-1">
                                    <label class="text-xs opacity-80">{{ $collectionType === 'albums' ? 'Search this folder and below' : 'Tags' }}</label>
                                    <input class="h-8 text-black" type="text" wire:model='tags' data-testid="folder-search">
                                </div>
                                <x-tool-button type="submit">Search</x-tool-button>
                                <x-tool-button x-on:click="changeSelectMode" x-bind:class="$wire.editMode ? '!bg-gray-500' : ''" data-testid="select-images">Select images</x-tool-button>
                            </form>
                            <template x-if="$wire.editMode">
                                <div class="flex flex-row ml-3">
                                    <x-button class="h-fit" x-on:click='selectAll(true)'  x-show="!allSelected">Select All</x-button>
                                    <x-button class="h-fit" x-on:click='selectAll(false)' x-show="allSelected">Deselect All</x-button>
                                    <x-dropdown class="ml-2" align="left">
                                        <x-slot name="trigger">
                                            <p class="p-1 mt-4 bg-gray-700 border rounded dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500">Options</p>
                                        </x-slot>
                                        <x-slot name="content">
                                            <div class="flex flex-col mx-0.5">
                                                <button class="p-1 bg-gray-700 border rounded border-slate-600 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500">Add To Category</button>
                                                <button class="p-1 bg-gray-700 border rounded border-slate-600 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500">Add To Folder</button>
                                                <button class="p-1 bg-red-700 border rounded border-slate-600 hover:bg-red-400" wire:confirm='Are you sure you want to delete selected images?' wire:click='deleteSelected'>Delete</button>
                                            </div>
                                        </x-slot>
                                    </x-dropdown>
                                </div>
                            </template>
                        </div>
                    </x-slot>

                    @foreach ($this->images as $key => $image)
                        <x-grid.image-card-button :image="$image" wire:model="selectedImages.{{ $image->uuid }}" owned="{{ $image->owner_id == Auth::user()->id }}" wire:key='grid-{{ $image->uuid }}' x-on:click="onClick('{{ $image->uuid }}', () => $wire.show('{{ $key }}'))">
                        </x-grid.image-card-button>
                    @endforeach
                    @if($this->images->isEmpty())
                        <div class="p-2 text-sm opacity-70" style="grid-column: 1 / -1" data-testid="no-images">
                            @if(trim((string) $tags) !== '')
                                No images match this search.
                            @elseif($this->hasSubfolders())
                                No images in this folder yet. Its subfolders are in the folder list on the left.
                            @else
                                No images in this {{ $collectionType === 'albums' ? 'folder' : 'category' }} yet.
                            @endif
                        </div>
                    @endif
                    <div style="grid-column: 1 / -1">{{ $this->images->links('pagination.pages') }}</div>
                </x-grid>
            </div>
        </div>

        <div :class="!gridView ? '' : 'collapse'" class="h-full">
            <button wire:click="previousImage" class="absolute z-30 left-0 w-20 h-full @if(!$this->gotPrevious()) bg-gray-600 @else bg-gray-900 hover:bg-gray-700 @endif border-l border-y"><</button>
            <button wire:click="nextImage" class="absolute z-30 right-0 w-20 h-full @if(!$this->gotNext()) bg-gray-600 @else bg-gray-900 hover:bg-gray-700 @endif border-r border-y">></button>

            <div class="flex flex-col justify-center w-full h-full border-y"  x-on:keyup.left.window="$wire.previousImage()" x-on:keyup.right.window="$wire.nextImage()">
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
