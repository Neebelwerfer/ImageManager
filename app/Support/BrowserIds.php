<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Image ids that come from the browser (ticked cards, "Select all", a cards request). They are untrusted: anything that
 * is not a string cannot be an id, and anything that is not a UUID can match no image and must not reach Postgres, which
 * refuses a malformed uuid with an error instead of finding nothing.
 */
final class BrowserIds
{
    /** @return array<int, string> the distinct strings, in the order sent */
    public static function distinct(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, 'is_string')));
    }

    /** @return array<int, string> the distinct well-formed UUIDs, in the order sent, at most $max of them (null = no cap) */
    public static function valid(array $ids, ?int $max = null): array
    {
        $valid = array_values(array_filter(self::distinct($ids), fn (string $id) => Str::isUuid($id)));

        return $max === null ? $valid : array_slice($valid, 0, $max);
    }
}
