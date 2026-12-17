<?php

namespace Hata\Widgets;

use InvalidArgumentException;

/**
 * The colours a widget takes by name (Filament's): a stat's description and sparkline, a chart's datasets. Their classes
 * are written out in full here, the one place, so Tailwind finds them; a chart reads the same names as the CSS
 * variables `--hata-chart-<name>` (resources/css/app.css).
 */
final class WidgetColor
{
    public const array NAMES = ['primary', 'success', 'danger', 'warning', 'info', 'gray'];

    private const array TEXT = [
        'primary' => 'text-accent-content',
        'success' => 'text-emerald-600 dark:text-emerald-400',
        'danger' => 'text-red-600 dark:text-red-400',
        'warning' => 'text-amber-600 dark:text-amber-400',
        'info' => 'text-sky-600 dark:text-sky-400',
        'gray' => 'text-zinc-500 dark:text-zinc-400',
    ];

    private const array GRAPHIC = [
        'primary' => 'text-accent',
        'success' => 'text-emerald-500',
        'danger' => 'text-red-500',
        'warning' => 'text-amber-500',
        'info' => 'text-sky-500',
        'gray' => 'text-zinc-400 dark:text-zinc-500',
    ];

    /**
     * @throws InvalidArgumentException naming the colour when it is not one of `NAMES`
     */
    public static function check(?string $color): ?string
    {
        if ($color !== null && ! in_array($color, self::NAMES, true)) {
            throw new InvalidArgumentException("The widget colour [{$color}] is not known: use one of ".implode(', ', self::NAMES).'.');
        }

        return $color;
    }

    /**
     * The classes of text in the colour (a description).
     */
    public static function text(string $color): string
    {
        return self::TEXT[$color];
    }

    /**
     * The classes of a drawing in the colour (a sparkline, through `currentColor`).
     */
    public static function graphic(string $color): string
    {
        return self::GRAPHIC[$color];
    }
}
