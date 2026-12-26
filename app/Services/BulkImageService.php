<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Support\BrowserIds;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One action on many images at once (Images page, M9 T9.2). It adds no rules of its own: category and folder rules
 * stay in CategoryService and AlbumService, this class only loops and counts. Own, not deleted images only; everything
 * else in the selection is counted as skipped. One transaction per image, so one failure does not undo the others.
 */
class BulkImageService
{
    private const LOOKUP_CHUNK_SIZE = 500;

    /** "Select all" can now mean thousands; one request (one transaction per image) handles at most this many, the rest is asked again. */
    public const MAX_IDS_PER_ACTION = 1000;

    public function __construct(private CategoryService $categories, private AlbumService $albums) {}

    /**
     * Sets one category on the images, or clears it when $categoryId is null.
     * A category that is not the caller's is refused for the whole action (nothing changes).
     * @param array<int, string> $uuids
     * @return array{changed: int, unchanged: int, skipped: int, failed: int}
     */
    public function setCategory(User $user, array $uuids, ?int $categoryId): array
    {
        $category = null;
        if ($categoryId !== null) {
            $category = ImageCategory::owned($user->id)->find($categoryId)
                ?? throw new ModelNotFoundException('Category not found');
        }

        return $this->each($user, $uuids, function (Image $image) use ($user, $category) {
            if (($image->category_id ?? null) === $category?->id) {
                return false;
            }
            if ($category === null) {
                $this->categories->removeImage($user, $image);
            } else {
                $this->categories->addImage($user, $image, $category);
            }

            return true;
        });
    }

    /**
     * Adds the images to one folder (they stay in their other folders). The folder must be one the caller may add
     * images to; otherwise the whole action is refused. An image already in the folder counts as unchanged.
     * @param array<int, string> $uuids
     * @return array{changed: int, unchanged: int, skipped: int, failed: int}
     */
    public function addToFolder(User $user, array $uuids, int $albumId): array
    {
        $album = Album::addableBy($user->id)->find($albumId);
        if ($album === null) {
            throw new AuthorizationException('You may not add images to this folder');
        }

        $alreadyThere = $album->images()->whereIn('images.uuid', BrowserIds::valid($uuids))->pluck('images.uuid')->flip();

        return $this->each($user, $uuids, function (Image $image) use ($user, $album, $alreadyThere) {
            if ($alreadyThere->has($image->uuid)) {
                return false;
            }
            $this->albums->addImage($user, $image, $album);

            return true;
        });
    }

    /**
     * Moves the images to Recently deleted (soft delete; the files stay for the grace period). Images that are not mine
     * (shared ones) or already deleted are skipped.
     * @param array<int, string> $uuids
     * @return array{changed: int, unchanged: int, skipped: int, failed: int}
     */
    public function moveToRecentlyDeleted(User $user, array $uuids): array
    {
        return $this->each($user, $uuids, function (Image $image) {
            $image->delete();

            return true;
        });
    }

    /**
     * A sentence for the toast: what happened, with the counts that are not zero.
     * @param array{changed: int, unchanged: int, skipped: int, failed: int} $result
     * @return array{message: string, kind: string}
     */
    public static function summary(array $result, string $doneText, string $unchangedText): array
    {
        $images = fn (int $n) => $n . ' ' . ($n === 1 ? 'image' : 'images');
        $parts = [];
        if ($result['changed'] > 0) {
            $parts[] = $images($result['changed']) . ' ' . $doneText;
        }
        if ($result['unchanged'] > 0) {
            $parts[] = $images($result['unchanged']) . ' ' . $unchangedText;
        }
        if ($result['skipped'] > 0) {
            $parts[] = $result['skipped'] . ' skipped (not yours, or deleted)';
        }
        if ($result['failed'] > 0) {
            $parts[] = $result['failed'] . ' failed';
        }

        return [
            'message' => $parts === [] ? 'Nothing was selected.' : implode('. ', $parts) . '.',
            'kind' => $result['failed'] > 0 ? 'error' : ($result['changed'] > 0 ? 'success' : 'info'),
        ];
    }

    /** @return array{changed: int, unchanged: int, skipped: int, failed: int} */
    private function each(User $user, array $uuids, callable $apply): array
    {
        // Every distinct id asked for counts: one that is not even a uuid is "skipped" like any id that is not mine.
        $requested = BrowserIds::distinct($uuids);
        $uuids = BrowserIds::valid($requested);
        // Postgres refuses a query with more than about 65,000 values, so a very long selection is looked up in chunks.
        $images = collect(array_chunk($uuids, self::LOOKUP_CHUNK_SIZE))
            ->flatMap(fn (array $chunk) => Image::ownedBy($user->id)->whereIn('uuid', $chunk)->get());
        $result = ['changed' => 0, 'unchanged' => 0, 'skipped' => count($requested) - $images->count(), 'failed' => 0];

        foreach ($images as $image) {
            try {
                $changed = DB::transaction(fn () => $apply($image));
                $result[$changed ? 'changed' : 'unchanged']++;
            } catch (Throwable $e) {
                $result['failed']++;
                Log::warning('Bulk image action failed for one image', ['uuid' => $image->uuid, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }
}
