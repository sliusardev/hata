<?php

namespace Hata\Outbox;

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
