<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Models\User;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;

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
}
