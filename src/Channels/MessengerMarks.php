<?php

namespace Hata\Channels;

/**
 * Bold and copyable parts of a messenger's text, as characters of the private use area: what a buyer or a visitor typed
 * can hold a `*`, and these are taken out of it, so only the site's own words are formatted.
 *
 * @internal
 */
final class MessengerMarks
{
    private const string BOLD = "\u{E001}";

    private const string BOLD_END = "\u{E002}";

    private const string CODE = "\u{E003}";

    private const string CODE_END = "\u{E004}";

    /**
     * `*bold*` and `` `code` `` of one line.
     */
    public static function read(string $line): string
    {
        return (string) preg_replace(
            ['/`([^`]+)`/u', '/\*(?=\S)([^*]+)(?<=\S)\*/u'],
            [self::CODE.'$1'.self::CODE_END, self::BOLD.'$1'.self::BOLD_END],
            $line,
        );
    }

    public static function strip(string $text): string
    {
        return str_replace([self::BOLD, self::BOLD_END, self::CODE, self::CODE_END], '', $text);
    }

    /**
     * Escaped HTML with `<b>` and `<code>`, every tag closed though the text was cut.
     */
    public static function html(string $text): string
    {
        $tags = [self::BOLD => 'b', self::CODE => 'code'];
        $ends = [self::BOLD_END => 'b', self::CODE_END => 'code'];
        $open = [];
        $html = '';

        foreach (preg_split('/([\x{E001}-\x{E004}])/u', $text, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            if (isset($tags[$part])) {
                $open[] = $tags[$part];
                $html .= "<{$tags[$part]}>";
            } elseif (isset($ends[$part])) {
                // the words nest the marks by hand: what was opened inside closes first
                while ($open !== [] && in_array($ends[$part], $open, true)) {
                    $tag = array_pop($open);
                    $html .= "</{$tag}>";

                    if ($tag === $ends[$part]) {
                        break;
                    }
                }
            } else {
                $html .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            }
        }

        return $html.implode('', array_map(fn (string $tag): string => "</{$tag}>", array_reverse($open)));
    }
}
