<?php

namespace App\Services;

use App\Models\Image;
use App\Models\User;
use App\Support\Enums\DuplicateMode;

/**
 * Looks for images the user already owns that match a new upload. Only the caller's own, not deleted
 * images are compared, and only those that have the hash in question (old images have none).
 */
class DuplicateFinder
{
    public function __construct(private readonly ImageHasher $hasher)
    {
    }

    /**
     * Every match, best first. Not capped: the user looks through the list.
     * @return array<int, array{uuid: string, score: float}>
     */
    public function find(User $user, string|DuplicateMode $mode, int $percent, string $originalSha256, string $visualHash): array
    {
        $mode = $mode instanceof DuplicateMode ? $mode : DuplicateMode::from($mode);
        $matches = [];

        if ($mode === DuplicateMode::Exact) {
            foreach (Image::ownedBy($user->id)->where('original_sha256', $originalSha256)->pluck('uuid') as $uuid) {
                $matches[] = ['uuid' => $uuid, 'score' => 100.0];
            }
        } elseif ($mode === DuplicateMode::Confidence) {
            $candidates = Image::ownedBy($user->id)->whereNotNull('image_hash')->select('uuid', 'image_hash')->cursor();
            foreach ($candidates as $candidate) {
                $score = $this->hasher->similarityPercent($visualHash, $candidate->image_hash);
                if ($score >= $percent) {
                    $matches[] = ['uuid' => $candidate->uuid, 'score' => $score];
                }
            }
        }

        usort($matches, fn (array $a, array $b) => $b['score'] <=> $a['score']);
        return $matches;
    }
}