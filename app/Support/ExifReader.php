<?php

namespace App\Support;

/**
 * The EXIF data of an uploaded original, for the formats that can carry it. PHP's exif_read_data only opens JPEG and
 * TIFF files, so for WebP and PNG the EXIF block (a small TIFF structure inside a chunk of the file) is cut out and handed
 * to it as a stream. Other formats (GIF, BMP, AVIF) give no EXIF.
 */
final class ExifReader
{
    /** A real EXIF block is a few KB; a chunk claiming more than this is not read (a broken or hostile file). */
    private const EXIF_BLOCK_MAX_BYTES = 1024 * 1024;

    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** Some writers put this before the TIFF header inside the chunk. */
    private const EXIF_PREFIX = "Exif\0\0";

    /** @return array<string, mixed>|false false when the file has no readable EXIF */
    public static function read(string $path, string $mime): array|false
    {
        if ($mime === 'image/jpeg') {
            return @exif_read_data($path);
        }
        $tiff = match ($mime) {
            'image/webp' => self::chunkData($path, 'EXIF', littleEndianSizes: true, headerBytes: 12),
            'image/png' => self::chunkData($path, 'eXIf', littleEndianSizes: false, headerBytes: 8),
            default => null,
        };
        if ($tiff === null) {
            return false;
        }
        if (str_starts_with($tiff, self::EXIF_PREFIX)) {
            $tiff = substr($tiff, strlen(self::EXIF_PREFIX));
        }
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $tiff);
        rewind($stream);
        try {
            return @exif_read_data($stream);
        } finally {
            fclose($stream);
        }
    }

    /** The data of the first chunk with this name, found by hopping from chunk to chunk (the picture data is skipped, never read). */
    private static function chunkData(string $path, string $name, bool $littleEndianSizes, int $headerBytes): ?string
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            return null;
        }
        try {
            $head = fread($file, $headerBytes);
            $isRiffWebp = !$littleEndianSizes || (strlen($head) === 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP');
            $isPng = $littleEndianSizes || $head === self::PNG_SIGNATURE;
            if (!$isRiffWebp || !$isPng) {
                return null;
            }
            while (($chunkHeader = fread($file, 8)) !== false && strlen($chunkHeader) === 8) {
                $size = $littleEndianSizes ? unpack('V', substr($chunkHeader, 4, 4))[1] : unpack('N', substr($chunkHeader, 0, 4))[1];
                $type = $littleEndianSizes ? substr($chunkHeader, 0, 4) : substr($chunkHeader, 4, 4);
                if ($type === $name) {
                    return $size > 0 && $size <= self::EXIF_BLOCK_MAX_BYTES ? (fread($file, $size) ?: null) : null;
                }
                // WebP chunks are padded to an even size; a PNG chunk ends with a 4-byte checksum.
                $skip = $littleEndianSizes ? $size + ($size % 2) : $size + 4;
                if (fseek($file, $skip, SEEK_CUR) !== 0) {
                    return null;
                }
            }

            return null;
        } finally {
            fclose($file);
        }
    }
}
