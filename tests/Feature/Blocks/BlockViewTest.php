<?php

use Hata\Blocks\BlockView;
use Illuminate\View\Factory;

/**
 * The view factory's properties `BlockView` restores after a failed render.
 *
 * @return list<string>
 */
function restoredViewState(): array
{
    return (new ReflectionClassConstant(BlockView::class, 'STATE'))->getValue();
}

it('names only properties the view factory has', function () {
    $missing = array_values(array_filter(restoredViewState(), fn (string $name): bool => ! property_exists(Factory::class, $name)));

    expect($missing)->toBe([]);
});

it('restores every piece of state the view factory flushes', function () {
    $factory = clone app('view');
    $reflection = new ReflectionClass($factory);
    $sentinels = [];

    foreach ($reflection->getProperties() as $property) {
        if ($property->isStatic()) {
            continue;
        }

        $value = $property->getValue($factory);

        if (is_array($value)) {
            $sentinels[$property->getName()] = ['hata-canary' => true];
        } elseif (is_int($value)) {
            $sentinels[$property->getName()] = 424242;
        } else {
            continue;
        }

        $property->setValue($factory, $sentinels[$property->getName()]);
    }

    $factory->flushState();

    $flushed = array_keys(array_filter(
        $sentinels,
        fn (mixed $sentinel, string $name): bool => $reflection->getProperty($name)->getValue($factory) !== $sentinel,
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($flushed)->not->toBe([])
        ->and(array_values(array_diff($flushed, restoredViewState())))->toBe([]);
});
