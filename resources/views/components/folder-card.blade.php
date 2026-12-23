@props(['album', 'path' => ''])

{{-- One folder as a card: cover image of its own images, name, and counts. Used on the Folders page only.
     `path` = the names above it ("Family / 2025"), shown after a search; the page builds every path in one query. --}}
<x-grid.image-card {{ $attributes }} :image="$album->coverImage()" owned="{{ $album->owner_id == Auth::id() }}" route="{{ route('collection.type.show', ['albums', $album->id]) }}" data-testid="folder-card">
    <div class="absolute inset-0 flex flex-col justify-end">
        <div class="flex flex-col items-center w-full min-w-0 px-1 text-center break-words border-t border-white/20 bg-black/70">
            @if($path !== '')
                <span class="max-w-full text-xs truncate opacity-70" data-testid="folder-card-path">{{ $path }}</span>
            @endif
            <span class="max-w-full line-clamp-2" title="{{ $album->name }}">{{ $album->name }}</span>
            <span class="text-xs opacity-80" data-testid="folder-card-counts">{{ $album->children_count }} {{ \Illuminate\Support\Str::plural('folder', $album->children_count) }} · {{ $album->images_count }} {{ \Illuminate\Support\Str::plural('image', $album->images_count) }}</span>
            @if($album->owner_id !== Auth::id())
                <span class="max-w-full text-xs text-teal-300 line-clamp-2">shared by {{ $album->owner->name }} ({{ $album->owner->email }})</span>
            @endif
        </div>
    </div>
</x-grid.image-card>
