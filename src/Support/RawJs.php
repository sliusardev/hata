<?php

namespace Hata\Support;

use Illuminate\Contracts\Support\Htmlable;
use JsonException;
use Stringable;

/**
 * JavaScript written out as it is where a value goes to the browser as JSON (Filament's name): a function in a chart's
 * options (`ticks.callback`), which JSON cannot carry. The site's own code, never a visitor's text.
 */
final readonly class RawJs implements Htmlable, Stringable
{
    private function __construct(private string $js) {}

    public static function make(string $js): self
    {
        return new self($js);
    }

    public function toHtml(): string
    {
        return $this->js;
    }

    public function __toString(): string
    {
        return $this->js;
    }

    /**
     * Whether `$value` is a `RawJs` or holds one at any depth: then `encode()` gives JavaScript, else plain JSON.
     */
    public static function isIn(mixed $value): bool
    {
        return $value instanceof self || (is_array($value) && array_any($value, self::isIn(...)));
    }

    /**
     * `$value` as a JavaScript expression: JSON, with each `RawJs` in it (at any depth, or the value itself) written out
     * unquoted.
     *
     * @throws JsonException
     */
    public static function encode(mixed $value): string
    {
        $raw = [];
        $marked = self::mark($value, $raw, bin2hex(random_bytes(8)));
        $json = json_encode($marked, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        return $raw === [] ? $json : strtr($json, $raw);
    }

    /**
     * Replaces each `RawJs` with a marker string (random per call, so no other string matches it), and remembers what it stands for.
     *
     * @param  array<string, string>  $raw  the JSON of each marker => its JavaScript
     */
    private static function mark(mixed $value, array &$raw, string $token): mixed
    {
        if ($value instanceof self) {
            $marker = "\u{0}{$token}-".count($raw)."\u{0}";
            $raw[json_encode($marker, JSON_THROW_ON_ERROR)] = $value->js;

            return $marker;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::mark($item, $raw, $token);
            }
        }

        return $value;
    }
}
