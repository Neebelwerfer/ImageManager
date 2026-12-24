<?php

namespace App\Livewire\Collection\Show;

use App\Livewire\Concerns\BulkImageActions;
use App\Models\Image;
use App\Component\CollectionView;
use App\Models\Album;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use App\Models\ImageCategory;
use App\Models\Tags;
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
    use BulkImageActions;

    public $minRating = 0;

    // What a folder page lists: only the images filed in this folder ('folder', the default) or also everything below it
    // ('all'). It decides nothing else on the page (tree, rights, folder actions). Anything but 'all' counts as 'folder'.
    public const VIEW_FOLDER = 'folder';
    public const VIEW_ALL = 'all';
    // More subfolder cards than this are cut off, with a line pointing to the folder tree.
    public const SUBFOLDER_CARDS_MAX = 24;

    #[Url('view', except: 'folder')]
    public string $subfolderView = self::VIEW_FOLDER;

    public $showOptions = false;

    #[Locked()]
    public $collectionID;
    #[Locked]
    public $collectionName;
    // Where "Back" and a deleted subfolder lead to: the folder above, or null for a root and for categories.
    #[Locked]
    public ?int $parentFolderId = null;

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

    public function setSubfolderView(string $view): void
    {
        $this->subfolderView = $view === self::VIEW_ALL ? self::VIEW_ALL : self::VIEW_FOLDER;
        $this->resetPage();
        $this->count = 0;
        $this->updateImages();
    }

    private function searching(): bool
    {
        return trim((string) $this->tags) !== '';
    }

    /** Does the image list reach into the subfolders? A search always does; browsing only in the "with subfolders" view. */
    public function listsSubfolderImages(): bool
    {
        return $this->collectionType === 'albums' && ($this->searching() || $this->subfolderView === self::VIEW_ALL);
    }

    /** Subfolder cards: only while browsing this folder's own images. */
    public function showsSubfolderCards(): bool
    {
        return $this->collectionType === 'albums' && !$this->listsSubfolderImages();
    }

    /** The cards of the folders directly below this one, with their counts (the same numbers as on the Folders page). */
    #[Computed()]
    public function subfolders()
    {
        if($this->album === null) return collect();

        return $this->album->children()->with('owner')->withCount(['children', 'images'])
            ->orderByRaw('lower(name)')->limit(self::SUBFOLDER_CARDS_MAX + 1)->get();
    }

    public function subfolderTotal(): int
    {
        return $this->album === null ? 0 : $this->album->children()->count();
    }

    /** Where each listed image really sits, for the small label on cards from a subfolder. Empty while the list is only this folder's own. */
    #[Computed()]
    public function subfolderLabels(): array
    {
        if(!$this->listsSubfolderImages() || $this->album === null) return [];

        return app(AlbumService::class)->subfolderLabels(Auth::user(), $this->album, $this->images->pluck('uuid')->all());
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
        unset($this->breadcrumb, $this->album, $this->subfolders);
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

            $images = Tags::sortTags($query, $this->tags)->orderBy('images.created_at')->orderBy('images.uuid')->paginate(20);
        }
        else if($this->collectionType == 'albums') {
            // Browsing: the images filed in this folder itself, or also those below it in the "with subfolders" view. A search
            // always looks in this folder and everything below it.
            $album = $this->album;
            abort_if($album === null, 404);
            $folderIds = $this->listsSubfolderImages()
                ? app(AlbumService::class)->idsInTree(Auth::user(), $album)
                : [$album->id];
            $query = Image::visibleTo(Auth::id())->whereHas('albums', function ($query) use ($folderIds) {
                $query->whereIn('albums.id', $folderIds);
            });

            $images = Tags::sortTags($query, $this->tags)->orderBy('images.created_at')->orderBy('images.uuid')->paginate(20);
        }

        // Only the images on screen can be ticked: ticks from another page, view or search must not stay behind as targets of a bulk action.
        $this->selectedImages = [];
        foreach($images->items() as $image)
        {
            $this->selectedImages[$image->uuid] = false;
        }

        return $images;
    }
}
