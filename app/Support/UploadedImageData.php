<?php

namespace App\Support;

use App\Support\Enums\DuplicateMode;
use Illuminate\Http\UploadedFile;

/** One validated upload request, ready for ImageUploadService. */
final class UploadedImageData
{
    /**
     * @param string[] $tagNames
     * @param int[] $albumIds
     */
    public function __construct(
        public readonly string $id,
        public readonly UploadedFile $original,
        public readonly UploadedFile $scaled,
        public readonly UploadedFile $thumbnail,
        public readonly ?int $categoryId,
        public readonly array $tagNames,
        public readonly array $albumIds,
        public readonly DuplicateMode $duplicateMode,
        public readonly int $duplicatePercent,
        public readonly bool $force,
    ) {
    }
}
