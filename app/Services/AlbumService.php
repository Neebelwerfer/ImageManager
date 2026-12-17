<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use Exception;

class AlbumService
{
    // Only your own images can go into your own albums (M1; edit-level sharees are added in M2).
    public function addImage(User $user, Image $image, Album|int $album)
    {
        if(is_int($album))
        {
            $album = Album::owned($user->id)->find($album);
            if($album === null)
            {
                throw new Exception('Could not find the album to add image to');
            }
        }

        if($album->owner_id !== $user->id || $image->owner_id !== $user->id)
        {
            throw new Exception('Only your own images can be added to your own albums');
        }

        $album->images()->syncWithoutDetaching([$image->uuid => ['added_by' => $user->id]]);
    }

    public function removeImage(User $user, Image $image, Album|int $album)
    {
        if(is_int($album))
        {
            $album = Album::owned($user->id)->find($album);
            if($album === null)
            {
                throw new Exception('Could not find the album to remove image from');
            }
        }

        if($album->owner_id !== $user->id)
        {
            throw new Exception('Only the album owner can remove images from it');
        }

        $album->images()->detach($image);
    }
}
