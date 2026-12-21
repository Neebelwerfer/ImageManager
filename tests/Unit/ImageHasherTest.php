<?php

namespace Tests\Unit;

use App\Services\ImageHasher;
use PHPUnit\Framework\TestCase;
use Tests\Support\MakesPhotos;

/** The clean 16x16 average hash used for the Confidence duplicate check (decisions.md, 2026-12-20). */
class ImageHasherTest extends TestCase
{
    use MakesPhotos;

    public function test_hash_is_256_zeros_and_ones(): void
    {
        $hash = (new ImageHasher())->visualHash($this->webpBytes($this->photo(1)));

        $this->assertMatchesRegularExpression('/^[01]{256}$/', $hash);
    }

    public function test_same_picture_scores_100_and_a_resized_copy_scores_high(): void
    {
        $hasher = new ImageHasher();
        $original = $this->photo(7, 1200, 900);

        $hash = $hasher->visualHash($this->thumbnailBytes($original));

        $this->assertSame(100.0, $hasher->similarityPercent($hash, $hasher->visualHash($this->thumbnailBytes($original))));
        $copy = $hasher->visualHash($this->thumbnailBytes($this->resized($original, 400)));
        $this->assertGreaterThanOrEqual(95.0, $hasher->similarityPercent($hash, $copy));
    }

    public function test_different_pictures_score_well_below_95(): void
    {
        $hasher = new ImageHasher();

        for ($seed = 1; $seed <= 10; $seed++) {
            $score = $hasher->similarityPercent(
                $hasher->visualHash($this->webpBytes($this->photo($seed))),
                $hasher->visualHash($this->webpBytes($this->photo($seed + 100)))
            );
            $this->assertLessThan(90.0, $score, "seed $seed scored $score");
        }
    }

    public function test_similarity_of_unequal_hashes_is_zero_and_bytes_that_are_not_an_image_throw(): void
    {
        $hasher = new ImageHasher();

        $this->assertSame(0.0, $hasher->similarityPercent('0101', '010'));
        $this->expectException(\InvalidArgumentException::class);
        // GD prints its own warning for garbage input; the hasher silences it, PHPUnit would still list it.
        set_error_handler(fn () => true);
        try {
            $hasher->visualHash('not an image');
        } finally {
            restore_error_handler();
        }
    }
}
