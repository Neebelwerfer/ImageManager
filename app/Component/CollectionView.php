<?php

namespace App\Component;

use App\Services\ImageListService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The folder and category pages. Since M10 the images are not rendered here: the endless grid in the browser asks the list
 * endpoints (ImageListService) and this page only holds the toolbar state (search text, view) and tells the grid to reload.
 */
#[Layout('layouts.collection')]
abstract class CollectionView extends Component
{
    #[Url('tags', except:'')]
    public $tags = '';

    #[Locked()]
    public $collectionType;

    /** What the grid sends to the list and cards endpoints (see ImageGridController). */
    abstract protected function gridParams(): array;

    /** A new search: the grid asks for its list again (the browser listens for grid-reload). */
    public function filter()
    {
        $this->dispatch('grid-reload', params: $this->gridParams(), clearSelection: true);
    }

    public function goBack()
    {
        return redirect()->route('collection');
    }

    /** The list changed (a bulk action, a delete, a folder change): the grid reloads and keeps as many cards as it showed. */
    public function updateImages()
    {
        $this->dispatch('grid-reload', params: $this->gridParams(), keepExtent: true, clearSelection: true);
    }

    public function render()
    {
        return view('livewire.collection.show.grid-and-single', [
            'gridConfig' => [
                'listUrl' => route('grid.list'), 'cardsUrl' => route('grid.cards'),
                'thumbnailUrl' => url('thumbnail') . '/', 'imageUrl' => url('images') . '/',
                'params' => $this->gridParams(),
                'chunkSize' => ImageListService::CARD_CHUNK_SIZE, 'userId' => auth()->id(),
            ],
        ]);
    }
}
