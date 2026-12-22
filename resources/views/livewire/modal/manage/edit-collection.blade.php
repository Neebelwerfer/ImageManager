<x-modal>
    <x-slot name="title">
        {{ $collectionType === 'album' ? 'Manage folder' : 'Edit ' . $collectionType }}
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-col gap-4">
            @if($this->mayRename())
                <form wire:submit.prevent="save">
                    <div class="flex flex-col">
                        <label for="name" class="">Name</label>
                        <input type="text" class="text-black form-control" wire:model="name" placeholder="Name..." data-testid="folder-name-input"/>
                        @error('name') <span class="text-red-500" data-testid="edit-error">{{ $message }}</span> @enderror
                    </div>
                </form>
            @else
                <p>{{ $name }}</p>
                @error('name') <span class="text-red-500" data-testid="edit-error">{{ $message }}</span> @enderror
            @endif

            @if($this->mayMove())
                <div>
                    <x-tool-button data-testid="move-folder" wire:click="$dispatch('openModal', {component: 'modal.album.move-folder', arguments: {'folderId': {{ (int) $this->collection->id }} } })">Move to...</x-tool-button>
                </div>
            @endif

            {{-- Who is in the folder; for a subfolder it shows the root's people, read-only. --}}
            @if($collectionType === 'album' && $this->collection !== null)
                <livewire:modal.album.participants :album-id="(int) $this->collection->id" :key="'people-' . $this->collection->id" />
            @endif
        </div>
    </x-slot>

    <x-slot name="buttons">
        <div class="flex flex-row justify-between w-full gap-2">
            <span>
            @if($this->mayRename())
                <x-button wire:click="save" data-testid="folder-save">Save</x-button>
            @endif
            <x-button wire:click="$dispatch('closeModal')">{{ $this->mayRename() ? 'Cancel' : 'Close' }}</x-button>
            @if($this->mayDelete())
            <button class="p-1 mt-4 bg-red-700 border rounded btn dark:bg-red-700 hover:bg-gray-400 hover:dark:bg-gray-500" data-testid="edit-delete" wire:confirm="{{ $this->deleteConfirmText() }}" wire:click="delete">Delete</button>
            @endif
            </span>
        </div>
    </x-slot>
</x-modal>