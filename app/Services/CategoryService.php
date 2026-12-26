<?php

namespace App\Services;

use App\Exceptions\CategoryNameTaken;
use App\Exceptions\RuleViolation;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CategoryService
{
    public const NAME_MAX_CHARS = 255; // the column is a varchar(255)
    public const NAME_EMPTY_MESSAGE = 'Category name cannot be empty';
    public const NAME_TOO_LONG_MESSAGE = 'Category name is too long';
    public const NAME_TAKEN_MESSAGE = 'Category already exists';

    /**
     * A new category of mine. A name I already use is refused (it used to quietly hand back the existing category,
     * so every screen had to check first). Names are trimmed, and compared ignoring case and surrounding spaces, like folder names (M11: "Trips", "trips" and "Trips " are one name).
     * @throws CategoryNameTaken|RuleViolation
     */
    public function create(User $user, string $name): ImageCategory
    {
        $name = trim($name);
        $this->assertNameUsable($user->id, $name);

        return ImageCategory::create([
            'name' => $name,
            'owner_id' => $user->id
        ]);
    }

    /**
     * Renames one of my categories, by the same name rule as create (its own current name is no clash).
     * @throws ModelNotFoundException for a category that is not mine
     * @throws CategoryNameTaken|RuleViolation
     */
    public function rename(User $user, ImageCategory|int $category, string $name): ImageCategory
    {
        $category = ImageCategory::owned($user->id)->findOrFail($category instanceof ImageCategory ? $category->id : $category);
        $name = trim($name);
        $this->assertNameUsable($user->id, $name, exceptId: $category->id);
        $category->update(['name' => $name]);

        return $category;
    }

    private function assertNameUsable(int $ownerId, string $name, ?int $exceptId = null): void
    {
        if (trim($name) === '') {
            throw new RuleViolation(self::NAME_EMPTY_MESSAGE);
        }
        if (mb_strlen($name) > self::NAME_MAX_CHARS) {
            throw new RuleViolation(self::NAME_TOO_LONG_MESSAGE);
        }
        // Compared in the database so names saved before the rule (with spaces or other case) clash too.
        $taken = ImageCategory::owned($ownerId)->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim($name))])
            ->when($exceptId !== null, fn ($others) => $others->whereKeyNot($exceptId))
            ->exists();
        if ($taken) {
            throw new CategoryNameTaken(self::NAME_TAKEN_MESSAGE);
        }
    }

    public function addImage(User $user, Image $image, ImageCategory $imageCategory)
    {
        if($imageCategory->owner_id !== $user->id || $image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Category or image not found');
        }

        $imageCategory->images()->save($image);
    }

    public function removeImage(User $user, Image $image)
    {
        if($image->owner_id !== $user->id)
        {
            throw new ModelNotFoundException('Image not found');
        }

        if($image->category_id === null)
        {
            throw new ModelNotFoundException("Could not find category to remove image from");
        }

        $image->category_id = null;
        $image->save();
    }
}
