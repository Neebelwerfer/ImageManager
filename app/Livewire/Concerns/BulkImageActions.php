<?php

namespace App\Livewire\Concerns;

use App\Models\Image;
use App\Services\BulkImageService;
use App\Services\ImageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

/**
 * The Options menu of the image grids (Images page, folder and category pages): category, folder and delete for the ticked
 * images. The page needs `updateImages()` (the grid reloads its list; ticks live in the browser); every id is checked again by the service.
 */
trait BulkImageActions
{
    /** Said after an action that cut a very long selection (empty otherwise); only lives for the one request. */
    protected string $selectionCutNote = '';

    /** @return array<int, mixed> at most BulkImageService::MAX_IDS_PER_ACTION distinct ids; the cut is remembered for the toast */
    protected function limitSelection(array $uuids): array
    {
        $distinct = array_values(array_unique(array_filter($uuids, 'is_string')));
        $cut = count($distinct) - BulkImageService::MAX_IDS_PER_ACTION;
        $this->selectionCutNote = $cut > 0 ? ' Only the first ' . BulkImageService::MAX_IDS_PER_ACTION . ' were handled: select the rest and do it again.' : '';

        return array_slice($distinct, 0, BulkImageService::MAX_IDS_PER_ACTION);
    }

    /**
     * Category for every given image of mine (the page sends the ticked ones); null clears it. The result goes to a toast.
     * The ids come from the browser, so the service checks each one again.
     */
    public function setCategoryOfSelected(array $uuids, ?int $categoryId = null)
    {
        $uuids = $this->limitSelection($uuids);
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
        $uuids = $this->limitSelection($uuids);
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

    /** Details deleted an image (event imageDeleted): the open list reloads. */
    #[On('imageDeleted')]
    public function imageDeletedInDetails()
    {
        $this->updateImages();
    }

    protected function finishBulkAction(array $summary): void
    {
        $this->toast($summary['message'] . $this->selectionCutNote, $summary['kind']);
        $this->updateImages();
    }

    protected function toast(string $message, string $kind): void
    {
        $this->dispatch('toast', message: $message, kind: $kind);
    }
    /** Moves the given (ticked) images of mine to Recently deleted. Images that are not mine (shared ones) are left alone. */
    public function deleteSelected(array $uuids = [])
    {
        $uuids = $this->limitSelection($uuids);
        $deleted = 0;
        $left = 0;
        foreach(array_unique(array_filter($uuids, fn ($uuid) => is_string($uuid) && Str::isUuid($uuid))) as $uuid)
        {
            $imageService = app(ImageService::class);
            $image = Image::ownedBy(Auth::id())->find($uuid);
            if($image !== null && $imageService->canDeleteImage(Auth::user(), $image))
            {
                $imageService->deleteImage($image);
                $deleted++;
            }
            else
            {
                $left++;
            }
        }

        if($deleted === 0 && $left === 0) return $this->toast('Select some images first.', 'info');

        $message = $deleted . ($deleted === 1 ? ' image' : ' images') . ' moved to Recently deleted.';
        if($left > 0) $message .= ' ' . $left . ($left === 1 ? ' was' : ' were') . ' not yours and stayed.';
        $this->toast($message . $this->selectionCutNote, $left > 0 ? 'info' : 'success');
        $this->updateImages();
    }
}
