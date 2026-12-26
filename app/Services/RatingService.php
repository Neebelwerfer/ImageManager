<?php

namespace App\Services;

use App\Models\Image;
use App\Models\ImageRating;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * Personal ratings with a shared average (M6). Anyone who can see an image may rate it, viewers too: a rating changes
 * nothing in the shared folder. Nobody sees another person's number, only the average and how many people rated.
 */
class RatingService
{
    public const MIN_STARS = 1;
    public const MAX_STARS = 5;

    /** With one rater the average would only repeat that person's own number, so it is not shown. */
    public const MIN_RATERS_FOR_AVERAGE = 2;

    public const AVERAGE_DECIMALS = 1;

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

    /** My own rating, or null when I have not rated it. */
    public function mine(User $user, Image $image): ?int
    {
        return ImageRating::where('user_id', $user->id)->where('image_uuid', $image->uuid)->value('rating');
    }

    /**
     * What Details shows: my rating, the average and the number of people who rated. Only people who can see the image
     * right now count, by the same rule as everywhere else (Image::visibleTo); a rating of someone who lost access is
     * kept but not counted, and counts again if the access returns. Someone who cannot see the image gets the empty shape.
     * The average is null until MIN_RATERS_FOR_AVERAGE people have rated.
     *
     * @return array{mine: ?int, average: ?float, count: int}
     */
    public function summary(User $user, Image $image): array
    {
        if (! $this->canSee($user, $image)) {
            return ['mine' => null, 'average' => null, 'count' => 0];
        }

        // One small query per rater: raters are a family's worth of people, and the visibility rule stays in one place.
        $countedStars = ImageRating::where('image_uuid', $image->uuid)->get(['user_id', 'rating'])
            ->filter(fn (ImageRating $rating) => Image::visibleTo($rating->user_id)->whereKey($image->uuid)->exists())
            ->pluck('rating');
        $count = $countedStars->count();

        return [
            'mine' => $this->mine($user, $image),
            'average' => $count >= self::MIN_RATERS_FOR_AVERAGE ? round((float) $countedStars->avg(), self::AVERAGE_DECIMALS) : null,
            'count' => $count,
        ];
    }

    /** Can this person see the image right now (and so rate it, and see its average)? Soft-deleted images are left out by Image::visibleTo. */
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
