<x-modal>
    <x-slot name="title">
        {{ $type === 'album' ? 'Choose a folder' : $type }}
    </x-slot>

    <x-slot name="content">
        @if($type === 'album')
            {{-- The key changes when the folders change, so the tree starts again from the new list (after creating one). --}}
            <x-folder-picker :folders="$this->folders" wire:key="folders-{{ md5(json_encode($this->folders)) }}"
                x-on:folder-picked="$wire.selectEntry($event.detail.id)"
                x-on:folder-add="$wire.$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {type: 'album', parentId: $event.detail.parentId}})" />
        @elseif ($this->entries->count() > 0)
        <div class="grid w-full grid-cols-3 gap-2 overflow-y-auto rounded max-h-64">
                @foreach ($this->entries as $entry)
                    <button class="flex items-center justify-center w-full h-full p-2 border rounded @if($entry->owner_id == Auth::user()->id) bg-control text-ink @else bg-cyan-700/80 text-white @endif hover:bg-control-hover" wire:click="selectEntry({{ $entry->id }})">
                        {{ $entry->name }}
                    </button>
                @endforeach
            </div>
        @endif
        @if($this->noneOption)
            <x-button wire:click="selectEntry(-1)">None</x-button>
        @endif
    </x-slot>

    <x-slot name="buttons">
        <x-button wire:click="closeModal">Close</x-button>
        @if($type === 'album')
            <x-button wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {type: 'album'}})">New top-level folder</x-button>
        @else
            <x-button wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {type: '{{ $type }}'}})">Create {{ $type }}</x-button>
        @endif
    </x-slot>
</x-modal>