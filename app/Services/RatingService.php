<?php

namespace App\Services;

use App\Models\Image;
use App\Models\ImageRating;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * Personal ratings (M6; the shared average was dropped in M14). Anyone who can see an image may rate it, viewers too: a rating
 * changes nothing in the shared folder. Nobody sees another person's number.
 */
class RatingService
{
    public const MIN_STARS = 1;
    public const MAX_STARS = 5;

    /** Sets (or changes) my rating. A person who cannot see the image gets the same "not found" as for any image. */
    public function set(User $user, Image $image, int $stars): void
    {
        if ($stars < self::MIN_STARS || $stars > self::MAX_STARS) {
            throw new InvalidArgumentException('A rating is between ' . self::MIN_STARS . ' and ' . self::MAX_STARS . ' stars.');
        }
        $this->requireVisible($user, $image);

        ImageRating::updateOrCreate(['user_id' => $user->id, 'image_uuid' => $image->uuid], ['rating' => $stars]);
    }

    public function clear(User $user, Image $image): void
    {
        $this->requireVisible($user, $image);

        ImageRating::where('user_id', $user->id)->where('image_uuid', $image->uuid)->delete();
    }

    /** My own rating, or null when I have not rated it, or cannot see the image right now (e.g. lost access while Details was open). */
    public function mine(User $user, Image $image): ?int
    {
        if (! $this->canSee($user, $image)) {
            return null;
        }

        return ImageRating::where('user_id', $user->id)->where('image_uuid', $image->uuid)->value('rating');
    }

    /** Can this person see the image right now (and so rate it)? Soft-deleted images are left out by Image::visibleTo. */
    public function canSee(User $user, Image $image): bool
    {
        return Image::visibleTo($user->id)->where('images.uuid', $image->uuid)->exists();
    }

    private function requireVisible(User $user, Image $image): void
    {
        if (! $this->canSee($user, $image)) {
            throw (new ModelNotFoundException())->setModel(Image::class, [$image->uuid]);
        }
    }
}
