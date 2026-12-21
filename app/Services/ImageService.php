<?php

namespace App\Services;

use App\Events\ImageTagEdited;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\ImageTraits;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;

class ImageService
{
    public function canDeleteImage(User $user, Image $image) : bool
    {
        return $image->owner_id === $user->id;
    }

    public function deleteImage(Image $image)
    {
        $image->delete();
    }

    /** $announce false: a brand-new image has no viewers to tell, and a down websocket server must not fail the caller. */
    public function addTag(User $user, Image $image, Tags $tag, bool $announce = true)
    {
        if($image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Image not found');
        }

        $image->tags()->syncWithoutDetaching([$tag->id => ['added_by' => $user->id]]);
        if($announce) {
            Broadcast(new ImageTagEdited($user, $image->uuid))->toOthers();
        }
    }

    public function addTrait($uuid, $trait_id, $owner_id, $value)
    {
        ImageTraits::create(
            [
                'image_uuid' => $uuid,
                'trait_id' => $trait_id,
                'owner_id' => $owner_id,
                'value' => $value,
            ]
        );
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
        Broadcast(new ImageTagEdited($user, $image->uuid))->toOthers();
    }
}
