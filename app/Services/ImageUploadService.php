<?php

namespace App\Services;

use App\Exceptions\RuleViolation;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Support\Enums\DuplicateMode;
use App\Support\ExifDate;
use App\Support\ExifReader;
use App\Support\UploadedImageData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Stores one browser-made image in a single transaction (plan M3, "Upload"). Nothing is staged: the image row,
 * its tags, category and albums and the three plain files all exist afterwards, or none of them do.
 * The browser sends no hashes; every hash is computed here from the files received.
 */
class ImageUploadService
{
    /**
     * First key of the two-key advisory lock (the second is the user id). Postgres has one key space for all advisory
     * locks, so a lock keyed by the raw user id would collide with any later lock keyed by another table's id.
     */
    private const UPLOAD_LOCK_NAMESPACE = 1;

    public function __construct(
        private readonly ImageHasher $hasher,
        private readonly DuplicateFinder $duplicates,
        private readonly ImageService $images,
        private readonly TagService $tags,
        private readonly CategoryService $categories,
        private readonly AlbumService $albums,
    ) {
    }

    /**
     * @return array{status: 'created'|'already_done', uuid: string}|array{status: 'duplicate', mode: string, matches: array<int, array{uuid: string, score: float}>}
     * @throws ValidationException for an id that is not usable, or tags, a category or albums the user may not use
     */
    public function store(User $user, UploadedImageData $data): array
    {
        $writtenPaths = [];

        try {
            return DB::transaction(function () use ($user, $data, &$writtenPaths) {
                // One user's uploads take turns here, so two look-alikes in one batch cannot both pass the duplicate check.
                DB::select('select pg_advisory_xact_lock(?, ?)', [self::UPLOAD_LOCK_NAMESPACE, $user->id]);

                $existing = Image::withTrashed()->find($data->id);
                if ($existing !== null) {
                    if ($existing->owner_id !== $user->id) {
                        // A plain 422 on `id`, the same field as a badly formed id, that does not say the id
                        // belongs to someone: ids must not become a way to probe for other users' images.
                        throw $this->unusableIdError();
                    }
                    return ['status' => 'already_done', 'uuid' => $existing->uuid];
                }

                $originalSha256 = hash_file('sha256', $data->original->getRealPath());
                $thumbnailBytes = file_get_contents($data->thumbnail->getRealPath());
                try {
                    $visualHash = $this->hasher->visualHash($thumbnailBytes);
                } catch (InvalidArgumentException) {
                    // The request only checked the webp header; a broken body is the client's fault, not a server error.
                    throw ValidationException::withMessages(['thumbnail' => 'The thumbnail could not be read.']);
                }

                if (!$data->force && $data->duplicateMode !== DuplicateMode::Off) {
                    $matches = $this->duplicates->find($user, $data->duplicateMode, $data->duplicatePercent, $originalSha256, $visualHash);
                    if ($matches !== []) {
                        $matches = array_map(fn (array $match) => ['uuid' => $match['uuid'], 'score' => round($match['score'], 1)], $matches);
                        return ['status' => 'duplicate', 'mode' => $data->duplicateMode->value, 'matches' => $matches];
                    }
                }

                [$widthPx, $heightPx, $mime, $takenAtExif] = $this->inspectOriginal($data->original);
                $image = new Image();
                $image->forceFill([
                    'uuid' => $data->id,
                    'owner_id' => $user->id,
                    'width' => $widthPx,
                    'height' => $heightPx,
                    'format' => explode('/', $mime)[1],
                    'image_hash' => $visualHash,
                    'original_sha256' => $originalSha256,
                    // No readable EXIF date: the time it was added, in the Pi's local time like camera clocks.
                    'taken_at' => $takenAtExif ?? now(config('app.local_timezone'))->format('Y-m-d H:i:s'),
                    'taken_at_source' => $takenAtExif !== null ? Image::TAKEN_AT_FROM_EXIF : Image::TAKEN_AT_FROM_ADDED,
                ]);
                try {
                    $image->save();
                } catch (UniqueConstraintViolationException) {
                    // The lock above is per user, so another user's upload with the same id can win the race
                    // between the existence check and this insert. Same answer as the sequential case.
                    throw $this->unusableIdError();
                }

                $this->attachMetadata($user, $image, $data);
                $this->writeFiles($image, $data, $writtenPaths);

                return ['status' => 'created', 'uuid' => $image->uuid];
            });
        } catch (Throwable $e) {
            // Remove only what this request wrote: the id may belong to an existing image whose files must stay.
            foreach ($writtenPaths as $path) {
                try {
                    Storage::disk('local')->delete($path);
                } catch (Throwable) {
                    // Keep the original error; a leftover file is better than hiding why the upload failed.
                }
            }
            throw $e;
        }
    }

    private function unusableIdError(): ValidationException
    {
        return ValidationException::withMessages(['id' => 'This id can not be used.']);
    }

    /**
     * Width and height as the picture looks when held the right way up (phones store portraits sideways with a tag),
     * its type read from the bytes, and the date taken from its EXIF (null when it has none).
     * @return array{0: int, 1: int, 2: string, 3: ?string}
     */
    private function inspectOriginal(UploadedFile $original): array
    {
        $info = getimagesize($original->getRealPath());
        [$widthPx, $heightPx, $mime] = [$info[0], $info[1], $info['mime']];
        $orientation = 1;
        $exif = ExifReader::read($original->getRealPath(), $mime);
        $takenAt = ExifDate::fromExif($exif);
        // The sideways tag is only applied to JPEG here (as before M14); the browser decides how it shows other formats.
        if ($mime === 'image/jpeg') {
            $orientation = (int) ($exif['Orientation'] ?? 1);
        }
        $upright = in_array($orientation, [5, 6, 7, 8], true);

        return [$upright ? $heightPx : $widthPx, $upright ? $widthPx : $heightPx, $mime, $takenAt];
    }

    private function attachMetadata(User $user, Image $image, UploadedImageData $data): void
    {
        try {
            if ($data->categoryId !== null) {
                $this->categories->addImage($user, $image, ImageCategory::findOrFail($data->categoryId));
            }
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['category' => 'That category can not be used.']);
        }

        foreach ($data->tagNames as $name) {
            try {
                $tag = $this->tags->getOrCreate($name);
            } catch (RuleViolation $e) {
                throw ValidationException::withMessages(['tags' => "Tag '$name': " . $e->getMessage()]);
            }
            $this->images->addTag($user, $image, $tag);
        }

        foreach ($data->albumIds as $albumId) {
            try {
                $this->albums->addImage($user, $image, (int) $albumId);
            } catch (ModelNotFoundException | AuthorizationException) {
                throw ValidationException::withMessages(['albums' => 'You can not add images to that folder.']);
            }
        }
    }

    /** Scaled copy, thumbnail, then the original (largest last), stored as plain files and streamed so memory stays flat. */
    private function writeFiles(Image $image, UploadedImageData $data, array &$writtenPaths): void
    {
        $disk = Storage::disk('local');
        $files = [
            [$image->getImagePath(), $data->scaled->getRealPath()],
            [$image->getThumbnailPath(), $data->thumbnail->getRealPath()],
            [$image->getOriginalImagePath(), $data->original->getRealPath()],
        ];

        foreach ($files as [$path, $sourcePath]) {
            $disk->makeDirectory(dirname($path));
            // Noted before the write: a write that stops halfway leaves a partial file at this path, and the cleanup must remove it.
            $writtenPaths[] = $path;
            $source = fopen($sourcePath, 'rb');
            try {
                $written = $source !== false && $disk->writeStream($path, $source);
            } finally {
                if (is_resource($source)) {
                    fclose($source);
                }
            }
            if ($written === false) {
                throw new RuntimeException("Could not write $path");
            }
        }
    }
}
