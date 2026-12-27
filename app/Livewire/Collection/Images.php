<?php

namespace App\Livewire\Collection;

use App\Livewire\Concerns\BulkImageActions;
use App\Livewire\Concerns\EndlessGrid;
use App\Livewire\Concerns\SortsImages;
use App\Services\ImageListService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.collection')]
class Images extends Component
{
    use BulkImageActions, EndlessGrid, SortsImages;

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
        $this->reloadGridWithNewList();
    }

    /** What the grid sends to the list and cards endpoints. */
    protected function gridParams(): array
    {
        return ['source' => 'images', 'tags' => ImageListService::cleanSearch($this->tags), 'unsorted' => $this->unsorted, 'shared' => $this->includeShared] + $this->sortParams();
    }

    public function render()
    {
        return view('livewire.collection.images', ['gridConfig' => $this->gridConfig()]);
    }
}
