<?php

namespace App\Services;

use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;

class CategoryService
{
    public function create(User $user, $name) : ImageCategory
    {
        $cat = ImageCategory::owned($user->id)->where('name', $name)->first();

        if(isset($cat)) {
            return $cat;
        }

        return ImageCategory::create([
            'name' => $name,
            'owner_id' => $user->id
        ]);
    }

    public function addImage(User $user, Image $image, ImageCategory $imageCategory)
    {
        if($imageCategory->owner_id !== $user->id || $image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Category or image not found');
        }

        $imageCategory->images()->save($image);
    }

    public function removeImage(User $user, Image $image, ImageCategory $imageCategory = null)
    {
        if($image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Image not found');
        }

        if($imageCategory === null && $image->category === null)
        {
            throw new ModelNotFoundException("Could not find category to remove image from");
        }

        $image->category_id = null;
        $image->save();
    }

    public function delete(User $user, $id) : void
    {
        $cat = ImageCategory::owned($user->id)->find($id);
        if(isset($cat)) {
            $cat->delete();
        }
    }

    public function find(User $user, $id) : ?ImageCategory
    {
        return ImageCategory::owned($user->id)->find($id);
    }
}
