<?php

namespace App\Livewire\Modal\Upload;

use App\Models\Album;
use App\Models\ImageCategory;
use App\Services\CategoryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The category/album picker of the upload page: a sorted, paged list, plus creating a new entry on the spot. */
class CollectionSelection extends Component
{
    public const ENTRIES_PER_PAGE = 12;

    /**
     * One page of the entries the user may pick, sorted by name (case does not matter).
     * Categories: the user's own. Albums: the ones they may add images to.
     * @return array{entries: array<int, array{id: int, name: string}>, page: int, pageCount: int}
     */
    public function getEntries(string $type, int $page = 1): array
    {
        $query = match ($type) {
            'category' => ImageCategory::owned(Auth::id()),
            'album' => Album::addableBy(Auth::id()),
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

    /**
     * Creates a category or album owned by the user, with the manage pages' rule: a name may exist once per owner.
     * @return array{entry: array{id: int, name: string}}|array{error: string}
     */
    public function create(string $type, string $name): array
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
            // A new top-level folder; the service refuses a name the user already has at the top level (ignoring case).
            try {
                $created = app(\App\Services\AlbumService::class)->createRoot($user, $name);
            } catch (\Exception $e) {
                return ['error' => $e->getMessage()];
            }
        } else {
            return ['error' => 'Unknown type.'];
        }

        return ['entry' => ['id' => $created->id, 'name' => $created->name]];
    }

    public function render()
    {
        return view('livewire.modal.upload.collection-selection');
    }
}
