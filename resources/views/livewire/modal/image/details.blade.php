<x-modal>
    <x-slot name="content">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-4 md:flex-row">
                <img src="{{ url('thumbnail/'.$image->uuid) }}" alt="{{ $image->name }}" class="object-scale-down w-auto shrink-0 max-h-64">

                <ol class="flex-1 min-w-0 space-y-1 md:min-w-56">
                    <li class="flex items-center gap-2 pb-1 font-semibold border-b border-black">
                        <span>
                            @if(!$this->isOwner)
                                {{-- categories are private to the image owner --}}
                            @elseif(isset($image->category))
                                Category: {{ $image->category->name }}
                            @else
                                No Category
                            @endif
                        </span>
                        @if($this->isOwner)
                        <x-button class="!mt-0 !py-0 !px-2 text-sm" wire:click="$dispatch('openModal', {component: 'modal.upload.edit-relations', arguments: {type: 'category', noneOption: true }})">Edit</x-button>
                        @endif
                    </li>
                    <li>Width x Height: {{ $image->width }}x{{ $image->height }}</li>
                    <li>Format: .{{ $image->format }}</li>
                    {{-- M14: the camera's clock time as it was written, or a note when the file has none; and when it was uploaded (Pi's local time). --}}
                    <li data-testid="taken-at">Taken: {{ $image->taken_at_source === \App\Models\Image::TAKEN_AT_FROM_ADDED ? 'Not recorded in the file' : $image->taken_at->format('j M Y, H:i') }}</li>
                    <li data-testid="added-at">Added: {{ $image->created_at->timezone(config('app.local_timezone'))->format('j M Y, H:i') }}</li>
                    <li>Uploaded By: {{ $image->user->name }}@unless($this->isOwner) ({{ $image->user->email }})@endunless</li>
                    <li class="flex flex-wrap items-center gap-x-2" data-testid="rating">
                        <span>Rating:</span>
                        <span class="inline-flex">
                            @foreach (range(\App\Services\RatingService::MIN_STARS, \App\Services\RatingService::MAX_STARS) as $star)
                                <button type="button" class="px-0.5 text-lg leading-none" wire:click="rate({{ $star }})" wire:key="star-{{ $star }}" title="{{ $this->myRating === $star ? 'Clear my rating' : 'Rate ' . $star . ' of ' . \App\Services\RatingService::MAX_STARS }}" data-testid="star-{{ $star }}">{{ $star <= ($this->myRating ?? 0) ? '★' : '☆' }}</button>
                            @endforeach
                        </span>
                    </li>
                </ol>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 pb-1 border-b border-black">
                        <h1 class="font-semibold">Tags</h1>
                        @if($this->isOwner)
                        <x-button class="!mt-0 !py-0 !px-2 text-sm" wire:click="$dispatch('openModal', {component: 'modal.image.add-tag', arguments: {imageUuid: '{{ $image->uuid }}'}})">Add</x-button>
                        @endif
                    </div>
                    <div class="flex flex-wrap content-start gap-1 pt-2 overflow-y-auto max-h-28">
                        @foreach ($this->tags as $tag)
                            <span class="inline-flex items-center gap-1 pl-2 pr-1 border border-line-strong rounded bg-modal-chip text-modal-ink">
                                {{ \Illuminate\Support\Str::ucfirst($tag->name) }}
                                @if($this->isOwner)
                                <button class="px-1 rounded hover:bg-modal-bar" title="Remove tag" wire:click="removeTag({{ $tag->id }})">&times;</button>
                                @endif
                            </span>
                        @endforeach
                    </div>
                </div>

                <div class="min-w-0">
                    <div class="flex items-center gap-2 pb-1 border-b border-black">
                        <h1 class="font-semibold">Folders</h1>
                        @if($this->isOwner)
                        <x-button class="!mt-0 !py-0 !px-2 text-sm" wire:click="$dispatch('openModal', {component: 'modal.upload.edit-relations', arguments: ['album']})">Edit</x-button>
                        @endif
                    </div>
                    <div class="flex flex-wrap content-start gap-1 pt-2 overflow-y-auto max-h-28">
                        @foreach ($this->foldersWithPaths() as ['album' => $album, 'path' => $path])
                            <span class="inline-flex items-center gap-1 pl-2 pr-1 border border-line-strong rounded bg-modal-chip text-modal-ink" data-testid="details-folder">
                                {{ $path }}
                                @if($this->canRemoveFromAlbum($album))
                                <button class="px-1 rounded hover:bg-modal-bar" title="Remove from folder" wire:click="removeAlbum({{ $album->id }})">&times;</button>
                                @endif
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </x-slot>

    <x-slot name="buttons">
        <div class="flex flex-row items-center justify-between w-full gap-2">
            <div class="flex flex-row gap-2">
                <x-button wire:click="closeModal">Close</x-button>
                {{-- data-keep-place: the image page is a full page load, which would otherwise forget the grid's place before its Back link can restore it. --}}
                <x-button wire:confirm='This will redirect you to the image' wire:click="show" data-keep-place>Show Image</x-button>
            </div>
            @if($this->isOwner)
            <x-button variant="danger" wire:confirm="Are your sure you want to delete this image?" wire:click="deleteImage">Delete</x-button>
            @endif
        </div>
    </x-slot>

    <x-slot name="footer">
        <div class="flex flex-row justify-between w-full gap-2 py-1">
            <p>Updated: {{ $image->updated_at->diffForHumans() }}</p>
        </div>
    </x-slot>
</x-modal>
