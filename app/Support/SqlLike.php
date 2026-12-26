<?php

namespace App\Support;

/** LIKE / ILIKE patterns from text a person typed: "%" and "_" (and the escape character) are matched literally. */
final class SqlLike
{
    /** A pattern that matches any text containing $term. Postgres uses the backslash as the default LIKE escape. */
    public static function containing(string $term): string
    {
        return '%' . addcslashes($term, '\\%_') . '%';
    }
}
