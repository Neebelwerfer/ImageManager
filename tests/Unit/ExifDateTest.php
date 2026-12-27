<?php

namespace Tests\Unit;

use App\Support\ExifDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M14 U57: only a real "Y:m:d H:i:s" is a date taken; everything else falls back to the upload time. */
class ExifDateTest extends TestCase
{
    public function test_a_normal_camera_date_is_read_as_the_cameras_clock_time(): void
    {
        $this->assertSame('2024-06-14 15:32:05', ExifDate::parse('2024:06:14 15:32:05'));
    }

    public function test_a_trailing_nul_and_spaces_are_ignored(): void
    {
        $this->assertSame('2024-06-14 15:32:05', ExifDate::parse("2024:06:14 15:32:05\0"));
        $this->assertSame('2024-06-14 15:32:05', ExifDate::parse(" 2024:06:14 15:32:05 "));
    }

    public function test_a_future_date_is_accepted_as_it_is(): void
    {
        $this->assertSame('2999-01-01 00:00:00', ExifDate::parse('2999:01:01 00:00:00'));
    }

    #[DataProvider('notDates')]
    public function test_text_that_is_not_a_real_date_is_no_date(mixed $text): void
    {
        $this->assertNull(ExifDate::parse($text));
    }

    public static function notDates(): array
    {
        return [
            'zero date' => ['0000:00:00 00:00:00'],
            'blank camera default' => ['    :  :     :  :  '],
            'garbage' => ['yesterday afternoon'],
            'empty' => [''],
            'null' => [null],
            'a number' => [20240614],
            'day 31 in a 30-day month' => ['2024:06:31 10:00:00'],
            'hour 24' => ['2024:06:14 24:00:00'],
            'dashes not colons' => ['2024-06-14 15:32:05'],
        ];
    }

    public function test_the_original_shooting_time_wins_over_the_digitized_time(): void
    {
        $exif = ['DateTimeDigitized' => '2020:01:01 00:00:00', 'DateTimeOriginal' => '2019:05:05 05:05:05'];
        $this->assertSame('2019-05-05 05:05:05', ExifDate::fromExif($exif));
    }

    public function test_the_digitized_time_is_used_when_the_original_is_unusable(): void
    {
        $exif = ['DateTimeOriginal' => '0000:00:00 00:00:00', 'DateTimeDigitized' => '2020:01:01 10:00:00'];
        $this->assertSame('2020-01-01 10:00:00', ExifDate::fromExif($exif));
    }

    public function test_no_exif_at_all_is_no_date(): void
    {
        $this->assertNull(ExifDate::fromExif(false));
        $this->assertNull(ExifDate::fromExif([]));
    }
}
