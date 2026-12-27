{{-- M14: sort by (date taken, date added, my rating) and the direction. The page uses the trait SortsImages and passes its two values. --}}
@props(['sort', 'dir'])
@php
    use App\Support\ImageSort;
    $descending = $dir === ImageSort::DESC;
    $isRating = $sort === ImageSort::RATING;
    $nowText = $isRating ? ($descending ? 'Highest first' : 'Lowest first') : ($descending ? 'Newest first' : 'Oldest first');
    $otherText = $isRating ? ($descending ? 'Lowest first' : 'Highest first') : ($descending ? 'Oldest first' : 'Newest first');
@endphp
<div class="flex items-center gap-1" data-testid="sort-control"
     x-data="sortChoice({{ request()->has('sort') || request()->has('dir') ? 'true' : 'false' }}, @js(ImageSort::SORTS), @js(ImageSort::DIRECTIONS), @js(['sort' => ImageSort::DEFAULT_SORT, 'dir' => ImageSort::DEFAULT_DIRECTION]))">
    <label class="sr-only" for="sort-by">Sort by</label>
    <select id="sort-by" wire:model.live="sort" class="py-0 pr-8 text-sm h-11 md:h-8" data-testid="sort-by">
        @foreach (ImageSort::SORTS as $option)
            <option value="{{ $option }}">{{ ImageSort::label($option) }}</option>
        @endforeach
    </select>
    <x-tool-button wire:click="toggleDirection" data-testid="sort-direction" aria-label="{{ $nowText }}, switch to {{ strtolower($otherText) }}" title="{{ $nowText }}">{{ $descending ? '↓' : '↑' }}</x-tool-button>
</div>
