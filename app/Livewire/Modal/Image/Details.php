<?php

namespace App\Livewire\Modal\Image;

use App\DTO\ImageTraitDTO;
use App\Events\ImageTagEdited;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\ImageTraits;
use App\Models\Tags;
use App\Models\Traits;
use App\Services\AlbumService;
use App\Services\CategoryService;
use App\Services\ImageAccess;
use App\Services\ImageService;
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

    #[On('traitUpdated')]
    public function traitUpdated()
    {
        unset($this->traits);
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
        $this->dispatch('deleteImage');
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

    #[Computed()]
    public function traits()
    {
        $res = [];
        if(!$this->isOwner) return $res; // traits are private to the image owner

        $traits = Traits::owned(Auth::user()->id)->get();

        foreach($traits as $trait) {
            $imTrait = ImageTraits::where('image_uuid', $this->image->uuid)->where('owner_id', Auth::user()->id)->where('trait_id', $trait->id)->first();
            if($imTrait == null)
            {
                Log::error('Failed to find imageTraits for image', ['image' => $this->image->uuid, 'trait' => $trait->name]);
                break;
            }
            $dT = new ImageTraitDTO($trait, Auth::user()->id, $imTrait->value, $imTrait);
            $res[$trait->id] = $dT;
        }

        return $res;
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
