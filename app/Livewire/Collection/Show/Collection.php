<?php

namespace App\Livewire\Collection\Show;

use App\Models\Image;
use App\Component\CollectionView;
use App\DTO\Traits\SearchTraitDTO;
use App\Models\Album;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Models\Traits;
use Exception;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

#[Layout('layouts.collection')]
class Collection extends CollectionView
{
    public $minRating = 0;

    public $showOptions = false;

    #[Locked()]
    public $collectionID;
    #[Locked]
    public $collectionName;
    // Where "Back" and a deleted subfolder lead to: the folder above, or null for a root and for categories.
    #[Locked]
    public ?int $parentFolderId = null;

    #[Locked]
    public $searchTraits = [];

    #[On('traitSelected')]
    public function traitSelected($id)
    {
        $trait = Traits::owned(Auth::user()->id)->find($id);
        if($trait === null) return;
        $this->searchTraits[$id] = ['name' => $trait->name, 'value' => $trait->default, 'min' => $trait->min, 'max' => $trait->max];//new SearchTraitDTO($trait, $trait->default);
    }

    public function mount($collectionType, $collectionID = null)
    {
        $this->collectionType = $collectionType;
        $this->collectionID = $collectionID;

        if($collectionType != 'categories' && $collectionType != 'albums') {
            abort(404, 'Collection not found');
        }

        if($collectionType == 'categories') {
            $res = ImageCategory::owned(Auth::id())->find($collectionID);
            if( $res === null) {
                abort(404, 'Category not found');
            }

            $this->collectionName = $res->name;
        }

        if($collectionType == 'albums') {
            $res = Album::accessibleBy(Auth::id())->find($collectionID);
            if($res === null) {
                abort(404, 'album not found');
            }

            $this->collectionName = $res->name;
            $this->parentFolderId = $res->parent_id;
        }

        $this->updateImages();
    }

    // What the current user may do in this album; empty for categories (always owner-only).
    #[Computed()]
    public function albumRole(): ?AlbumRole
    {
        if($this->collectionType !== 'albums') return null;

        $album = Album::find($this->collectionID);
        return $album === null ? null : app(ImageAccess::class)->albumRole(Auth::user(), $album);
    }

    #[Computed()]
    public function album(): ?Album
    {
        if($this->collectionType !== 'albums') return null;

        return Album::accessibleBy(Auth::id())->find($this->collectionID);
    }

    /** Can the current user do this in the folder they are looking at? */
    public function may(AlbumAbility $ability): bool
    {
        $album = $this->album;

        return $album !== null && app(ImageAccess::class)->albumCan(Auth::user(), $album, $ability);
    }

    /** Owner and managers shape a tree; only the owner deletes a root. */
    public function mayDeleteFolder(): bool
    {
        return $this->album !== null && $this->may($this->album->isRoot() ? AlbumAbility::Delete : AlbumAbility::ManageFolders);
    }

    /** For the empty-folder text: a folder that only holds subfolders points to them in the left bar. */
    public function hasSubfolders(): bool
    {
        return $this->album !== null && $this->album->children()->exists();
    }

    /** @return Album[] the folders above this one, root first (empty for a root) */
    #[Computed()]
    public function breadcrumb(): array
    {
        $album = $this->album;

        return $album === null ? [] : app(AlbumService::class)->ancestors(Auth::user(), $album);
    }

    // The folder tree in the left bar narrows to matching folders while a search is typed.
    public function filter()
    {
        parent::filter();
        if($this->collectionType === 'albums') $this->dispatch('folderSearchChanged', text: (string) $this->tags);
    }

    public function goBack()
    {
        if($this->collectionType == 'albums' && $this->parentFolderId !== null)
        {
            return redirect()->route('collection.type.show', ['albums', $this->parentFolderId]);
        }

        $route = $this->collectionType == 'albums' ? 'album' : 'category';
        return redirect()->route('collection.' . $route, );
    }

    // A folder was created, moved or deleted from a modal: reload this page's lists.
    #[On('folderChanged')]
    public function folderChanged()
    {
        unset($this->breadcrumb, $this->album);
        $this->updateImages();
    }

    #[On('collectionEdited')]
    public function collectionEdited($name)
    {
        $this->collectionName = $name;
        $this->dispatch('reloadPage');
    }

    #[On('collectionDeleted')]
    public function collectionDeleted()
    {
        return $this->goBack();
    }

    #[Computed()]
    public function images()
    {
        if($this->collectionType == 'categories') {
            $query = Image::ownedBy(Auth::id())->whereHas('category', function ($query) {
                $query->where('category_id', $this->collectionID);
            });

            $images = Tags::sortTags($query, $this->tags)->paginate(20);
        }
        else if($this->collectionType == 'albums') {
            // No search: the images filed in this folder itself. A search looks in this folder and everything below it.
            $album = $this->album;
            abort_if($album === null, 404);
            $folderIds = trim((string) $this->tags) === ''
                ? [$album->id]
                : app(AlbumService::class)->idsInTree(Auth::user(), $album);
            $query = Image::visibleTo(Auth::id())->whereHas('albums', function ($query) use ($folderIds) {
                $query->whereIn('albums.id', $folderIds);
            });

            $images = Tags::sortTags($query, $this->tags)->paginate(20);
        }

        foreach($images->items() as $image)
        {
            $this->selectedImages[$image->uuid] = false;
        }

        return $images;
    }
}
