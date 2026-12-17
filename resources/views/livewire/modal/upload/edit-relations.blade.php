<x-modal>
    <x-slot name="title">
        {{ $type }}
    </x-slot>

    <x-slot name="content">
        @if ($this->entries->count() > 0)
        <div class="grid w-full grid-cols-3 gap-2 overflow-y-auto rounded max-h-64">
                @foreach ($this->entries as $entry)
                    <button class="flex items-center justify-center w-full h-full p-2 border rounded @if($entry->owner_id == Auth::user()->id) bg-slate-600 @else bg-cyan-700/80 @endif hover:bg-slate-500" wire:click="selectEntry({{ $entry->id }})">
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
        <x-button wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {type: '{{ $type }}'}})">Create {{ $type }}</x-button>
    </x-slot>
</x-modal>
