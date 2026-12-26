<x-app-layout>

    @if(isset($header))
        <x-slot name="header">
            {{ $header }}
        </x-slot>
    @endif

    @php
        // One list for both: the phone tabs show it in this order, the left bar in its own (Folders first, with the tree).
        $links = [
            'images' => ['label' => 'Images', 'url' => route('collection'), 'exact' => true],
            'categories' => ['label' => 'Categories', 'url' => route('collection.category')],
            'folders' => ['label' => 'Folders', 'url' => route('collection.album')],
        ];
    @endphp
    <x-phone-tabs :links="$links" />

    <div class="flex flex-row flex-grow">
        <x-sidebar>
            <x-sidebar.link-button route="{{ $links['folders']['url'] }}">{{ $links['folders']['label'] }}</x-sidebar.link-button>
            <li class="px-1"><livewire:collection.folder-tree /></li>
            <x-sidebar.link-button route="{{ $links['categories']['url'] }}">{{ $links['categories']['label'] }}</x-sidebar.link-button>
            <x-sidebar.link-button route="{{ $links['images']['url'] }}">{{ $links['images']['label'] }}</x-sidebar.link-button>
        </x-sidebar>

        <div class="flex justify-center w-full">
            <div class="flex flex-col flex-grow-0 w-full">
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
