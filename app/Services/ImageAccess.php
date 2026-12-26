<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Models\Image;
use App\Models\User;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Illuminate\Support\Collection;

// The one place that answers "who may do what with this album or image".
// A folder has no rights of its own: a person's role in any folder is their role in the ROOT of its tree (M5).
// owner_id of every folder is the owner of its tree, so the owner check needs no walk up.
class ImageAccess
{
    public function albumRole(User $user, Album $album): ?AlbumRole
    {
        if ($album->owner_id === $user->id) {
            return AlbumRole::Owner;
        }

        return AlbumShare::where('album_id', $album->root_id ?? $album->id)->where('shared_with_user_id', $user->id)->first()?->role;
    }

    public function albumCan(User $user, Album $album, AlbumAbility $ability): bool
    {
        return $this->albumRole($user, $album)?->can($ability) ?? false;
    }

    // The named rules below are what a screen asks to show or hide a button AND what the service enforces: one definition each.

    /** Owner and managers delete a subfolder; only the owner deletes a root. The images are never deleted, only their links. */
    public function mayDeleteFolder(User $user, Album $album): bool
    {
        return $this->albumCan($user, $album, $album->isRoot() ? AlbumAbility::Delete : AlbumAbility::ManageFolders);
    }

    /** Subfolders only (a root stays a root), for owner and managers. */
    public function mayMoveFolder(User $user, Album $album): bool
    {
        return !$album->isRoot() && $this->albumCan($user, $album, AlbumAbility::ManageFolders);
    }

    /** Managers and the owner remove any image from a folder; contributors only the images they own. */
    public function mayRemoveImage(User $user, Album $album, Image $image): bool
    {
        return $this->albumCan($user, $album, AlbumAbility::RemoveAnyImage)
            || ($image->owner_id === $user->id && $this->albumCan($user, $album, AlbumAbility::RemoveOwnImages));
    }

    /** For lists: the same question as "may I create a subfolder here" from a role already known (no query per row). */
    public static function mayShapeTree(?AlbumRole $role): bool
    {
        return $role?->can(AlbumAbility::ManageFolders) ?? false;
    }

    /** My role on every root shared with me, by root id, in one query; for lists that decide per folder. */
    public function rolesOnSharedRoots(User $user): Collection
    {
        return AlbumShare::where('shared_with_user_id', $user->id)->get()->mapWithKeys(fn ($share) => [$share->album_id => $share->role]);
    }}
