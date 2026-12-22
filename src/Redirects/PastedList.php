<?php

namespace Hata\Redirects;

/**
 * Reads a pasted list, a pair a line: from a spreadsheet (a tab), a CSV file (a comma or a semicolon, quoted or not),
 * or written by hand with an arrow or a space.
 */
final class PastedList
{
    public const int LINES_MAX = 5000;

    /**
     * Tried in this order: an address may hold a comma or a semicolon, so those count only before another address.
     */
    private const array SEPARATORS = ['/\t+/', '/\s*(?:→|->|=>)\s*/u', '/["\s]*[,;]["\s]*(?=\/|https?:)/i', '/\s+(?=\/|https?:)/i', '/[,;]/'];

    /**
     * What a table exported from elsewhere may have after the pair: an empty column, or the kind of the redirect.
     */
    private const string MORE_COLUMNS = '/(?:["\s]*[,;\t]["\s]*(?:30[1278])?["\s]*)+$/';

    /**
     * @return list<array{string, string}>
     */
    public static function pairs(string $text): array
    {
        $pairs = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '') {
                $pairs[] = self::pair($line);
            }
        }

        return $pairs;
    }

    /**
     * @return array{string, string} the second one empty when the line holds one address
     */
    private static function pair(string $line): array
    {
        foreach (self::SEPARATORS as $separator) {
            $parts = @preg_split($separator, $line, 2);

            if (is_array($parts) && count($parts) === 2) {
                return [trim($parts[0], " \t\""), trim((string) preg_replace(self::MORE_COLUMNS, '', $parts[1]), " \t\"")];
            }
        }

        return [trim($line, '"'), ''];
    }
}
