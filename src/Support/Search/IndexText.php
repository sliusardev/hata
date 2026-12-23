<?php

namespace Hata\Support\Search;

/**
 * The limits of a `search_index` text, so it always fits MySQL's `text` column (65,535 bytes) whatever a record holds.
 */
final class IndexText
{
    /**
     * How many characters of one field's text go into the index.
     */
    public const int FIELD_LIMIT = 1000;

    /**
     * How many bytes a whole index holds: MySQL's `text`.
     */
    public const int MAX_BYTES = 65535;

    /**
     * One field's text as the index takes it.
     */
    public static function ofField(string $text): string
    {
        return mb_substr($text, 0, self::FIELD_LIMIT);
    }

    /**
     * The whole index, lowercased and cut between characters.
     */
    public static function whole(string $text): string
    {
        return mb_strcut(mb_strtolower($text), 0, self::MAX_BYTES);
    }
}
