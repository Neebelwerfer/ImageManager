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
    public function __construct(private ImageAccess $access)
    {
    }

    // Own images only, into albums the actor owns or may contribute to.
    public function addImage(User $user, Image $image, Album|int $album)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::AddImages);

        if($image->owner_id !== $user->id)
        {
            throw new AuthorizationException('Only your own images can be added to an album');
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
            throw new AuthorizationException('You may not remove this image from the album');
        }

        $album->images()->detach($image);
    }

    public function rename(User $user, Album $album, string $name)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::Rename);

        $name = $this->cleanName($name);
        $this->assertNameFree($album->owner_id, $album->parent_id, $name, $album->id);

        $this->guardingNameClash(fn () => $album->update(['name' => $name]), $name);
    }

    /** A new top-level folder. The owner's own folder; there is no one else to ask. */
    public function createRoot(User $user, string $name): Album
    {
        $name = $this->cleanName($name);
        $this->assertNameFree($user->id, null, $name);

        return $this->guardingNameClash(fn () => Album::create(['name' => $name, 'owner_id' => $user->id]), $name);
    }

    /** A subfolder. Owner and managers only; it belongs to the owner of the tree whoever creates it. */
    public function createSubfolder(User $actor, Album $parent, string $name): Album
    {
        $parent = $this->resolve($actor, $parent);
        $this->authorize($actor, $parent, AlbumAbility::ManageFolders);

        if($parent->depthLevel() + 1 > Album::MAX_DEPTH_LEVELS)
        {
            throw new Exception('Folders can be at most ' . Album::MAX_DEPTH_LEVELS . ' levels deep');
        }
        $name = $this->cleanName($name);
        $this->assertNameFree($parent->owner_id, $parent->id, $name);

        return $this->guardingNameClash(fn () => Album::create([
            'name' => $name,
            'owner_id' => $parent->owner_id,
            'parent_id' => $parent->id,
            'root_id' => $parent->root_id,
        ]), $name);
    }

    /**
     * Moves a subfolder (with everything below it) into another folder of the SAME tree. Roots stay roots and
     * subfolders stay subfolders; never into itself or below itself; never past the depth cap.
     */
    public function move(User $actor, Album $folder, Album $newParent): void
    {
        $folder = $this->resolve($actor, $folder);
        $newParent = $this->resolve($actor, $newParent);
        $this->authorize($actor, $folder, AlbumAbility::ManageFolders);

        if($folder->isRoot()) throw new Exception('A root folder cannot be moved');
        if($newParent->root_id !== $folder->root_id) throw new Exception('A folder can only be moved inside its own tree');
        if($newParent->id === $folder->parent_id) return;

        $tree = $this->treeRows($folder->root_id);
        $below = $this->descendantIds($tree, $folder->id);
        if($newParent->id === $folder->id || in_array($newParent->id, $below, true))
        {
            throw new Exception('A folder cannot be moved into itself or into a folder below it');
        }
        $heightBelow = $this->heightBelow($tree, $folder->id);
        if($newParent->depthLevel() + 1 + $heightBelow > Album::MAX_DEPTH_LEVELS)
        {
            throw new Exception('Folders can be at most ' . Album::MAX_DEPTH_LEVELS . ' levels deep');
        }
        $this->assertNameFree($folder->owner_id, $newParent->id, $folder->name, $folder->id);

        $this->guardingNameClash(fn () => $folder->update(['parent_id' => $newParent->id]), $folder->name);
    }

    /**
     * Every folder the user may put images into, for the folder picker: their own, and whole trees where they are
     * contributor or manager (viewer-only trees are left out). One flat list; the browser builds the tree.
     * canAdd = may create a subfolder there (owner and managers, and not on the deepest level).
     * @return array<int, array{id: int, name: string, parentId: ?int, section: string, note: string, canAdd: bool}>
     */
    public function addableFolders(User $user): array
    {
        $folders = Album::addableBy($user->id)->with('owner:id,name')->get(['albums.id', 'albums.name', 'albums.parent_id', 'albums.root_id', 'albums.owner_id']);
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

    /** How many folders sit below this one (all levels), for the delete confirm. */
    public function subfolderCount(User $actor, Album $folder): int
    {
        $folder = $this->resolve($actor, $folder);

        return count($this->descendantIds($this->treeRows($folder->root_id), $folder->id));
    }

    public function delete(User $user, Album $album)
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
            ->whereIn('image_uuid', Image::where('owner_id', $user->id)->select('uuid'))
            ->delete();
    }

    private function requireRoot(Album $album): void
    {
        if(!$album->isRoot()) throw new Exception('Only a root folder can be shared; a subfolder is shared through its root');
    }

    private function cleanName(string $name): string
    {
        $name = trim($name);
        if($name === '') throw new Exception('Folder name cannot be empty');
        if(mb_strlen($name) > 255) throw new Exception('Folder name is too long');

        return $name;
    }

    /** Sibling names are unique ignoring case (same owner, same parent; roots are the siblings of the owner's other roots). */
    private function assertNameFree(int $ownerId, ?int $parentId, string $name, ?int $exceptId = null): void
    {
        $clash = Album::where('owner_id', $ownerId)
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
        if($clash) throw new Exception('A folder named "' . $name . '" already exists here');
    }

    /** The database index (when present) is the last line of defence against two requests racing past the check above. */
    private function guardingNameClash(callable $write, string $name): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new Exception('A folder named "' . $name . '" already exists here');
        }
    }

    /** id => parent_id of every folder in one tree. A tree has a handful of folders, so one query is enough. */
    private function treeRows(int $rootId): Collection
    {
        return Album::where('root_id', $rootId)->pluck('parent_id', 'id');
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
            throw new AuthorizationException('You are not allowed to do that in this album');
        }
    }
}
