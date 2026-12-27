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

    /** The EXIF TIFF block that holds this exact text as a date tag (also junk, for the edge cases). */
    private function exifTiffWithDateText(string $dateText, string $tag = 'DateTimeOriginal'): string
    {
        $tagNumber = $tag === 'DateTimeDigitized' ? 0x9004 : 0x9003;
        $text = $dateText . "\x00";
        $exifIfdOffset = 26;
        $textOffset = $exifIfdOffset + 2 + 12 + 4;

        return "II*\x00\x08\x00\x00\x00"
            . pack('v', 1) . pack('vvVV', 0x8769, 4, 1, $exifIfdOffset) . pack('V', 0) // IFD0: pointer to the Exif IFD
            . pack('v', 1) . pack('vvVV', $tagNumber, 2, strlen($text), $textOffset) . pack('V', 0) // Exif IFD: the date text
            . $text;
    }

    /** A JPEG whose EXIF holds this exact text as its DateTimeOriginal (also junk, for the edge cases). */
    protected function withExifDateText(string $jpegBytes, string $dateText, string $tag = 'DateTimeOriginal'): string
    {
        $segment = "Exif\x00\x00" . $this->exifTiffWithDateText($dateText, $tag);

        return substr($jpegBytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($segment) + 2) . $segment . substr($jpegBytes, 2);
    }

    /** A WebP with an EXIF chunk after the picture data (the RIFF size is corrected). */
    protected function webpWithExifDateText(string $webpBytes, string $dateText): string
    {
        $tiff = $this->exifTiffWithDateText($dateText);
        $chunk = 'EXIF' . pack('V', strlen($tiff)) . $tiff . (strlen($tiff) % 2 === 1 ? "\x00" : '');
        $bytes = $webpBytes . $chunk;

        return substr($bytes, 0, 4) . pack('V', strlen($bytes) - 8) . substr($bytes, 8);
    }

    /** A PNG with an eXIf chunk before the end marker. */
    protected function pngWithExifDateText(string $pngBytes, string $dateText): string
    {
        $tiff = $this->exifTiffWithDateText($dateText);
        $chunk = pack('N', strlen($tiff)) . 'eXIf' . $tiff . pack('N', crc32('eXIf' . $tiff));
        $iend = strlen($pngBytes) - 12;

        return substr($pngBytes, 0, $iend) . $chunk . substr($pngBytes, $iend);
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
