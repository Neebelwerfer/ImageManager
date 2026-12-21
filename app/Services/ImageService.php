<?php

namespace App\Services;

use App\Events\ImageTagEdited;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\ImageTraits;
use App\Models\ImageUpload;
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
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use SapientPro\ImageComparator\ImageComparator;

class ImageService
{
    private ImageComparator $comparator;


    public function __construct() {
        $this->comparator = new ImageComparator();
    }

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

    public function storeImageAndThumbnail(ImageInterface $image, string $path, string $name)
    {
        $image_path = 'images/' . $path;
        $originalImage_path = 'originalImages/' . $path;

        if(!Storage::disk('local')->exists($image_path)) {
            Storage::disk('local')->makeDirectory($image_path);
        }
        if(!Storage::disk('local')->exists($originalImage_path)) {
            Storage::disk('local')->makeDirectory($originalImage_path);
        }

        $cryptImage = Crypt::encrypt((string) $image->toWebp(), false);
        $hashedName = hash('sha1', $name);

        Storage::disk('local')->put($image_path . '/' . $hashedName,$cryptImage);
        Storage::disk('local')->move('temp/'. $name . '.thumbnail', $image_path . '/' . $hashedName . '.thumbnail');
        Storage::disk('local')->move('temp/'. $name, $originalImage_path . '/' . $hashedName);
    }

    public function compareHashes(int $user_id, $newHash, $threshold = 95) : array
    {
        $images = Image::ownedBy($user_id)->select('image_hash', 'uuid')->get();

        $hits = [];

        $counter = 0;
        foreach ($images as $image) {
            if ($this->comparator->compareHashStrings($image->image_hash, $newHash) > $threshold) {
                $hits[$counter] = $image->uuid;
                $counter++;
            }
        }
        return $hits;
    }

    public function getHashFromUploadedImage(string $path) : string
    {
        $img = ImageManager::gd()->read($path);
        return $this->createImageHash($img->core()->native());
    }

    public function createImageHash($image) : string
    {
        $hash = $this->comparator->hashImage($image, size:16);
        return $this->comparator->convertHashToBinaryString($hash);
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
