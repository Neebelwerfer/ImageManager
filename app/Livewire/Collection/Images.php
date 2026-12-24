<?php

namespace App\Livewire\Collection;

use App\Component\CollectionView;
use App\Livewire\Concerns\BulkImageActions;
use App\Models\Image;
use App\Models\Tags;
use App\Services\BulkImageService;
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

    public $editMode = false;
    public $selectedImages = [];

    public function filter()
    {
        $this->updateImages();
    }

    public function updateImages()
    {
        unset($this->images);
    }

    #[Computed()]
    public function images()
    {
        $query = $this->includeShared ? Image::visibleTo(Auth::id()) : Image::ownedBy(Auth::id());
        if($this->unsorted) {
            $query->whereDoesntHave('albums');
        }
        $images = Tags::sortTags($query, $this->tags)->orderBy('images.created_at')->orderBy('images.uuid')->paginate(20);

        $this->selectedImages = [];
        foreach($images->items() as $image)
        {
            $this->selectedImages[$image->uuid] = false;
        }

        return $images;
    }

    public function mount()
    {

    }

    public function render()
    {
        return view('livewire.collection.images');
    }
}
