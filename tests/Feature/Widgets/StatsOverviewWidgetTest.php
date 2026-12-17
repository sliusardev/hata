<?php

use Hata\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\OrdersStatsWidget;

afterEach(function () {
    OrdersStatsWidget::$stats = null;
});

it('renders each stat with its label, value, description and icons', function () {
    Livewire::test(OrdersStatsWidget::class)
        ->assertSeeInOrder(['Orders-Label', '1280', '12% up', 'Refunds-Label', 'Refunds-Description', 'Visitors-Label', '3.4k'])
        // an Htmlable value is printed as markup
        ->assertSeeHtml('<b>Refunds-Html</b>')
        ->assertSeeHtml('data-flux-icon')
        ->assertSeeHtml('data-test="refunds-stat"');
});

it('puts the description icon before or after the description', function () {
    OrdersStatsWidget::$stats = [
        Stat::make('A', 1)->description('Before-Text')->descriptionIcon('arrow-up', 'before'),
        Stat::make('B', 2)->description('After-Text')->descriptionIcon('arrow-down'),
    ];

    $html = Livewire::test(OrdersStatsWidget::class)->html();

    expect(strpos($html, 'data-test="stat-description-icon"'))->toBeLessThan(strpos($html, 'Before-Text'))
        ->and(strrpos($html, 'data-test="stat-description-icon"'))->toBeGreaterThan(strpos($html, 'After-Text'));
});

it('makes a stat with a url a link, in a new tab when asked', function () {
    OrdersStatsWidget::$stats = [
        Stat::make('Tab', 1)->url('https://example.com/orders', shouldOpenInNewTab: true),
        Stat::make('Here', 2)->url('/admin/here'),
        Stat::make('Plain', 3),
    ];

    $html = Livewire::test(OrdersStatsWidget::class)->html();

    expect($html)->toContain('href="https://example.com/orders" target="_blank" rel="noopener"')
        ->and($html)->toContain('href="/admin/here" wire:navigate')
        ->and(substr_count($html, '<a '))->toBe(2);
});

it('colours the description and the sparkline', function () {
    OrdersStatsWidget::$stats = [
        Stat::make('Coloured', 1)->description('Up')->color('success')->chart([1, 3, 2]),
        Stat::make('Own-Colours', 2)->description('Down')->color('success')->descriptionColor('danger')->chart([2, 1])->chartColor('info'),
        Stat::make('No-Chart', 3)->chart([4]),
    ];

    $html = Livewire::test(OrdersStatsWidget::class)->html();

    expect($html)->toContain('text-emerald-600 dark:text-emerald-400')
        ->and($html)->toContain('text-red-600 dark:text-red-400')
        ->and($html)->toContain('text-sky-500')
        ->and($html)->toContain('points="0,24 50,0 100,12"')
        // a chart of one point draws nothing
        ->and(substr_count($html, '<svg data-test="stat-chart"'))->toBe(2);
});

it('rejects an unknown colour, naming it', function (Closure $set) {
    expect(fn () => $set(Stat::make('A', 1)))->toThrow(InvalidArgumentException::class, 'pink');
})->with([
    'color' => [fn (Stat $stat) => $stat->color('pink')],
    'descriptionColor' => [fn (Stat $stat) => $stat->descriptionColor('pink')],
    'chartColor' => [fn (Stat $stat) => $stat->chartColor('pink')],
]);

it('lays out as many columns as stats, four for four, three otherwise', function (int $count, string $columns) {
    OrdersStatsWidget::$stats = array_map(fn (int $i) => Stat::make("S{$i}", $i), range(1, $count));

    Livewire::test(OrdersStatsWidget::class)->assertSeeHtml('data-columns="'.$columns.'"');
})->with([
    [1, '1'],
    [2, '2'],
    [3, '3'],
    [4, '4'],
    [5, '3'],
    [7, '3'],
]);

it('shows the empty line without stats', function () {
    OrdersStatsWidget::$stats = [];

    Livewire::test(OrdersStatsWidget::class)->assertSee(__('hata::dashboard.widgets.empty'));
});

it('loads no chart script', function () {
    Livewire::test(OrdersStatsWidget::class)
        ->assertDontSeeHtml('hataChart')
        ->assertDontSeeHtml('<canvas');
});

it('passes an Htmlable attribute value through as it is, never escaped twice', function () {
    OrdersStatsWidget::$stats = [
        Stat::make('Own', 1)->extraAttributes(['data-test' => 'own-stat', 'title' => new HtmlString('Tom &amp; Jerry')]),
    ];

    expect(Livewire::test(OrdersStatsWidget::class)->html())->toContain('title="Tom &amp; Jerry"')
        ->not->toContain('Tom &amp;amp; Jerry');
});

it('gives each tile its attributes once, its own over the defaults, escaped', function () {
    OrdersStatsWidget::$stats = [
        Stat::make('Own', 1)->extraAttributes(['data-test' => 'own-stat', 'title' => '"><script>alert(1)</script>']),
        Stat::make('Plain', 2),
    ];

    $html = Livewire::test(OrdersStatsWidget::class)->html();

    expect($html)->toContain('data-test="own-stat"')
        ->and(substr_count($html, 'data-test="stat"'))->toBe(1)
        ->and(preg_match('/<div[^>]*data-test="own-stat"[^>]*>/', $html, $tile))->toBe(1)
        ->and(substr_count($tile[0], 'data-test='))->toBe(1)
        ->and($html)->toContain('title="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"')
        ->and($html)->not->toContain('<script>alert(1)');
});

it('draws a sparkline in gray unless a colour is given', function () {
    OrdersStatsWidget::$stats = [Stat::make('Gray', 1)->chart([1, 2])];

    expect(Livewire::test(OrdersStatsWidget::class)->html())
        ->toMatch('/<svg data-test="stat-chart" class="[^"]*text-zinc-400 dark:text-zinc-500/');
});
