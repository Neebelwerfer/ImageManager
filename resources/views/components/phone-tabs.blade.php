@props(['links'])

{{-- The sidebar's links as a row of tabs for phones (the sidebar itself is hidden below 768 px). `exact` = only that address
     counts as the current page (the Images page lives at /collection, which every other collection page starts with). --}}
<nav class="flex border-b md:hidden bg-bar border-line" data-testid="phone-tabs">
    @foreach ($links as $link)
        <a href="{{ $link['url'] }}" wire:navigate @if($link['exact'] ?? false) wire:current.exact="!border-link !text-ink font-semibold" @else wire:current="!border-link !text-ink font-semibold" @endif
           class="flex items-center justify-center flex-1 px-2 text-sm border-b-2 border-transparent h-11 text-ink-muted">{{ $link['label'] }}</a>
    @endforeach
</nav>