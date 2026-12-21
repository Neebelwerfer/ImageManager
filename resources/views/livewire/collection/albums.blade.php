<div class="flex justify-center w-full h-full">
    <x-grid class="w-10/12">
        <x-slot name="header">
            <div class="flex flex-row justify-between gap-2 ml-2">
                <div class="flex flex-col">
                    <div>
                        <label for="name" class="">Name</label>
                    </div>
                    <div>
                        <input type="text" class="text-black form-control" wire:model.live="name" placeholder="Name..."/>
                    </div>
                </div>
                <x-button class="self-end px-4 mr-4 h-fit" wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {'type': 'album'} })">Create Album</x-button>
            </div>

            <div>
                {{ $albums->links() }}
            </div>
        </x-slot>
        @if($albums->isEmpty())
            <div class="flex items-center justify-center w-full h-full">
                <h1 class="text-2xl font-semibold leading-tight text-gray-800 dark:text-gray-200">No albums found</h1>
            </div>
        @else
            @foreach ($albums as $album)
                @if($album->owner_id !== Auth::id() && !($sharedHeadingShown ?? false))
                    @php($sharedHeadingShown = true)
                    <h2 class="col-span-5 text-lg font-semibold text-gray-800 dark:text-gray-200">Shared with me</h2>
                @endif
                <x-grid.image-card :image="$this->getImageFromAlbum($album)" owned="{{ $album->owner_id == Auth::user()->id }}" route="{{ route('collection.type.show', [ 'albums', $album->id]) }}">
                    <div class="absolute inset-0 flex items-end">
                        <div class="flex justify-center w-full border-t border-gray-700 bg-slate-800/80">
                        {{ $album->name }}@if($album->owner_id !== Auth::id()) <span class="ml-1 text-xs text-teal-300">· shared by {{ $album->owner->name }} ({{ $album->owner->email }})</span>@endif
                        </div>
                    </div>
                </x-grid.image-card>
            @endforeach
        @endif
    </x-grid>
</div>
