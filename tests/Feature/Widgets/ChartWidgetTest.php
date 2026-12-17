<?php

use Hata\Support\RawJs;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\PlainChartWidget;
use Tests\Fixtures\Widgets\SalesChartWidget;

afterEach(function () {
    PlainChartWidget::forget();
});

it('renders the canvas, kept by Livewire, and the chart config', function () {
    $html = Livewire::test(PlainChartWidget::class)->assertSee('Plain-Chart')->html();

    expect($html)->toContain('x-data="hataChart"')
        ->and($html)->toMatch('/<div wire:ignore[^>]*>\s*<canvas/')
        ->and($html)->toContain('data-chart-config="{&quot;type&quot;:&quot;bar&quot;,&quot;data&quot;:{&quot;labels&quot;:[&quot;A&quot;,&quot;B&quot;]')
        ->and($html)->toContain('&quot;options&quot;:null')
        // plain JSON, read without evaluating it
        ->and($html)->not->toContain('data-chart-js');
});

it('asks the filters once per render', function () {
    SalesChartWidget::$filterCalls = 0;

    Livewire::test(SalesChartWidget::class);

    expect(SalesChartWidget::$filterCalls)->toBe(1);
});

it('shows a filter select only when the widget has filters', function () {
    Livewire::test(PlainChartWidget::class)->assertDontSeeHtml('wire:model.live="filter"');

    Livewire::test(SalesChartWidget::class)
        ->assertSeeHtml('wire:model.live="filter"')
        ->assertSeeInOrder(['This week', 'This year'])
        // no filter chosen yet: the first one
        ->assertSet('filter', 'week');
});

it('re-renders with the data of the chosen filter', function () {
    Livewire::test(SalesChartWidget::class)
        ->assertSeeHtml('Sales-week')
        ->set('filter', 'year')
        ->assertSeeHtml('Sales-year')
        ->assertSeeHtml('[90,70,50,30,10]')
        ->assertDontSeeHtml('Sales-week');
});

it('falls back to the first filter for a value it does not offer', function () {
    Livewire::test(SalesChartWidget::class)
        ->set('filter', 'decade')
        ->assertSet('filter', 'week')
        ->assertSeeHtml('Sales-week');
});

it('passes raw JavaScript through unquoted', function () {
    // as the whole options, flagged as JavaScript
    Livewire::test(SalesChartWidget::class)
        ->assertSeeHtml('data-chart-js')
        ->assertSeeHtml('&quot;options&quot;:{
    scales: {
        y: { ticks: { callback: (value) =&gt; value + &#039; UAH&#039; } },
    },
},&quot;color&quot;:null}');

    // inside an array of options
    PlainChartWidget::$chartOptions = ['plugins' => ['tooltip' => ['callbacks' => ['label' => RawJs::make('(item) => item.raw + "%"')]]]];

    Livewire::test(PlainChartWidget::class)
        ->assertSeeHtml('&quot;label&quot;:(item) =&gt; item.raw + &quot;%&quot;}}}');
});

it('throws on an unknown chart type', function () {
    PlainChartWidget::$chartType = 'sunburst';

    try {
        Livewire::test(PlainChartWidget::class);
    } catch (Throwable $exception) {
        // the view that mounts the component wraps it
        expect($exception->getPrevious() ?? $exception)->toBeInstanceOf(InvalidArgumentException::class)
            ->and($exception->getMessage())->toContain('[sunburst]');

        return;
    }

    $this->fail('The unknown chart type did not throw.');
});

it('applies the maximum height to the canvas', function () {
    Livewire::test(SalesChartWidget::class)->assertSeeHtml('style="max-height: 260px"');
    Livewire::test(PlainChartWidget::class)->assertDontSeeHtml('max-height');
});

it('draws its filter with no empty title beside it when it has no heading', function () {
    $widget = new class extends PlainChartWidget
    {
        protected ?string $heading = null;

        protected function getFilters(): ?array
        {
            return ['week' => 'Week', 'year' => 'Year'];
        }
    };

    $html = Livewire::test($widget::class)->html();

    expect($html)->toContain('wire:model.live="filter"')
        ->not->toContain('data-test="widget-title"');
});
