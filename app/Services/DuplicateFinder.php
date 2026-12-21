<?php

namespace App\Services;

use App\Models\Image;
use App\Models\User;
use App\Support\Enums\DuplicateMode;

/**
 * Looks for an image the user already owns that matches a new upload. Only the caller's own, not deleted
 * images are compared, and only those that have the hash in question (old images have none).
 */
class DuplicateFinder
{
    public function __construct(private readonly ImageHasher $hasher)
    {
    }

    /** @return array{uuid: string, score: float}|null the closest match at or above $percent, or null */
    public function find(User $user, string|DuplicateMode $mode, int $percent, string $originalSha256, string $visualHash): ?array
    {
        $mode = $mode instanceof DuplicateMode ? $mode : DuplicateMode::from($mode);

        if ($mode === DuplicateMode::Exact) {
            $uuid = Image::ownedBy($user->id)->where('original_sha256', $originalSha256)->value('uuid');
            return $uuid === null ? null : ['uuid' => $uuid, 'score' => 100.0];
        }

        if ($mode === DuplicateMode::Confidence) {
            $best = null;
            $candidates = Image::ownedBy($user->id)->whereNotNull('image_hash')->select('uuid', 'image_hash')->cursor();
            foreach ($candidates as $candidate) {
                $score = $this->hasher->similarityPercent($visualHash, $candidate->image_hash);
                if ($score >= $percent && ($best === null || $score > $best['score'])) {
                    $best = ['uuid' => $candidate->uuid, 'score' => $score];
                }
            }
            return $best;
        }

        return null;
    }
}
