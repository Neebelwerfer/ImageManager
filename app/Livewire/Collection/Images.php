<?php

namespace App\Livewire\Collection;

use App\Component\CollectionView;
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

    /**
     * Category for every given image of mine (the page sends the ticked ones); null clears it. The result goes to a toast.
     * The ids come from the browser, so the service checks each one again.
     */
    public function setCategoryOfSelected(array $uuids, ?int $categoryId = null)
    {
        if ($uuids === []) {
            return $this->toast('Select some images first.', 'info');
        }

        try {
            $result = app(BulkImageService::class)->setCategory(Auth::user(), $uuids, $categoryId);
        } catch (ModelNotFoundException) {
            return $this->toast('That category was not found.', 'error');
        }

        $summary = BulkImageService::summary($result, $categoryId === null ? 'now have no category' : 'moved to the category', 'already like that');
        $this->finishBulkAction($summary);
    }

    /** Adds every selected image of mine to one folder; they stay in their other folders. */
    public function addSelectedToFolder(array $uuids, int $albumId)
    {
        if ($uuids === []) {
            return $this->toast('Select some images first.', 'info');
        }

        try {
            $result = app(BulkImageService::class)->addToFolder(Auth::user(), $uuids, $albumId);
        } catch (AuthorizationException) {
            return $this->toast('You may not add images to that folder.', 'error');
        }

        $this->finishBulkAction(BulkImageService::summary($result, 'added to the folder', 'already in the folder'));
    }

    private function finishBulkAction(array $summary): void
    {
        $this->selectedImages = array_map(fn () => false, $this->selectedImages);
        $this->toast($summary['message'], $summary['kind']);
    }

    private function toast(string $message, string $kind): void
    {
        $this->dispatch('toast', message: $message, kind: $kind);
    }
    public function deleteSelected()
    {
        $countNotDeleted = 0;
        foreach($this->selectedImages as $uuid => $selected)
        {
            if(!$selected) continue;

            $imageService = app(ImageService::class);
            $image = Image::ownedBy(Auth::id())->find($uuid);
            if($image !== null && $imageService->canDeleteImage(Auth::user(), $image))
            {
                $imageService->deleteImage($image);
                unset($this->selectedImages[$uuid]);
            }
            else
            {
                $countNotDeleted++;
            }
        }
        if($countNotDeleted > 0)
        {

        }
    }

    public function filter()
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
        $images = Tags::sortTags($query, $this->tags)->paginate(20);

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
