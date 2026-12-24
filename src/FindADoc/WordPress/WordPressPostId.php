<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Statamic\Entries\Entry;

/**
 * The integer id the WordPress-shaped payload gives an entry.
 *
 * An entry the WordPress import created keeps the id WordPress gave it, under
 * `wordpress_source.id`, so the app sees the id it saw before. An entry made in
 * Statamic has none, so it gets a number derived from its entry id: at least
 * `DERIVED_FLOOR`, above any id WordPress gave, and below 2^53, so a JavaScript
 * client reads it exactly.
 */
final class WordPressPostId
{
    /**
     * The lowest derived id: above every WordPress post id.
     */
    public const int DERIVED_FLOOR = 1_000_000_000_000;

    /**
     * The WordPress id of an entry, or one derived from its entry id.
     *
     * @param  Entry  $entry  The entry.
     * @return int The id.
     */
    public function of(Entry $entry): int
    {
        $source = $entry->get('wordpress_source');
        $id = \is_array($source) ? ($source['id'] ?? null) : null;
        // An id stored as digits is read as a number. With `||` an integer whose character code is a
        // digit (48 to 57) would be cast as well, to itself, so the result is the same
        // @pest-mutate-ignore: BooleanAndToBooleanOr
        if (\is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }

        if (\is_int($id) && $id > 0) {
            return $id;
        }

        $entryId = $entry->id();

        return self::derive(\is_string($entryId) ? $entryId : '');
    }

    /**
     * The id derived from an entry id: the floor plus the first 40 bits of its SHA-1.
     *
     * @param  string  $entryId  The entry id.
     * @return int The id.
     */
    public static function derive(string $entryId): int
    {
        // Ten hex digits are 40 bits, which `hexdec()` always gives as an integer; the cast only narrows its type
        // @pest-mutate-ignore: RemoveIntegerCast
        return self::DERIVED_FLOOR + (int) hexdec(substr(sha1($entryId), 0, 10));
    }
}
