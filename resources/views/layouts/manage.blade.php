<x-app-layout>
    @php
        // One list for the phone tabs and the left bar.
        $links = [
            ['label' => 'Folders', 'url' => route('manage.albums')],
            ['label' => 'Categories', 'url' => route('manage.categories')],
        ];
    @endphp
    <x-phone-tabs :links="$links" />

    <div class="flex flex-row flex-grow min-h-full">
        <x-sidebar>
            @foreach ($links as $link)
                <x-sidebar.link-button route="{{ $link['url'] }}">{{ $link['label'] }}</x-sidebar.link-button>
            @endforeach
        </x-sidebar>

        <div class="flex justify-center flex-grow">
            <div class="flex flex-col flex-grow-0 w-full">
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
