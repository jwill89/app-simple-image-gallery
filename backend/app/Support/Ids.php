<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Record ids out of a JSON body, where anything can stand in an id's place. A cast won't do:
 * intval() makes 0 or 1 of a list or an object, and a whole number past PHP's own range arrives
 * as a float, which it refuses with an error.
 */
final class Ids
{
    /** The value as a whole number (digits in a string count), or null when it isn't one. */
    public static function one(mixed $value): ?int
    {
        // filter_var() reads true as 1.
        return is_bool($value) ? null : filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
    }

    /**
     * The value as a list of whole numbers, or null when it is anything else.
     *
     * @return list<int>|null
     */
    public static function list(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $ids = array_map(self::one(...), $value);

        return in_array(null, $ids, true) ? null : $ids;
    }
}
