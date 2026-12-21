<?php

namespace App\Support\Enums;

/** How an upload is checked against the owner's own images. */
enum DuplicateMode: string
{
    case Off = 'off';
    /** Same file bytes (SHA-256 of the original). */
    case Exact = 'exact';
    /** Same picture in another size or quality (visual hash of the thumbnail, score in percent). */
    case Confidence = 'confidence';
}
