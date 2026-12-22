<x-app-layout>

    @if(isset($header))
        <x-slot name="header">
            {{ $header }}
        </x-slot>
    @endif

    <x-phone-tabs :links="[
        ['label' => 'Images', 'url' => route('collection'), 'exact' => true],
        ['label' => 'Categories', 'url' => route('collection.category')],
        ['label' => 'Folders', 'url' => route('collection.album')],
    ]" />

    <div class="flex flex-row flex-grow">
        <x-sidebar>
            <x-sidebar.link-button route="{{ route('collection.album') }}">Folders</x-sidebar.button>
            <li class="px-1"><livewire:collection.folder-tree /></li>
            <x-sidebar.link-button route="{{ route('collection.category') }}">Categories</x-sidebar.button>
            <x-sidebar.link-button route="{{ route('collection') }}">Images</x-sidebar.button>
        </x-sidebar>

        <div class="flex justify-center w-full">
            <div class="flex flex-col flex-grow-0 w-full">
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
