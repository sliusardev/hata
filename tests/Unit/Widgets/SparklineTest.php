<?php

use Hata\Widgets\Sparkline;

it('returns null for fewer than two points', function () {
    expect(Sparkline::path([]))->toBeNull()
        ->and(Sparkline::path([7]))->toBeNull();
});

it('draws equal points as a flat line', function () {
    expect(Sparkline::path([5, 5, 5]))->toBe('0,12 50,12 100,12')
        ->and(Sparkline::path([0, 0], 40, 10))->toBe('0,5 40,5');
});

it('scales points into the box', function () {
    // the lowest point at the bottom, the highest at the top, spread evenly across the width
    expect(Sparkline::path([0, 10, 5, 2.5]))->toBe('0,24 33.33,0 66.67,12 100,18')
        ->and(Sparkline::path(['a' => -4, 'b' => 4], 10, 8))->toBe('0,8 10,0');
});

it('leaves out points that are not finite', function () {
    expect(Sparkline::path([INF, 0, NAN, 10]))->toBe('0,24 100,0')
        ->and(Sparkline::path([1, INF, -INF, NAN]))->toBeNull();
});
