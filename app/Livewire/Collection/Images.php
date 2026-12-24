<?php

namespace App\Livewire\Collection;

use App\Component\CollectionView;
use App\Livewire\Concerns\BulkImageActions;
use App\Models\Image;
use App\Models\Tags;
use App\Services\BulkImageService;
use App\Services\ImageListService;
use App\Services\ImageService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Attributes\Js;
use Livewire\WithPagination;

#[Layout('layouts.collection')]
class Images extends Component
{
    use WithPagination;
    use BulkImageActions;

    #[Url('tags', except:'')]
    public $tags = '';
    public $minRating = 0;

    // "Unsorted" is a filter, not an album: my images that are in no album (U10).
    #[Url('unsorted', except: false)]
    public bool $unsorted = false;

    // Shared images (in albums shared with me) only show when asked for (U7).
    #[Url('shared', except: false)]
    public bool $includeShared = false;

    public $showOptions = false;
    public $collection;


    /** A new search or filter: the grid asks for its list again (the browser listens for grid-reload). */
    public function filter()
    {
        $this->dispatch('grid-reload', params: $this->gridParams());
    }

    /** What the grid sends to the list and cards endpoints. */
    private function gridParams(): array
    {
        return ['source' => 'images', 'tags' => trim((string) $this->tags), 'unsorted' => $this->unsorted, 'shared' => $this->includeShared];
    }

    public function updateImages()
    {
        // The grid reloads its own list; nothing is kept on the server.
        $this->dispatch('grid-reload', keepExtent: true, clearSelection: true);
    }
    public function mount()
    {

    }

    public function render()
    {
        return view('livewire.collection.images', ['gridConfig' => [
            'listUrl' => route('grid.list'), 'cardsUrl' => route('grid.cards'), 'thumbnailUrl' => url('thumbnail') . '/', 'imageUrl' => url('images') . '/',
            'params' => $this->gridParams(),
        ]]);
    }
}
