<?php

namespace App\Livewire\Collection\Show;

use App\Livewire\Concerns\BulkImageActions;
use App\Component\CollectionView;
use App\Models\Album;
use App\Services\AlbumService;
use App\Services\ImageListService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use App\Models\ImageCategory;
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

    // What a folder page lists: only the images filed in this folder ('folder', the default) or also everything below it
    // ('all'). It decides nothing else on the page (tree, rights, folder actions). Anything but 'all' counts as 'folder'.
    public const VIEW_FOLDER = ImageListService::VIEW_FOLDER;
    public const VIEW_ALL = ImageListService::VIEW_ALL;
    // More subfolder cards than this are cut off, with a line pointing to the folder tree.
    public const SUBFOLDER_CARDS_MAX = 24;

    #[Url('view', except: 'folder')]
    public string $subfolderView = self::VIEW_FOLDER;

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
        $view = ImageListService::cleanView($view);
        // Asked again with the view it already has (the browser re-applies a remembered view after Back): nothing to reload.
        if ($view === $this->subfolderView) return;
        $this->subfolderView = $view;
        // A new list: the grid starts at the top, not at the old extent.
        $this->dispatch('grid-reload', params: $this->gridParams(), clearSelection: true);
    }

    /** Does the image list reach into the subfolders? A search always does; browsing only in the "with subfolders" view. */
    public function listsSubfolderImages(): bool
    {
        return $this->collectionType === 'albums' && ImageListService::includesSubfolders($this->subfolderView, (string) $this->tags);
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

    /** What the grid asks for: this folder or category, the search, and (folders) the "this folder | with subfolders" view. */
    protected function gridParams(): array
    {
        return $this->collectionType === 'categories'
            ? ['source' => 'category', 'id' => (int) $this->collectionID, 'tags' => ImageListService::cleanTags($this->tags)]
            : ['source' => 'album', 'id' => (int) $this->collectionID, 'tags' => ImageListService::cleanTags($this->tags), 'view' => ImageListService::cleanView($this->subfolderView)];
    }

    /** The line under an empty grid, chosen from what the folder holds. */
    public function emptyMessage(): string
    {
        if(trim((string) $this->tags) !== '') return 'No images match this search.';
        if($this->showsSubfolderCards() && $this->subfolders->isNotEmpty()) return 'This folder has no images of its own. Open a subfolder above, or choose "With subfolders" to see all images below it.';
        if($this->hasSubfolders()) return 'No images in this folder or below it yet.';

        return 'No images in this ' . ($this->collectionType === 'albums' ? 'folder' : 'category') . ' yet.';
    }
}
