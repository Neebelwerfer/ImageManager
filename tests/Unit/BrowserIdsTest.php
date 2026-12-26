<?php

namespace Tests\Unit;

use App\Support\BrowserIds;
use App\Support\SqlLike;
use PHPUnit\Framework\TestCase;

/** M11: the one cleaner for id lists from the browser, and the one LIKE pattern for typed text. */
class BrowserIdsTest extends TestCase
{
    private const A = '0b6f2c5e-8a43-4d2b-9c1e-2f3a4b5c6d7e';
    private const B = '1c7a3d6f-9b54-4e3c-8d2f-3a4b5c6d7e8f';

    public function test_distinct_keeps_strings_once_in_the_order_sent(): void
    {
        $this->assertSame([self::A, 'junk', self::B], BrowserIds::distinct([self::A, 'junk', 7, null, ['x'], self::A, self::B]));
    }

    public function test_valid_keeps_only_uuids_once_and_cuts_at_the_cap(): void
    {
        $this->assertSame([self::A, self::B], BrowserIds::valid([self::A, 'junk', 7, self::A, self::B, "' or 1=1"]));
        $this->assertSame([self::A], BrowserIds::valid([self::A, self::A, self::B], 1), 'the cap counts distinct ids');
        $this->assertSame([], BrowserIds::valid([]));
    }

    public function test_like_pattern_matches_typed_wildcards_literally(): void
    {
        $this->assertSame('%50\\%\\_off\\\\%', SqlLike::containing('50%_off\\'));
        $this->assertSame('%dog%', SqlLike::containing('dog'));
    }
}
