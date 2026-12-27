<?php

namespace App\Support;

/**
 * The date a photo was taken, read from the text a camera writes into the picture ("2024:06:14 15:32:05").
 * Anything that is not a real date (blank, all zero, garbage) is no date, so the caller falls back to the upload time.
 */
final class ExifDate
{
    /** The picture's tags that hold the time of shooting, best first. */
    private const TAGS_BEST_FIRST = ['DateTimeOriginal', 'DateTimeDigitized'];

    /** @param array<string, mixed>|false $exif the result of exif_read_data */
    public static function fromExif(array|false $exif): ?string
    {
        if ($exif === false) {
            return null;
        }
        foreach (self::TAGS_BEST_FIRST as $tag) {
            $date = self::parse($exif[$tag] ?? null);
            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    /** "Y-m-d H:i:s" (the camera's clock time, no zone), or null when the text is not a real date. */
    public static function parse(mixed $text): ?string
    {
        if (!is_string($text)) {
            return null;
        }
        $text = trim($text, " \t\n\r\0");
        if (!preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $text, $m)) {
            return null;
        }
        [, $year, $month, $day, $hour, $minute, $second] = array_map('intval', $m);
        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }
}
