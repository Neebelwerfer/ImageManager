<div class="relative flex flex-col flex-grow h-full">
    <div class="flex flex-row items-center justify-between w-full px-4 pt-3">
        <a href="{{ route('collection') }}" wire:navigate data-keep-place class="px-2 py-1 border rounded bg-control  hover:bg-control-hover ">Back</a>
        <x-button class="!mt-0 px-2" wire:click="$dispatch('openModal', {component: 'modal.image.details', arguments: {imageUuid: '{{ $image->uuid }}'}})">Details</x-button>
    </div>
    <div class="flex justify-center w-full">
        <div class="flex justify-center w-4/5 m-5 cursor-zoom-in" x-data="{ zoom: false }" x-on:click="zoom = true" x-on:keydown.escape.window="zoom = false">
            <img class="object-scale-down max-w-full h-auto" style="max-width: 1920px; max-height: 1080px" src="{{ url('images/'.$image->uuid) }}" alt="{{ $image->name }}">

            {{-- Same enlarge-on-click as the collection grid; fixed so it covers the screen when the page is scrolled. --}}
            @teleport('body')
                <div class="fixed inset-0 z-50 cursor-zoom-out" x-cloak x-show="zoom" x-on:click.stop="zoom = false">
                    <div class="flex justify-center h-full py-2 bg-black">
                        <img class="object-scale-down" style="max-height: 100%; max-width: 100%" src="{{ url('images/'.$image->uuid) }}" alt="{{ $image->name }}">
                    </div>
                </div>
            @endteleport
        </div>
    </div>

    @if (session('status'))
        <x-status-modal>
            <x-slot name="header">
                Status
            </x-slot>
            <div class="@if (session('error')) text-red-500 @endif">
                {{ session('status') }}
                @if (session('error'))
                    {{ session('error_message') }}
                @endif
            </div>
        </x-status-modal>
    @endif
</div>
