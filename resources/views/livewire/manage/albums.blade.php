<div class="flex justify-center w-full h-full">
    <div class="flex flex-col w-4/6 h-full gap-2 mt-4 align-top">
        <div>
            <h1 class="text-xl font-semibold leading-tight text-center text-ink ">Folders</h1>
            <div class="flex">
                <span>
                    <label class="block text-sm font-medium text-ink ">Name</label>
                    <input class="px-2 py-1  border rounded" type="text" placeholder="Name..." wire:model="name">
                    <button class="p-1 bg-accent text-on-accent border border-accent rounded" wire:click="create" wire:target="create">Create</button>
                </span>
            </div>
            @error('name') <span class="text-red-500">{{ $message }}</span> @enderror
        </div>

        <div class="flex justify-center w-full min-h-96">
            <x-section class="w-full">
                <div class="w-full">
                    <h1 class="text-xl font-semibold leading-tight text-center text-ink ">Own</h1>
                    <div class="grid w-full grid-flow-row grid-cols-10 gap-2 mx-2">
                        @foreach ($albums as $album)
                            <button class="flex flex-col justify-between p-2 bg-panel border rounded w-fit hover:bg-control-hover" wire:click="$dispatch('openModal', {component: 'modal.manage.edit-collection', arguments: {'collectionType': 'album', 'collectionId': '{{ $album->id }}'} })">
                                <div class="w-full">
                                    @if(($parentPaths[$album->id] ?? '') !== '')<h1 class="text-xs opacity-70">{{ $parentPaths[$album->id] }} /</h1>@endif
                                    <h1>{{ $album->name }}</h1>
                                    <h1>Images: {{ $album->images_count }}</h1>
                                </div>
                            </button>
                        @endforeach
                    </div>
                    <div class="mt-2">{{ $albums->links('pagination.pages') }}</div>
                </div>
            </x-section>
        </div>
    </div>
</div>
