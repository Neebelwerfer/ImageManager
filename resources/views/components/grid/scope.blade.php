@props(['config', 'bulkPickers' => true])

{{-- The Alpine root of an endless grid page (resources/js/Images/ImageGrid.js): the toolbar, the cards and Single view go inside,
     so they all talk to the one grid. The page's Livewire component builds `config` (trait App\Livewire\Concerns\EndlessGrid) and
     reloads the grid with the `grid-reload` event. With bulkPickers, the category and folder pickers of the bulk Options answer here. --}}
<div {{ $attributes }} x-data="imageGrid({{ \Illuminate\Support\Js::from($config) }})"
     x-on:grid-reload.window="reload($event.detail)"
     @if($bulkPickers)
     x-on:grid-category-picked.window="applyCategory($event.detail?.selection)"
     x-on:grid-folder-picked.window="applyAlbum($event.detail?.selection)"
     @endif
>
    {{ $slot }}
</div>
