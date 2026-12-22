<?php

namespace App\Livewire\Collection;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The folder tree in the left navigation bar. Shown on the Folders page and inside a folder; it lists every
 * folder the user can reach (own and shared), opens the path to the folder being looked at, and while a search
 * is typed inside a folder narrows to the branches whose folder names match. Access comes from Album::accessibleBy,
 * so a folder the user cannot reach never appears.
 */
class FolderTree extends Component
{
    /** The folder the page shows; null on the Folders page and on pages without a tree. */
    #[Locked]
    public ?int $currentId = null;

    #[Locked]
    public bool $visible = false;

    /** Folders to show open although they are not on the path to the open folder: the ones a subfolder was just added to. */
    #[Locked]
    public array $alsoOpenIds = [];

    /** What the user typed in the folder page's search box (set by that page). */
    public string $search = '';

    public function mount()
    {
        $route = request()->route();
        $name = $route?->getName();
        $type = $route?->parameter('collectionType');

        $this->visible = $name === 'collection.album' || ($name === 'collection.type.show' && $type === 'albums');
        $id = $route?->parameter('collectionID');
        if ($this->visible && $type === 'albums' && is_numeric($id)) {
            $this->currentId = (int) $id;
            $this->search = (string) request()->query('tags', '');
        }
    }

    #[On('folderChanged')]
    public function folderChanged(?int $parentId = null)
    {
        // The parent of a new subfolder opens so the new folder is in view. Only ids of folders the user can reach are ever drawn.
        if ($parentId !== null && !in_array($parentId, $this->alsoOpenIds, true)) {
            $this->alsoOpenIds[] = $parentId;
        }
        unset($this->nodes);
    }

    #[On('folderSearchChanged')]
    public function searchChanged(string $text = '')
    {
        $this->search = $text;
        unset($this->nodes);
    }

    /** The words typed in the search that are not "-word" (exclusions only apply to images). */
    private function searchTerms(): array
    {
        $words = preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn ($word) => !str_starts_with($word, '-')));
    }

    /**
     * Root nodes (own first, then shared, each by name) with their children nested.
     * A node: id, name, mine, open (path to the current folder), current, matched, canAdd (may create a subfolder here), children.
     * @return array<int, array>
     */
    #[Computed()]
    public function nodes(): array
    {
        if (!$this->visible) return [];

        $rows = Album::accessibleBy(Auth::id())->get(['albums.id', 'albums.name', 'albums.parent_id', 'albums.root_id', 'albums.owner_id']);
        $byId = $rows->keyBy('id');
        // The role on a root decides, for every folder of its tree, whether a subfolder may be created there.
        $roleByRootId = AlbumShare::where('shared_with_user_id', Auth::id())->get()->mapWithKeys(fn ($share) => [$share->album_id => $share->role instanceof AlbumRole ? $share->role : AlbumRole::tryFrom((string) $share->role)]);
        $childrenOf = $rows->groupBy(fn ($row) => $row->parent_id ?? 0);

        // The path from the current folder up to its root stays open.
        $openIds = [];
        for ($walker = $this->currentId !== null ? $byId->get($this->currentId) : null; $walker !== null && count($openIds) <= Album::MAX_DEPTH_LEVELS; $walker = $byId->get($walker->parent_id)) {
            $openIds[$walker->id] = true;
        }

        $terms = $this->currentId !== null ? $this->searchTerms() : [];
        $matchedIds = [];
        $keepIds = null;
        if ($terms !== []) {
            // Folders below the current one whose name has any typed word; keep them and their ancestors only.
            $below = $this->idsBelow($childrenOf, $this->currentId);
            foreach ($below as $id) {
                foreach ($terms as $term) {
                    if (mb_stripos($byId[$id]->name, $term) !== false) {
                        $matchedIds[$id] = true;
                        break;
                    }
                }
            }
            $keepIds = [];
            foreach (array_keys($matchedIds) as $id) {
                for ($walker = $byId->get($id); $walker !== null; $walker = $byId->get($walker->parent_id)) {
                    $keepIds[$walker->id] = true;
                }
            }
            // The path down to the current folder stays so the tree still shows where the search runs.
            $keepIds += $openIds;
        }

        $build = function ($row, int $level) use (&$build, $childrenOf, $openIds, $matchedIds, $keepIds, $terms, $roleByRootId) {
            $children = [];
            foreach ($childrenOf->get($row->id, collect())->sortBy(fn ($child) => mb_strtolower($child->name)) as $child) {
                if ($keepIds !== null && !isset($keepIds[$child->id])) continue;
                $children[] = $build($child, $level + 1);
            }

            return [
                'id' => $row->id,
                'name' => $row->name,
                'mine' => $row->owner_id === Auth::id(),
                // Owner and managers shape the tree; a folder on the deepest level cannot get a subfolder.
                'canAdd' => ($row->owner_id === Auth::id() || ($roleByRootId->get($row->root_id)?->can(AlbumAbility::ManageFolders) ?? false)) && $level + 1 < Album::MAX_DEPTH_LEVELS,
                'open' => isset($openIds[$row->id]) || in_array($row->id, $this->alsoOpenIds, true) || ($terms !== [] && $children !== []),
                'current' => $row->id === $this->currentId,
                'matched' => isset($matchedIds[$row->id]),
                'children' => $children,
            ];
        };

        $roots = $childrenOf->get(0, collect())->filter(fn ($root) => $keepIds === null || isset($keepIds[$root->id]));
        $roots = $roots->sortBy(fn ($root) => [$root->owner_id === Auth::id() ? 0 : 1, mb_strtolower($root->name)])->values();

        return $roots->map(fn ($root) => $build($root, 0))->all();
    }

    /** @return int[] ids of every folder below $folderId (all levels) */
    private function idsBelow($childrenOf, int $folderId): array
    {
        $found = [];
        $frontier = [$folderId];
        while ($frontier !== []) {
            $next = [];
            foreach ($frontier as $id) {
                foreach ($childrenOf->get($id, collect()) as $child) {
                    $next[] = $child->id;
                }
            }
            $found = [...$found, ...$next];
            $frontier = $next;
        }

        return $found;
    }

    /** Ids of the nodes that start open: the path to the current folder, and everything while a search narrows the tree. */
    public function openIds(array $node): array
    {
        $ids = $node['open'] ? [$node['id']] : [];
        foreach ($node['children'] as $child) {
            $ids = [...$ids, ...$this->openIds($child)];
        }

        return $ids;
    }

    public function render()
    {
        return view('livewire.collection.folder-tree');
    }
}
