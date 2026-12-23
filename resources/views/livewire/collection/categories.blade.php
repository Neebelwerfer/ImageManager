<div class="flex justify-center w-full h-full">
    <x-grid class="w-full md:w-10/12">
        <x-slot name="header">
            <div class="flex flex-row justify-between gap-2 ml-2">
                <div class="flex flex-col">
                    <div>
                        <label for="name" class="">Name</label>
                    </div>
                    <div>
                        <input type="text" class=" form-control" wire:model.live="name" placeholder="Name..."/>
                    </div>
                </div>
                <x-button class="self-end px-4 mr-4 h-fit" wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {'type': 'category'} })">Create Category</x-button>
            </div>

        </x-slot>
        @if($categories->isEmpty())
            <div class="flex items-center justify-center w-full h-full">
                <h1 class="text-2xl font-semibold leading-tight text-ink ">No categories found</h1>
            </div>
        @else
            @foreach ($categories as $category)
                <x-grid.image-card :image="$this->getImageFromCategory($category)" owned="{{ $category->owner_id == Auth::user()->id }}" route="{{ route('collection.type.show', [ 'categories', $category->id]) }}">
                    <div class="absolute inset-0 flex items-end">
                        <div class="flex justify-center w-full min-w-0 px-1 text-center break-words border-t border-white/20 bg-black/70">
                        <span class="max-w-full line-clamp-2" title="{{ $category->name }}">{{ $category->name }}</span>
                        </div>
                    </div>
                </x-grid.image-card>
            @endforeach
        @endif
        <div style="grid-column: 1 / -1">{{ $categories->links('pagination.pages') }}</div>
    </x-grid>
</div>
