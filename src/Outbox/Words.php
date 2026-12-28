<?php

namespace Hata\Outbox;

use Hata\Channels\MessengerMarks;

/**
 * The words of a message: plain text with `{name}` placeholders, replaced and never compiled.
 */
final class Words
{
    /**
     * One pass, so a value holding a placeholder stays as it is.
     *
     * @param  array<string, string>  $values  name => value
     */
    public static function fill(string $text, array $values): string
    {
        $pairs = [];

        foreach ($values as $name => $value) {
            $pairs['{'.$name.'}'] = mb_scrub($value, 'UTF-8');
        }

        return $pairs === [] ? $text : strtr($text, $pairs);
    }

    /**
     * A text for a messenger: `*bold*` and `` `copied by a tap` `` in the words (never in a value) become `MessengerMarks`, and a line whose
     * placeholders are all empty is left out.
     *
     * @param  array<string, string>  $values  name => value
     */
    public static function fillShort(string $text, array $values): string
    {
        $values = array_map(MessengerMarks::strip(...), array_map(fn (string $value): string => mb_scrub($value, 'UTF-8'), $values));
        $lines = [];

        foreach (preg_split('/\R/u', MessengerMarks::strip($text)) ?: [] as $line) {
            $used = array_filter(array_keys($values), fn (string $name): bool => str_contains($line, '{'.$name.'}'));

            if ($used === [] || array_any($used, fn (string $name): bool => trim($values[$name]) !== '')) {
                $lines[] = self::fill(MessengerMarks::read($line), $values);
            }
        }

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }

    /**
     * The placeholders in the text the message does not have.
     *
     * @param  array<string, string>  $placeholders  name => description
     * @return list<string>
     */
    public static function unknown(string $text, array $placeholders): array
    {
        // whatever looks like one, a mistyped one too: it would reach the reader as it stands
        preg_match_all('/\{(\s*[\p{L}_][\p{L}\p{N}_ʼ\x{2019}\']*\s*)\}/u', $text, $found);

        return array_values(array_unique(array_diff($found[1], array_keys($placeholders))));
    }
}
