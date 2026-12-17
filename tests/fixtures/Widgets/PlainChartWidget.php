<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\ChartWidget;

/**
 * Test-only chart without filters, whose type and options a test sets.
 */
class PlainChartWidget extends ChartWidget
{
    public static string $chartType = 'bar';

    /**
     * @var array<string, mixed>|null
     */
    public static ?array $chartOptions = null;

    protected ?string $heading = 'Plain-Chart';

    protected function getType(): string
    {
        return self::$chartType;
    }

    protected function getData(): array
    {
        return ['labels' => ['A', 'B'], 'datasets' => [['label' => 'Plain', 'data' => [1, 2]]]];
    }

    protected function getOptions(): ?array
    {
        return self::$chartOptions;
    }

    public static function forget(): void
    {
        self::$chartType = 'bar';
        self::$chartOptions = null;
    }
}
