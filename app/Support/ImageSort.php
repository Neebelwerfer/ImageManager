<?php

namespace App\Support;

/**
 * M14: how a grid is ordered. `sort` says by what, `dir` which way. Anything unknown counts as the default, so a hand-edited
 * address never breaks a page; the endpoints refuse unknown values instead (see ImageGridController).
 */
final class ImageSort
{
    /** When the picture was taken (camera clock), or when it was added if the file has no date. */
    public const TAKEN = 'taken';
    /** When it was uploaded. */
    public const ADDED = 'added';
    /** My own star rating; unrated images come last whichever way it is turned. */
    public const RATING = 'rating';
    public const SORTS = [self::TAKEN, self::ADDED, self::RATING];

    public const DESC = 'desc';
    public const ASC = 'asc';
    public const DIRECTIONS = [self::DESC, self::ASC];

    public const DEFAULT_SORT = self::TAKEN;
    public const DEFAULT_DIRECTION = self::DESC;

    public static function cleanSort(?string $sort): string
    {
        return in_array($sort, self::SORTS, true) ? $sort : self::DEFAULT_SORT;
    }

    public static function cleanDirection(?string $direction): string
    {
        return in_array($direction, self::DIRECTIONS, true) ? $direction : self::DEFAULT_DIRECTION;
    }

    /** The label of each sort in the toolbar. */
    public static function label(string $sort): string
    {
        return match ($sort) {
            self::ADDED => 'Date added',
            self::RATING => 'My rating',
            default => 'Date taken',
        };
    }
}
