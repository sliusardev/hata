<?php

namespace Hata\Forms\Components\Concerns;

use InvalidArgumentException;

/**
 * A count per breakpoint, as Filament's `columns()` and `columnSpan()` take it: an integer applies from the `lg`
 * breakpoint up (one column below it), an array names its breakpoints (`['default' => 1, 'sm' => 2, 'xl' => 3]`).
 * The classes it writes are whole Tailwind names, which `resources/css/app.css` keeps in the build.
 */
final class ResponsiveColumns
{
    public const array BREAKPOINTS = ['default', 'sm', 'md', 'lg', 'xl', '2xl'];

    /**
     * Columns per breakpoint (`columns()`), 1 to 12.
     *
     * @param  int|array<string, int>  $counts
     * @param  string  $what  the method and its component, for the message (`The section [main]'s columns()`)
     * @return array<string, int>
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a count outside 1 to 12
     */
    public static function columns(int|array $counts, string $what): array
    {
        $counts = is_int($counts) ? ['lg' => $counts] : $counts;

        foreach ($counts as $breakpoint => $count) {
            self::check($breakpoint, $count, $what, false);
        }

        return $counts;
    }

    /**
     * Spans per breakpoint (`columnSpan()`), 1 to 12 or `'full'`; a string alone applies at every width.
     *
     * @param  int|string|array<string, int|string>  $spans
     * @return array<string, int|string>
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a span other than 1 to 12 or 'full'
     */
    public static function spans(int|string|array $spans, string $what): array
    {
        $spans = match (true) {
            is_int($spans) => ['lg' => $spans],
            is_string($spans) => ['default' => $spans],
            default => $spans,
        };

        foreach ($spans as $breakpoint => $span) {
            self::check($breakpoint, $span, $what, true);
        }

        return $spans;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function check(string $breakpoint, int|string $count, string $what, bool $full): void
    {
        if (! in_array($breakpoint, self::BREAKPOINTS, true)) {
            throw new InvalidArgumentException("{$what} names the breakpoint [{$breakpoint}]: use default, sm, md, lg, xl or 2xl.");
        }

        if (! ($full && $count === 'full') && (! is_int($count) || $count < 1 || $count > 12)) {
            throw new InvalidArgumentException("{$what} has [{$count}] columns at {$breakpoint}: use 1 to 12".($full ? " or 'full'" : '').'.');
        }
    }

    /**
     * The classes `<prefix>-<count>` per breakpoint, in the breakpoints' order (`grid-cols-1 lg:grid-cols-6`).
     *
     * @param  array<string, int|string>  $counts
     * @return list<string>
     */
    public static function classes(array $counts, string $prefix): array
    {
        $classes = [];

        foreach (self::BREAKPOINTS as $breakpoint) {
            if (isset($counts[$breakpoint])) {
                $classes[] = ($breakpoint === 'default' ? '' : "{$breakpoint}:")."{$prefix}-{$counts[$breakpoint]}";
            }
        }

        return $classes;
    }
}
