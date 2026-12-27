<?php

namespace App\Support;

/** Limits for one uploaded image (plan M3, "Upload"). Sizes are checked from the files themselves, never from client claims. */
final class UploadLimits
{
    /** Raised from 40 MB in M15 (wedding photos of 40 MB and more). The Pi's PHP and nginx limits must allow this plus the scaled copy and thumbnail (deploy/INSTALL-PI.md). */
    public const ORIGINAL_MAX_BYTES = 60 * 1024 * 1024;
    public const SCALED_MAX_BYTES = 8 * 1024 * 1024;
    public const THUMBNAIL_MAX_BYTES = 512 * 1024;

    /** The scaled copy must fit in either 1920x1080 (landscape) or 1080x1920 (portrait). */
    public const SCALED_LONG_SIDE_PX = 1920;
    public const SCALED_SHORT_SIDE_PX = 1080;
    public const THUMBNAIL_MAX_SIDE_PX = 256;

    /** `images.width` and `images.height` are Postgres smallints, which are always signed (max 32767). */
    public const ORIGINAL_MAX_SIDE_PX = 32767;

    /** The visual hash is a square grid of this many cells per side: 16 x 16 = 256 bits. */
    public const HASH_GRID_SIDE_CELLS = 16;

    public const DUP_PERCENT_MIN = 50;
    public const DUP_PERCENT_MAX = 100;
    public const DUP_PERCENT_DEFAULT = 95;

    public const MAX_TAGS_PER_IMAGE = 50;
    public const MAX_ALBUMS_PER_IMAGE = 50;

    public const ORIGINAL_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

    public const UUID_V4_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
}
