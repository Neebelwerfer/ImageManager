<?php

namespace Tests\Support;

use GdImage;

/**
 * Real, decodable "photos" for upload tests. A photo is a grid of colour blocks chosen by its seed, so:
 * the same seed at another size is a resized copy (similar 16x16 hash), another seed is a different photo.
 */
trait MakesPhotos
{
    private const PHOTO_BLOCK_COLUMNS = 6;
    private const PHOTO_BLOCK_ROWS = 4;
    private const THUMBNAIL_SIDE_PX = 256;

    protected function photo(int $seed, int $widthPx = 640, int $heightPx = 480): GdImage
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($widthPx, $heightPx);
        for ($row = 0; $row < self::PHOTO_BLOCK_ROWS; $row++) {
            for ($column = 0; $column < self::PHOTO_BLOCK_COLUMNS; $column++) {
                $colour = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagefilledrectangle(
                    $image,
                    intdiv($column * $widthPx, self::PHOTO_BLOCK_COLUMNS),
                    intdiv($row * $heightPx, self::PHOTO_BLOCK_ROWS),
                    intdiv(($column + 1) * $widthPx, self::PHOTO_BLOCK_COLUMNS) - 1,
                    intdiv(($row + 1) * $heightPx, self::PHOTO_BLOCK_ROWS) - 1,
                    $colour
                );
            }
        }
        return $image;
    }

    protected function resized(GdImage $image, int $widthPx): GdImage
    {
        return imagescale($image, $widthPx);
    }

    protected function jpegBytes(GdImage $image, int $quality = 90): string
    {
        ob_start();
        imagejpeg($image, null, $quality);
        return (string) ob_get_clean();
    }

    protected function pngBytes(GdImage $image): string
    {
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }

    protected function webpBytes(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, 80);
        return (string) ob_get_clean();
    }

    /** The 256px thumbnail the browser would send. */
    protected function thumbnailBytes(GdImage $image): string
    {
        $longSide = max(imagesx($image), imagesy($image));
        if ($longSide <= self::THUMBNAIL_SIDE_PX) {
            return $this->webpBytes($image);
        }
        $scale = self::THUMBNAIL_SIDE_PX / $longSide;
        return $this->webpBytes(imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale)));
    }

    /** Append junk after the data so a real file reaches a size, without changing what it is. */
    protected function paddedTo(string $bytes, int $sizeBytes): string
    {
        return strlen($bytes) >= $sizeBytes ? $bytes : $bytes . str_repeat("\0", $sizeBytes - strlen($bytes));
    }

    /** A JPEG with an EXIF orientation tag (6 = the phone held upright, stored sideways). */
    protected function withExifOrientation(string $jpegBytes, int $orientation): string
    {
        $tiff = "II*\x00\x08\x00\x00\x00"                       // little-endian header, first IFD at offset 8
            . pack('v', 1)                                       // one entry
            . pack('vvVv', 0x0112, 3, 1, $orientation) . "\x00\x00" // Orientation, SHORT, count 1, value
            . pack('V', 0);                                      // no next IFD
        $segment = "Exif\x00\x00" . $tiff;
        return substr($jpegBytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($segment) + 2) . $segment . substr($jpegBytes, 2);
    }
}
