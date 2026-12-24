<x-modal>
    <x-slot name="title">Select Folder</x-slot>

    <x-slot name="content">
        {{-- Tapping a name opens the folder; the page change takes the modal away (closing it by hand at the same moment makes the tree re-draw after it is gone). The + makes a subfolder there, in a modal on top of this one. --}}
        <x-folder-picker wire:key="tree-{{ $treeVersion }}" :folders="$folders" mode="open" :here-id="$folderId" :open-url="route('collection.type.show', ['albums', '__ID__'])"
            x-on:folder-add="$wire.$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {type: 'album', parentId: $event.detail.parentId}})" />
    </x-slot>

    <x-slot name="buttons">
        <x-button wire:click="closeModal">Close</x-button>
        <a href="{{ route('collection.album') }}" wire:navigate class="inline-flex items-center p-1 mt-4 border rounded min-h-11 md:min-h-0 bg-control text-ink border-line-strong hover:bg-control-hover" data-testid="all-folders-link">All folders</a>
    </x-slot>
</x-modal>