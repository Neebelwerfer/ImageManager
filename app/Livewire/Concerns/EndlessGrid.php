<?php

namespace App\Livewire\Concerns;

use App\Services\ImageListService;
use Livewire\Attributes\Locked;

/**
 * A Livewire page that shows the endless image grid (M10): Images, the folder and category pages, Recently deleted.
 * The page keeps only its toolbar state; the grid in the browser asks the list endpoints itself (ImageGridController).
 * This builds the grid's config for the view (passed as `gridConfig` to `<x-grid.scope :config="$gridConfig">`) and tells the grid to reload.
 */
trait EndlessGrid
{
    /**
     * The params the grid was last GIVEN (first render, or the last search/filter/view change). The page's own fields change
     * with every request (the search box is sent along with a bulk action before it is submitted), but the grid's config
     * attribute must not: a changed attribute makes Alpine build a new grid and drop its ticks and extent.
     */
    #[Locked]
    public ?array $shownParams = null;

    /** What the grid sends to the list and cards endpoints (source, id, tags, view, ...). */
    abstract protected function gridParams(): array;

    /** What this page's grid does differently (another thumbnailUrl, `details` => false, `alwaysSelect` => true). */
    protected function gridOptions(): array
    {
        return [];
    }

    /** The config of resources/js/Images/ImageGrid.js. */
    protected function gridConfig(): array
    {
        return array_merge([
            'listUrl' => route('grid.list'), 'cardsUrl' => route('grid.cards'),
            'thumbnailUrl' => url('thumbnail') . '/', 'imageUrl' => url('images') . '/',
            'params' => $this->shownParams ??= $this->gridParams(),
            // The server fixes how many ids one cards request may carry; the grid takes the number from here.
            'chunkSize' => ImageListService::CARD_CHUNK_SIZE, 'userId' => auth()->id(),
        ], $this->gridOptions());
    }

    /** A new list (search, filter, view): the grid takes these params, starts at the top and drops the ticks. */
    protected function reloadGridWithNewList(): void
    {
        $this->shownParams = $this->gridParams();
        $this->dispatch('grid-reload', params: $this->shownParams, clearSelection: true);
    }

    /**
     * The list changed (a bulk action, a delete, a folder change): the grid asks again with its OWN params and keeps as many
     * cards as it showed. Never the server's params: they hold search text that was typed but not submitted.
     */
    public function updateImages()
    {
        $this->dispatch('grid-reload', keepExtent: true, clearSelection: true);
    }
}
