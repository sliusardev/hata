<?php

use Hata\Tables\ContentGrid;

it('gives one column below the first breakpoint and the count from each', function () {
    $grid = ContentGrid::resolve(['xl' => 3, 'md' => 2], null, '22rem', 'The page [reports]');

    expect($grid->classes())->toBe('grid gap-5 grid-cols-1 md:grid-cols-2 xl:grid-cols-3')
        ->and($grid->style())->toBeNull();
});

it('draws fixed-width cards from the panel width, or from cardWidth()', function () {
    $panel = ContentGrid::resolve('cards', null, '22rem', 'The page [themes]');
    $own = ContentGrid::resolve('cards', '18rem', '22rem', 'The page [themes]');

    expect($panel->style())->toBe('grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 22rem))')
        ->and($panel->classes())->toBe('grid gap-5')
        ->and($own->style())->toContain('minmax(min(100%, 18rem), 18rem)');
});

it('refuses what it cannot draw, naming the owner', function (array|string $grid, ?string $width, mixed $panel, string $message) {
    expect(fn () => ContentGrid::resolve($grid, $width, $panel, 'The page [reports]'))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a bad card width' => ['cards', '3xx', '22rem', 'The page [reports] cardWidth() is [3xx]'],
    'a bad panel width' => ['cards', null, 'wide', 'The config value hata.panel.card_width is [wide]'],
    'thirteen columns' => [['md' => 13], null, '22rem', 'The page [reports] contentGrid() has [13] columns at md'],
    'no column' => [['md' => 0], null, '22rem', 'The page [reports] contentGrid() has [0] columns at md'],
    'an unknown breakpoint' => [['xs' => 2], null, '22rem', 'The page [reports] contentGrid() has the breakpoint [xs]'],
    'another string' => ['grid', null, '22rem', 'The page [reports] contentGrid() is [grid]'],
    'nothing' => [[], null, '22rem', 'The page [reports] contentGrid() is empty'],
]);
