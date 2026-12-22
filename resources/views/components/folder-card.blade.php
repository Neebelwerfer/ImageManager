@props(['album', 'path' => ''])

{{-- One folder as a card: cover image of its own images, name, and counts. Used on the Folders page only.
     `path` = the names above it ("Family / 2025"), shown after a search; the page builds every path in one query. --}}
<x-grid.image-card {{ $attributes }} :image="$album->coverImage()" owned="{{ $album->owner_id == Auth::id() }}" route="{{ route('collection.type.show', ['albums', $album->id]) }}" data-testid="folder-card">
    <div class="absolute inset-0 flex flex-col justify-end">
        <div class="flex flex-col items-center w-full px-1 border-t border-gray-700 bg-slate-800/80">
            @if($path !== '')
                <span class="text-xs opacity-70" data-testid="folder-card-path">{{ $path }}</span>
            @endif
            <span>{{ $album->name }}</span>
            <span class="text-xs opacity-80" data-testid="folder-card-counts">{{ $album->children_count }} {{ \Illuminate\Support\Str::plural('folder', $album->children_count) }} · {{ $album->images_count }} {{ \Illuminate\Support\Str::plural('image', $album->images_count) }}</span>
            @if($album->owner_id !== Auth::id())
                <span class="text-xs text-teal-300">shared by {{ $album->owner->name }} ({{ $album->owner->email }})</span>
            @endif
        </div>
    </div>
</x-grid.image-card>
