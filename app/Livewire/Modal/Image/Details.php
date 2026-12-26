<?php

namespace App\Livewire\Modal\Image;

use App\Events\ImageTagEdited;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Services\AlbumService;
use App\Services\CategoryService;
use App\Services\ImageAccess;
use App\Services\ImageService;
use App\Services\RatingService;
use App\Support\Enums\AlbumAbility;
use Illuminate\Auth\Access\AuthorizationException;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use LivewireUI\Modal\ModalComponent;

class Details extends ModalComponent
{
    private const NO_CATEGORY_ID = -1; // sent by the None button of the relations modal

    public static function modalMaxWidth(): string
    {
        return '5xl';
    }

    public Image $image;



    #[On('echo-private:Image.{image.uuid},.tagEdited')]
    public function tagEdited()
    {
        unset($this->tags);
    }

    #[On('categorySelected')]
    public function categorySelected($category)
    {
        if(!$this->isOwner) return;

        // -1 is the "None" button. Any other id that is not one of my categories is ignored.
        if((int) $category === self::NO_CATEGORY_ID) {
            if($this->image->category !== null) {
                app(CategoryService::class)->removeImage(Auth::user(), $this->image);
            }
            return;
        }

        $category = ImageCategory::owned(Auth::id())->find($category);
        if($category !== null) {
            app(CategoryService::class)->addImage(Auth::user(), $this->image, $category);
        }
    }

    // The Add Tag modal tells us when it added a tag.
    #[On('imageTagsChanged')]
    public function imageTagsChanged()
    {
        unset($this->tags);
    }

    #[Computed()]
    public function isOwner(): bool
    {
        return $this->image->owner_id === Auth::id();
    }
    #[On('albumSelected')]
    public function albumSelected($album)
    {
        if(!$this->isOwner) return;

        $res = Album::addableBy(Auth::id())->find($album);

        if(!isset($res)) return;

        if($this->image->albums()->find($res->id) != null) {
            return;
        }

        app(AlbumService::class)->addImage(Auth::user(), $this->image, $res);
    }

    public function removeTag($tagID)
    {
        if(!$this->isOwner) return; // the button is hidden for others, so this only happens on a forged call

        app(ImageService::class)->removeTag(Auth::user(), $this->image, $tagID);
    }

    public function removeAlbum(int $albumId)
    {
        $album = Album::accessibleBy(Auth::id())->find($albumId);
        if($album === null) return;

        try {
            app(AlbumService::class)->removeImage(Auth::user(), $this->image, $album);
        } catch (AuthorizationException) {
            // Not allowed to remove it: the button is hidden in this case, so this only happens on a forged call.
        }
    }

    public function deleteImage()
    {
        if(!$this->isOwner) {
            return;
        }
        $this->image->delete();
        $this->closeModal();
        $this->dispatch('imageDeleted', uuid: $this->image->uuid);
    }

    // Albums holding this image that I can see (my own, or shared with me).
    public function getAlbums()
    {
        return $this->image->albums()->accessibleBy(Auth::id())->get();
    }

    /**
     * The folders of getAlbums() with their full path ("Family / 2025 / Holiday"), since two folders may share a name.
     * All paths come from one query.
     * @return array<int, array{album: Album, path: string}>
     */
    public function foldersWithPaths(): array
    {
        $albums = $this->getAlbums();
        $paths = app(AlbumService::class)->fullPaths($albums);

        return $albums->map(fn (Album $album) => ['album' => $album, 'path' => $paths[$album->id]])->all();
    }

    public function canRemoveFromAlbum(Album $album): bool
    {
        $access = app(ImageAccess::class);
        return $access->albumCan(Auth::user(), $album, AlbumAbility::RemoveAnyImage)
            || ($this->isOwner && $access->albumCan(Auth::user(), $album, AlbumAbility::RemoveOwnImages));
    }

    public function show()
    {
        $this->redirect(route('image.show', $this->image->uuid));
    }

    /** My rating, the average and how many people rated (see RatingService::summary). Anyone who can see the image may rate it. */
    #[Computed()]
    public function rating(): array
    {
        // Access is checked when the modal opens; someone removed from the folder meanwhile must not keep seeing the average.
        if(! app(RatingService::class)->canSee(Auth::user(), $this->image)) {
            return ['mine' => null, 'average' => null, 'count' => 0];
        }

        return app(RatingService::class)->summary(Auth::user(), $this->image);
    }

    /** A star was clicked: it sets that rating, and the star that is already mine clears it. */
    public function rate(int $stars)
    {
        // The buttons only send 1 to 5, so anything else is a forged call and changes nothing.
        if($stars < RatingService::MIN_STARS || $stars > RatingService::MAX_STARS) return;

        $ratings = app(RatingService::class);
        if($ratings->mine(Auth::user(), $this->image) === $stars) {
            $ratings->clear(Auth::user(), $this->image);
        } else {
            $ratings->set(Auth::user(), $this->image, $stars);
        }
        unset($this->rating);
    }

    #[Computed()]
    public function tags()
    {
        return $this->image->tags;
    }

    public function mount(string $imageUuid)
    {
        $image = Image::visibleTo(Auth::id())->where('uuid', $imageUuid)->first();

        if($image === null) {
            abort(404, 'Image not found');
        }

        $this->image = $image;
    }

    public function render()
    {
        return view('livewire.modal.image.details');
    }
}
