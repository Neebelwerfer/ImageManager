<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageTraits;
use App\Models\Traits;
use App\Models\User;
use App\Support\Enums\AlbumAbility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M4: the owner's "Recently deleted" rules. Only the owner ever reaches a deleted image, and only while it is still
 * inside the grace period; anything else (other people's ids, live images, unknown ids, images already past the
 * grace period) is ignored without an error, so the answer never reveals that an id exists.
 */
class DeletedImageService
{
    /** More ids than a page can show means a tampered request; the rest are ignored instead of becoming a huge query. */
    private const MAX_IDS_PER_ACTION = 1000;

    public function __construct(private readonly ImageAccess $access)
    {
    }

    /** Ids the browser sent: anything that is not a UUID can match nothing, and must not reach the database as one. */
    private function validUuids(array $uuids): array
    {
        $valid = array_filter($uuids, fn ($id) => is_string($id) && Str::isUuid($id));

        return array_slice(array_values($valid), 0, self::MAX_IDS_PER_ACTION);
    }

    /** The user's own soft-deleted images that can still be restored, newest deletion first. */
    public function listFor(User $user): Builder
    {
        return Image::restorable()->ownedBy($user->id)->orderByDesc('deleted_at');
    }

    /**
     * Brings the given images back with their category, tags and albums. A link to an album the user may no longer
     * add images to (demoted, removed, or not allowed any more) is dropped, because restoring must not be a way
     * around the album rules. Missing trait rows are created (traits made while the image was deleted skipped it).
     *
     * @param  array<int, string>  $uuids
     * @return array{restored: int, dropped_albums: array<int, string>} full paths ("Family / 2025") of the folders that were skipped
     */
    public function restore(User $user, array $uuids): array
    {
        $restoredCount = 0;
        $droppedAlbums = [];

        DB::transaction(function () use ($user, $uuids, &$restoredCount, &$droppedAlbums) {
            // Locked, so a second tab restoring the same image waits and then finds nothing left to restore.
            foreach ($this->listFor($user)->whereIn('uuid', $this->validUuids($uuids))->lockForUpdate()->get() as $image) {
                $image->restore();
                $restoredCount++;

                foreach ($image->albums()->get() as $album) {
                    if (! $this->access->albumCan($user, $album, AlbumAbility::AddImages)) {
                        $image->albums()->detach($album->id);
                        $droppedAlbums[$album->id] = $album;
                    }
                }

                $this->addMissingTraits($user, $image);
            }
        });

        // Paths, not names: two dropped folders may share a name.
        return ['restored' => $restoredCount, 'dropped_albums' => array_values(app(AlbumService::class)->fullPaths(array_values($droppedAlbums)))];
    }

    /**
     * Removes the given deleted images for good now (rows and files), the same end state as the scheduled purge.
     *
     * @param  array<int, string>  $uuids
     * @return int how many were removed
     */
    public function deleteNow(User $user, array $uuids): int
    {
        $removedCount = 0;
        foreach ($this->listFor($user)->whereIn('uuid', $this->validUuids($uuids))->pluck('uuid') as $uuid) {
            if (Image::forceDeleteIfStillDeleted($uuid)) {
                $removedCount++;
            }
        }

        return $removedCount;
    }

    private function addMissingTraits(User $user, Image $image): void
    {
        $haveTraitIds = ImageTraits::where('image_uuid', $image->uuid)->pluck('trait_id');

        foreach (Traits::owned($user->id)->whereNotIn('id', $haveTraitIds)->get() as $trait) {
            app(ImageService::class)->addTrait($image->uuid, $trait->id, $user->id, $trait->default);
        }
    }
}
