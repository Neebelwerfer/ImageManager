<?php

namespace App\Livewire\Modal\Upload;

use App\Exceptions\RuleViolation;
use App\Models\Album;
use App\Models\ImageCategory;
use App\Services\AlbumService;
use App\Services\CategoryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The category and folder pickers of the upload page: categories a sorted, paged list; folders a tree; both can create on the spot. */
class CollectionSelection extends Component
{
    public const ENTRIES_PER_PAGE = 12;

    /**
     * One page of the entries the user may pick, sorted by name (case does not matter).
     * Categories only: the user's own. Folders are picked in the tree (getFolders).
     * @return array{entries: array<int, array{id: int, name: string}>, page: int, pageCount: int}
     */
    public function getEntries(string $type, int $page = 1): array
    {
        $query = match ($type) {
            'category' => ImageCategory::owned(Auth::id()),
            default => null,
        };
        if ($query === null) {
            return ['entries' => [], 'page' => 1, 'pageCount' => 1];
        }

        $pageCount = max(1, (int) ceil($query->count() / self::ENTRIES_PER_PAGE));
        $page = min(max(1, $page), $pageCount);
        $entries = $query->orderByRaw('lower(name)')->orderBy('id')
            ->skip(($page - 1) * self::ENTRIES_PER_PAGE)->take(self::ENTRIES_PER_PAGE)
            ->get(['id', 'name'])
            ->map(fn ($entry) => ['id' => $entry->id, 'name' => $entry->name])
            ->all();

        return ['entries' => $entries, 'page' => $page, 'pageCount' => $pageCount];
    }

    /** The folders the user may add images to, as one flat list for the picker tree (see AlbumService::addableFolders). */
    public function getFolders(): array
    {
        return app(AlbumService::class)->addableFolders(Auth::user());
    }

    /**
     * Creates a category or folder owned by the user, with the manage pages' rule: a name may exist once per owner.
     * @return array{entry: array{id: int, name: string}}|array{error: string}
     */
    public function create(string $type, string $name, ?int $parentId = null): array
    {
        $user = Auth::user();
        $name = trim($name);
        if ($name === '') {
            return ['error' => 'The name is required.'];
        }

        if ($type === 'category') {
            if (ImageCategory::owned($user->id)->where('name', $name)->exists()) {
                return ['error' => 'Category already exists'];
            }
            $created = app(CategoryService::class)->create($user, $name);
        } elseif ($type === 'album') {
            // A new top-level folder, or a subfolder of $parentId. The service checks the rights, the depth and that the
            // name is free among its siblings (ignoring case).
            try {
                $service = app(AlbumService::class);
                $created = $parentId === null ? $service->createRoot($user, $name) : $service->createSubfolder($user, Album::findOrFail($parentId), $name);
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                return ['error' => 'You are not allowed to create a folder there.'];
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                return ['error' => 'That folder no longer exists.'];
            } catch (RuleViolation $e) {
                return ['error' => $e->getMessage()];
            }
        } else {
            return ['error' => 'Unknown type.'];
        }

        // A folder also gets its full path, which the upload page shows (two folders may share a name).
        $entry = ['id' => $created->id, 'name' => $created->name];
        if ($type === 'album') {
            $entry['path'] = app(AlbumService::class)->fullPaths([$created])[$created->id];
        }

        return ['entry' => $entry];
    }

    public function render()
    {
        return view('livewire.modal.upload.collection-selection');
    }
}
