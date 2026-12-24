@props(['buttonLabel' => 'Select images', 'actions' => true])

{{-- The selection controls of an endless grid page: the button that turns select mode on and, while it is on, how many are
     ticked, Select all N / Clear, and the Options menu (category, folder, delete). Lives inside the page's x-data="imageGrid(...)".
     `actions` = false hides Options (a page with its own actions). --}}
<x-tool-button x-on:click="toggleSelectMode()" x-bind:class="selectMode ? '!bg-accent !text-on-accent' : ''" data-testid="select-images">{{ $buttonLabel }}</x-tool-button>
<template x-if="selectMode">
    <div class="flex flex-row flex-wrap items-center w-full gap-2" data-testid="selection-bar">
        <span class="text-sm" data-testid="selection-count" x-text="selectedCount + ' selected'"></span>
        <x-tool-button x-show="!allSelected()" x-on:click="selectAllMatching()" data-testid="select-all"><span x-text="'Select all ' + ids.length"></span></x-tool-button>
        <x-tool-button x-show="selectedCount > 0" x-on:click="clearSelection()" data-testid="clear-selection">Clear</x-tool-button>
        @if($actions)
            <x-dropdown align="left">
                <x-slot name="trigger">
                    <x-tool-button data-testid="options">Options</x-tool-button>
                </x-slot>
                <x-slot name="content">
                    <div class="flex flex-col mx-0.5">
                        <button type="button" data-testid="bulk-category" :disabled="selectedCount === 0" class="p-1 bg-control border rounded border-line-strong hover:bg-control-hover disabled:opacity-50"
                                x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: {type: 'category', noOption: true, event: 'ImagesPage'}})">Change Category</button>
                        <button type="button" data-testid="bulk-folder" :disabled="selectedCount === 0" class="p-1 bg-control border rounded border-line-strong hover:bg-control-hover disabled:opacity-50"
                                x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: {type: 'album', event: 'ImagesPage'}})">Add To Folder</button>
                        <button type="button" data-testid="bulk-delete" :disabled="selectedCount === 0" class="p-1 text-white bg-red-700 border rounded border-line-strong hover:bg-red-400 disabled:opacity-50"
                                x-on:click="deleteSelected()">Delete</button>
                    </div>
                </x-slot>
            </x-dropdown>
        @endif
    </div>
</template>