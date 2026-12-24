<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Models\Image;
use App\Models\User;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Every album action checks the actor's ability through ImageAccess. Someone with no access to the
// album at all gets "not found" (404), a participant without the right gets AuthorizationException.
// M5: a folder is an album with a parent. Rights always come from the role on the ROOT of the tree, only roots can be
// shared, and a root never becomes a subfolder (or the reverse).
class AlbumService
{
    private const NAME_MAX_CHARS = 255;
    private const PATH_SEPARATOR = ' / ';
    public const TOO_DEEP_MESSAGE = 'Folders can be at most ' . Album::MAX_DEPTH_LEVELS . ' levels deep';
    public const INTO_ITSELF_MESSAGE = 'A folder cannot be moved into itself or into a folder below it';

    public function __construct(private ImageAccess $access)
    {
    }

    public static function nameTakenMessage(string $name): string
    {
        return 'A folder named "' . $name . '" already exists here';
    }

    // Own images only, into albums the actor owns or may contribute to.
    public function addImage(User $user, Image $image, Album|int $album)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::AddImages);

        if($image->owner_id !== $user->id)
        {
            throw new AuthorizationException('Only your own images can be added to a folder');
        }

        $album->images()->syncWithoutDetaching([$image->uuid => ['added_by' => $user->id]]);
    }

    // Managers and the owner remove anything; contributors only their own images.
    public function removeImage(User $user, Image $image, Album|int $album)
    {
        $album = $this->resolve($user, $album);

        $mayRemove = $this->access->albumCan($user, $album, AlbumAbility::RemoveAnyImage)
            || ($image->owner_id === $user->id && $this->access->albumCan($user, $album, AlbumAbility::RemoveOwnImages));
        if(!$mayRemove)
        {
            throw new AuthorizationException('You may not remove this image from the folder');
        }

        $album->images()->detach($image);
    }

    public function rename(User $user, Album|int $album, string $name)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::Rename);
        $name = $this->cleanName($name);

        $this->inLockedTree($album->root_id, function () use ($album, $name) {
            // The parent as it is now: another tab may have moved the folder since the model was loaded.
            $current = $this->reload($album->id);
            $this->assertNameFree($current->owner_id, $current->parent_id, $name, $current->id);
            $this->guardingNameClash(fn () => $current->update(['name' => $name]), $name);
        });
    }

    /** A new top-level folder. The owner's own folder; there is no one else to ask. */
    public function createRoot(User $user, string $name): Album
    {
        $name = $this->cleanName($name);

        // One transaction for the insert and the root_id the model sets right after it (Album "created" hook), so a
        // crash in between cannot leave a folder without a root.
        return DB::transaction(function () use ($user, $name) {
            $this->assertNameFree($user->id, null, $name);

            return $this->guardingNameClash(fn () => Album::create(['name' => $name, 'owner_id' => $user->id]), $name);
        });
    }

    /** A subfolder. Owner and managers only; it belongs to the owner of the tree whoever creates it. */
    public function createSubfolder(User $actor, Album|int $parent, string $name): Album
    {
        $parent = $this->resolve($actor, $parent);
        $this->authorize($actor, $parent, AlbumAbility::ManageFolders);
        $name = $this->cleanName($name);

        return $this->inLockedTree($parent->root_id, function () use ($parent, $name) {
            $parent = $this->reload($parent->id);
            if($this->levelOf($this->treeRows($parent->root_id), $parent->id) + 1 > Album::MAX_DEPTH_LEVELS)
            {
                throw new Exception(self::TOO_DEEP_MESSAGE);
            }
            $this->assertNameFree($parent->owner_id, $parent->id, $name);

            return $this->guardingNameClash(fn () => Album::create([
                'name' => $name,
                'owner_id' => $parent->owner_id,
                'parent_id' => $parent->id,
                'root_id' => $parent->root_id,
            ]), $name);
        });
    }

    /**
     * Moves a subfolder (with everything below it) into another folder of the SAME tree. Roots stay roots and
     * subfolders stay subfolders; never into itself or below itself; never past the depth cap.
     */
    public function move(User $actor, Album|int $folder, Album|int $newParent): void
    {
        $folder = $this->resolve($actor, $folder);
        $newParent = $this->resolve($actor, $newParent);
        $this->authorize($actor, $folder, AlbumAbility::ManageFolders);

        $this->inLockedTree($folder->root_id, function () use ($folder, $newParent) {
            // Judge the move by the tree as it is now, not by the models loaded before the lock.
            $folder = $this->reload($folder->id);
            $newParent = $this->reload($newParent->id);

            if($folder->isRoot()) throw new Exception('A root folder cannot be moved');
            if($newParent->root_id !== $folder->root_id) throw new Exception('A folder can only be moved inside its own tree');
            if($newParent->id === $folder->parent_id) return;

            $problem = $this->moveProblem($this->treeRows($folder->root_id), $folder, $newParent->id);
            if($problem !== null) throw new Exception($problem);
            $this->assertNameFree($folder->owner_id, $newParent->id, $folder->name, $folder->id);

            $this->guardingNameClash(fn () => $folder->update(['parent_id' => $newParent->id]), $folder->name);
        });
    }

    /**
     * Ids of the folders "Move to..." offers: the same tree, minus the current parent and every folder the move rules
     * would refuse (itself, below itself, past the depth cap). Uses the same rule as move(), so the two cannot disagree.
     * A name clash is not checked here; move() reports it. A root has no targets.
     * @return int[]
     */
    public function movableTargets(User $actor, Album|int $folder): array
    {
        $folder = $this->resolve($actor, $folder);
        if($folder->isRoot()) return [];

        $tree = $this->treeRows($folder->root_id);

        return $tree->keys()
            ->filter(fn ($id) => $id !== $folder->parent_id && $this->moveProblem($tree, $folder, $id) === null)
            ->values()->all();
    }

    /**
     * Every folder the user may put images into, for the folder picker: their own, and whole trees where they are
     * contributor or manager (viewer-only trees are left out). One flat list; the browser builds the tree.
     * canAdd = may create a subfolder there (owner and managers, and not on the deepest level).
     * @return array<int, array{id: int, name: string, parentId: ?int, section: string, note: string, canAdd: bool}>
     */
    public function addableFolders(User $user): array
    {
        return $this->pickerRows($user, Album::addableBy($user->id));
    }

    /**
     * Every folder the user can see (any role, viewers too), in the same shape, for the phone's "Folders" modal that opens
     * a folder. canAdd is still the right to create a subfolder there.
     */
    public function accessibleFolders(User $user): array
    {
        return $this->pickerRows($user, Album::accessibleBy($user->id));
    }

    private function pickerRows(User $user, $query): array
    {
        $folders = $query->with('owner:id,name')->get(['albums.id', 'albums.name', 'albums.parent_id', 'albums.root_id', 'albums.owner_id']);
        $parentOf = $folders->pluck('parent_id', 'id');
        $roleByRootId = AlbumShare::where('shared_with_user_id', $user->id)->get()->mapWithKeys(fn ($share) => [$share->album_id => $share->role]);

        return $folders->map(function (Album $folder) use ($user, $parentOf, $roleByRootId) {
            $level = 1;
            for ($walker = $folder->parent_id; $walker !== null && $level <= Album::MAX_DEPTH_LEVELS; $walker = $parentOf->get($walker)) $level++;
            $mine = $folder->owner_id === $user->id;
            $role = $roleByRootId->get($folder->root_id);

            return [
                'id' => $folder->id,
                'name' => $folder->name,
                'parentId' => $folder->parent_id,
                'section' => $mine ? 'mine' : 'shared',
                'note' => !$mine && $folder->isRoot() ? $folder->owner->name . ' · ' . ($role?->value ?? '') : '',
                'canAdd' => ($mine || ($role?->can(AlbumAbility::ManageFolders) ?? false)) && $level < Album::MAX_DEPTH_LEVELS,
            ];
        })->values()->all();
    }

    /** This folder's id plus the ids of every folder below it (all levels), for searching a tree. */
    public function idsInTree(User $actor, Album $folder): array
    {
        $folder = $this->resolve($actor, $folder);

        return [$folder->id, ...$this->descendantIds($this->treeRows($folder->root_id), $folder->id)];
    }

    /**
     * Where each image of a page really sits, when a folder is listed together with everything below it.
     * An image filed in $viewed itself gets no entry; any other gets the path from $viewed down ("2025 / Holiday").
     * Filed in several folders of the tree: the shallowest wins, then the first by name. Two queries for the whole page.
     * @param  string[]  $imageUuids
     * @return array<string, string> image uuid => path below $viewed
     */
    public function subfolderLabels(User $actor, Album $viewed, array $imageUuids): array
    {
        $viewed = $this->resolve($actor, $viewed);
        if($imageUuids === []) return [];

        $tree = Album::where('root_id', $viewed->root_id)->get(['id', 'name', 'parent_id'])->keyBy('id');
        $pathBelowViewed = function (int $folderId) use ($tree, $viewed): ?array {
            $names = [];
            for($id = $folderId; $id !== $viewed->id; $id = $tree[$id]->parent_id)
            {
                if(!isset($tree[$id]) || count($names) >= Album::MAX_DEPTH_LEVELS) return null; // not below $viewed
                array_unshift($names, $tree[$id]->name);
            }

            return $names;
        };

        $rows = DB::table('album_images')->whereIn('image_uuid', $imageUuids)->whereIn('album_id', $tree->keys())->get(['image_uuid', 'album_id']);
        $labels = [];
        $filedHere = [];
        foreach($rows->groupBy('image_uuid') as $uuid => $imageRows)
        {
            $paths = [];
            foreach($imageRows as $row)
            {
                if($row->album_id === $viewed->id) { $filedHere[$uuid] = true; continue; }
                $names = $pathBelowViewed($row->album_id);
                if($names !== null) $paths[] = $names;
            }
            if(isset($filedHere[$uuid]) || $paths === []) continue;

            usort($paths, fn ($a, $b) => [count($a), mb_strtolower(implode(self::PATH_SEPARATOR, $a))] <=> [count($b), mb_strtolower(implode(self::PATH_SEPARATOR, $b))]);
            $labels[$uuid] = implode(self::PATH_SEPARATOR, $paths[0]);
        }

        return $labels;
    }

    /** Folders below $folder (all levels) whose name contains any of the terms, ignoring case. Empty terms match nothing. */
    public function searchBelow(User $actor, Album $folder, array $terms)
    {
        $ids = array_slice($this->idsInTree($actor, $folder), 1);
        $terms = array_values(array_filter($terms, fn ($term) => $term !== ''));
        if($ids === [] || $terms === []) return Album::whereRaw('1 = 0');

        return Album::whereIn('albums.id', $ids)->where(function ($query) use ($terms) {
            foreach($terms as $term)
            {
                // Escape LIKE wildcards so a typed % or _ is searched for literally.
                $query->orWhere('albums.name', 'ilike', '%' . addcslashes($term, '\\%_') . '%');
            }
        });
    }

    /** Folders from the root down to (not including) $folder, for the breadcrumb. */
    public function ancestors(User $actor, Album $folder): array
    {
        $folder = $this->resolve($actor, $folder);
        $tree = Album::where('root_id', $folder->root_id)->get(['id', 'name', 'parent_id', 'root_id', 'owner_id'])->keyBy('id');
        $chain = [];
        $parentId = $folder->parent_id;
        while($parentId !== null && isset($tree[$parentId]) && count($chain) < Album::MAX_DEPTH_LEVELS)
        {
            array_unshift($chain, $tree[$parentId]);
            $parentId = $tree[$parentId]->parent_id;
        }

        return $chain;
    }

    /**
     * "Family / 2025" for each given folder: the names of the folders above it, root first ('' for a root).
     * One query for all the trees involved, so a list of folders costs the same however deep they sit. Callers pass
     * folders the user may already see; a tree is always visible as a whole, so nothing extra is revealed.
     * @param  iterable<Album>  $folders
     * @return array<int, string> folder id => parent path
     */
    public function parentPaths(iterable $folders): array
    {
        $folders = collect($folders);
        if($folders->isEmpty()) return [];

        $rows = Album::whereIn('root_id', $folders->pluck('root_id')->unique()->values())->get(['id', 'name', 'parent_id'])->keyBy('id');
        $paths = [];
        foreach($folders as $folder)
        {
            $names = [];
            for($parentId = $folder->parent_id; $parentId !== null && isset($rows[$parentId]) && count($names) < Album::MAX_DEPTH_LEVELS; $parentId = $rows[$parentId]->parent_id)
            {
                array_unshift($names, $rows[$parentId]->name);
            }
            $paths[$folder->id] = implode(self::PATH_SEPARATOR, $names);
        }

        return $paths;
    }

    /**
     * "Family / 2025 / Holiday": the full path of each given folder, its own name included. Where two folders share a
     * name, the path tells them apart. Same single query as parentPaths().
     * @param  iterable<Album>  $folders
     * @return array<int, string> folder id => full path
     */
    public function fullPaths(iterable $folders): array
    {
        $folders = collect($folders);
        $parents = $this->parentPaths($folders);

        return $folders->mapWithKeys(fn (Album $folder) => [
            $folder->id => ($parents[$folder->id] ?? '') === '' ? $folder->name : $parents[$folder->id] . self::PATH_SEPARATOR . $folder->name,
        ])->all();
    }

    /** How many folders sit below this one (all levels), for the delete confirm. */
    public function subfolderCount(User $actor, Album $folder): int
    {
        $folder = $this->resolve($actor, $folder);

        return count($this->descendantIds($this->treeRows($folder->root_id), $folder->id));
    }

    public function delete(User $user, Album|int $album)
    {
        $album = $this->resolve($user, $album);
        // Only the owner deletes a root; owner and managers delete subfolders. The images are never deleted, only their links.
        $this->authorize($user, $album, $album->isRoot() ? AlbumAbility::Delete : AlbumAbility::ManageFolders);

        $album->delete();
    }

    public function share(User $actor, Album $album, User $target, AlbumRole $role): AlbumShare
    {
        $album = $this->resolve($actor, $album);
        $this->authorize($actor, $album, AlbumAbility::ManageParticipants);
        $this->requireRoot($album);

        if($role === AlbumRole::Owner) throw new Exception('The owner role cannot be given');
        if($target->id === $album->owner_id) throw new Exception('The owner already has full access');
        if($album->shares()->where('shared_with_user_id', $target->id)->exists()) throw new Exception('Already shared with this person');

        return $album->shares()->create(['shared_with_user_id' => $target->id, 'role' => $role]);
    }

    public function changeRole(User $actor, Album $album, User $target, AlbumRole $role)
    {
        $album = $this->resolve($actor, $album);
        $this->authorize($actor, $album, AlbumAbility::ManageParticipants);
        $this->requireRoot($album);

        if($role === AlbumRole::Owner) throw new Exception('The owner role cannot be given');
        $share = $album->shares()->where('shared_with_user_id', $target->id)->first();
        if($share === null) throw new ModelNotFoundException('That person is not a participant');

        $share->update(['role' => $role]);

        // A viewer cannot contribute, so what they had added leaves the album (they stay their images).
        if(!$role->can(AlbumAbility::AddImages))
        {
            $this->detachImagesOwnedBy($album, $target);
        }
    }

    // A manager/owner removes someone, or a participant removes themselves. Their images leave the album.
    public function removeParticipant(User $actor, Album $album, User $target)
    {
        $album = $this->resolve($actor, $album);

        $leaving = $actor->id === $target->id;
        $this->authorize($actor, $album, $leaving ? AlbumAbility::Leave : AlbumAbility::ManageParticipants);
        $this->requireRoot($album);

        $share = $album->shares()->where('shared_with_user_id', $target->id)->first();
        if($share === null) throw new ModelNotFoundException('That person is not a participant');

        $share->delete();
        $this->detachImagesOwnedBy($album, $target);
    }

    // The person's images leave EVERY folder of the tree, not only the folder the role was changed on.
    private function detachImagesOwnedBy(Album $album, User $user)
    {
        DB::table('album_images')
            ->whereIn('album_id', Album::where('root_id', $album->root_id)->select('id'))
            // Trashed images too: a later restore must not bring back a link the person has no right to any more.
            ->whereIn('image_uuid', Image::withTrashed()->where('owner_id', $user->id)->select('uuid'))
            ->delete();
    }

    public const ROOT_ONLY_MESSAGE = 'Only a root folder can be shared; a subfolder is shared through its root';

    private function requireRoot(Album $album): void
    {
        if(!$album->isRoot()) throw new Exception(self::ROOT_ONLY_MESSAGE);
    }

    /**
     * The stored form of a folder name: Unicode NFC (an "é" typed as one or two code points is the same name),
     * zero-width characters removed, and every kind of space or control character trimmed from both ends.
     * Otherwise two names that look identical could sit side by side.
     */
    private function cleanName(string $name): string
    {
        if(class_exists(\Normalizer::class))
        {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name;
        }
        $name = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $name) ?? '';
        $name = preg_replace('/^[\p{Z}\p{Cc}]+|[\p{Z}\p{Cc}]+$/u', '', $name) ?? '';
        if($name === '') throw new Exception('Folder name cannot be empty');
        if(mb_strlen($name) > self::NAME_MAX_CHARS) throw new Exception('Folder name is too long');

        return $name;
    }

    /** What two sibling names are compared by: the cleaned name in lower case. */
    private function nameKey(string $name): string
    {
        try {
            return mb_strtolower($this->cleanName($name));
        } catch (Exception) {
            return mb_strtolower($name); // an old stored name that would not pass today's rules still takes part
        }
    }

    /**
     * Sibling names are unique ignoring case (same owner, same parent; roots are the siblings of the owner's other roots).
     * Compared in PHP on the cleaned form, so a name stored before the cleaning rules existed still counts.
     */
    private function assertNameFree(int $ownerId, ?int $parentId, string $name, ?int $exceptId = null): void
    {
        $key = $this->nameKey($name);
        $clash = Album::where('owner_id', $ownerId)
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->pluck('name')
            ->contains(fn ($sibling) => $this->nameKey($sibling) === $key);
        if($clash) throw new Exception(self::nameTakenMessage($name));
    }

    /** The database index (when present) is the last line of defence against two requests racing past the check above. */
    private function guardingNameClash(callable $write, string $name): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new Exception(self::nameTakenMessage($name));
        }
    }

    /**
     * Changes to one tree happen one at a time: the root row is locked for the transaction, so two tabs moving or
     * creating folders in the same tree cannot both pass the checks on data the other is about to change. The root of
     * a folder never changes, so the root id of a model loaded earlier is still right.
     */
    private function inLockedTree(int $rootId, callable $change): mixed
    {
        return DB::transaction(function () use ($rootId, $change) {
            Album::whereKey($rootId)->lockForUpdate()->first();

            return $change();
        });
    }

    /** The folder as it is in the database now (inside the lock). Gone meanwhile = not found. */
    private function reload(int $folderId): Album
    {
        return Album::find($folderId) ?? throw new ModelNotFoundException('Album not found');
    }

    /** id => parent_id of every folder in one tree. A tree has a handful of folders, so one query is enough. */
    private function treeRows(int $rootId): Collection
    {
        return Album::where('root_id', $rootId)->pluck('parent_id', 'id');
    }

    /** Level of $folderId inside its tree (root = 1), from the rows of treeRows(). */
    private function levelOf(Collection $tree, int $folderId): int
    {
        $level = 1;
        for($parentId = $tree->get($folderId); $parentId !== null && $level <= Album::MAX_DEPTH_LEVELS; $parentId = $tree->get($parentId)) $level++;

        return $level;
    }

    /** Why $folder may not move into $targetId (same tree assumed), or null when the tree allows it. Names are checked apart. */
    private function moveProblem(Collection $tree, Album $folder, int $targetId): ?string
    {
        if($targetId === $folder->id || in_array($targetId, $this->descendantIds($tree, $folder->id), true))
        {
            return self::INTO_ITSELF_MESSAGE;
        }
        if($this->levelOf($tree, $targetId) + 1 + $this->heightBelow($tree, $folder->id) > Album::MAX_DEPTH_LEVELS)
        {
            return self::TOO_DEEP_MESSAGE;
        }

        return null;
    }

    /** @return int[] ids of every folder below $folderId, all levels */
    private function descendantIds(Collection $tree, int $folderId): array
    {
        $found = [];
        $frontier = [$folderId];
        while($frontier !== [])
        {
            $children = $tree->filter(fn ($parentId) => in_array($parentId, $frontier, true))->keys()->all();
            $found = [...$found, ...$children];
            $frontier = $children;
        }

        return $found;
    }

    /** Number of levels below $folderId (0 for a folder without subfolders). */
    private function heightBelow(Collection $tree, int $folderId): int
    {
        $height = 0;
        $frontier = [$folderId];
        while(true)
        {
            $children = $tree->filter(fn ($parentId) => in_array($parentId, $frontier, true))->keys()->all();
            if($children === []) return $height;
            $height++;
            $frontier = $children;
        }
    }

    private function resolve(User $user, Album|int $album): Album
    {
        $album = is_int($album) ? Album::find($album) : $album;

        if($album === null || $this->access->albumRole($user, $album) === null)
        {
            throw new ModelNotFoundException('Album not found');
        }

        return $album;
    }

    private function authorize(User $user, Album $album, AlbumAbility $ability)
    {
        if(!$this->access->albumCan($user, $album, $ability))
        {
            throw new AuthorizationException('You are not allowed to do that in this folder');
        }
    }
}
