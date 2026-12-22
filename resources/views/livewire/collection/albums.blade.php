<div class="flex justify-center w-full h-full">
    <x-grid class="w-full md:w-10/12">
        <x-slot name="header">
            <div class="flex flex-row items-end justify-between gap-2 mx-2">
                <div class="flex flex-col">
                    <div>
                        <label for="name" class="">Name</label>
                    </div>
                    <div>
                        <input type="text" class=" form-control" wire:model.live="name" placeholder="Folder name..."/>
                    </div>
                </div>
                <x-button class="self-end px-4 whitespace-nowrap h-fit" wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {'type': 'album'} })">Create Folder</x-button>
            </div>

        </x-slot>
        @if($albums->isEmpty())
            <div class="flex items-center justify-center w-full h-full">
                <h1 class="text-2xl font-semibold leading-tight text-ink ">No folders found</h1>
            </div>
        @else
            @foreach ($albums as $album)
                @if($album->owner_id !== Auth::id() && !($sharedHeadingShown ?? false))
                    @php($sharedHeadingShown = true)
                    <h2 class="col-span-full text-lg font-semibold text-ink ">Shared with me</h2>
                @endif
                <x-folder-card :album="$album" :path="$parentPaths[$album->id] ?? ''" wire:key="folder-{{ $album->id }}" />
            @endforeach
        @endif
        <div style="grid-column: 1 / -1">{{ $albums->links('pagination.pages') }}</div>
    </x-grid>
</div>
