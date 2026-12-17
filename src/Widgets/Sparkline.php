<?php

namespace Hata\Widgets;

/**
 * A stat's small chart, drawn by the server as an SVG polyline, so a page of stats never loads the chart script.
 */
final class Sparkline
{
    /**
     * The `points` attribute of the polyline of `$points` in a `$width` × `$height` box: spread evenly across the width,
     * the lowest at the bottom and the highest at the top; equal points are a flat line at mid height. Points that are
     * not finite are left out. Null for fewer than two points (no line to draw).
     *
     * @param  array<array-key, int|float>  $points
     */
    public static function path(array $points, int $width = 100, int $height = 24): ?string
    {
        // a point that is not a finite number (INF, NAN) has no place on the line
        $values = array_values(array_filter(array_map(floatval(...), $points), is_finite(...)));
        $count = count($values);

        if ($count < 2) {
            return null;
        }

        $min = min($values);
        $range = max($values) - $min;
        $step = $width / ($count - 1);

        $coordinates = [];
        foreach ($values as $index => $value) {
            $y = $range == 0.0 ? $height / 2 : $height - ($value - $min) / $range * $height;
            $coordinates[] = self::number($index * $step).','.self::number($y);
        }

        return implode(' ', $coordinates);
    }

    private static function number(float $value): string
    {
        $rounded = round($value, 2);

        return (string) ($rounded == 0.0 ? 0 : $rounded);
    }
}
