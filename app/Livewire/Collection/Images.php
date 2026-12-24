<?php

namespace App\Livewire\Collection;

use App\Livewire\Concerns\BulkImageActions;
use App\Services\ImageListService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.collection')]
class Images extends Component
{
    use BulkImageActions;

    #[Url('tags', except:'')]
    public $tags = '';

    // "Unsorted" is a filter, not an album: my images that are in no album (U10).
    #[Url('unsorted', except: false)]
    public bool $unsorted = false;

    // Shared images (in albums shared with me) only show when asked for (U7).
    #[Url('shared', except: false)]
    public bool $includeShared = false;



    /** A new search or filter: the grid asks for its list again (the browser listens for grid-reload). */
    public function filter()
    {
        $this->dispatch('grid-reload', params: $this->gridParams(), clearSelection: true);
    }

    /** What the grid sends to the list and cards endpoints. */
    private function gridParams(): array
    {
        return ['source' => 'images', 'tags' => ImageListService::cleanTags($this->tags), 'unsorted' => $this->unsorted, 'shared' => $this->includeShared];
    }

    public function updateImages()
    {
        // The grid reloads its own list; nothing is kept on the server.
        $this->dispatch('grid-reload', keepExtent: true, clearSelection: true);
    }
    public function render()
    {
        return view('livewire.collection.images', ['gridConfig' => [
            'listUrl' => route('grid.list'), 'cardsUrl' => route('grid.cards'), 'thumbnailUrl' => url('thumbnail') . '/', 'imageUrl' => url('images') . '/',
            'params' => $this->gridParams(),
            'chunkSize' => ImageListService::CARD_CHUNK_SIZE, 'userId' => auth()->id(),
        ]]);
    }
}
