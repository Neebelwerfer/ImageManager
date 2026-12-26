<?php

namespace App\Services;

use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Tags on one image (owner only). Tag changes are not broadcast: tags are freeform labels and need
 * no live updates in other tabs, and a tag change must never depend on the websocket server (decision M11 step 6).
 */
class ImageService
{
    public function addTag(User $user, Image $image, Tags $tag)
    {
        if($image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Image not found');
        }

        $image->tags()->syncWithoutDetaching([$tag->id => ['added_by' => $user->id]]);
    }

    public function removeTag(User $user, Image $image, $tagID)
    {
        if($image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Image not found');
        }

        $tag = $image->tags()->find($tagID);
        if($tag === null) return;

        $image->tags()->detach($tag);
    }
}
