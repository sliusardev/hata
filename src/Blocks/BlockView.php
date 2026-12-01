<?php

namespace Hata\Blocks;

use Illuminate\View\Factory;
use Throwable;

/**
 * Renders a block's view inside the page being rendered without letting its failure harm the page. A view that throws
 * makes Laravel flush the view factory's state (the sections, stacks and render count of the page's layout, which is
 * still rendering), so the page would lose its `@yield('content')`; the state is put back as it was before the block's
 * view started, then the failure is thrown on for the caller's guard.
 */
final class BlockView
{
    /**
     * The view factory's properties a failed render flushes or leaves half-written.
     */
    private const array STATE = [
        'renderCount', 'renderedOnce', 'sections', 'sectionStack', 'pushes', 'prepends', 'pushStack',
        'componentStack', 'componentData', 'currentComponentData', 'slots', 'slotStack', 'fragments', 'fragmentStack',
        'loopsStack', 'translationReplacements',
    ];

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable what the view threw, after the page's view state was restored
     */
    public function render(string $view, array $data): string
    {
        $factory = app('view');
        $state = $this->state($factory);

        try {
            // a name built from a block type's key, which the caller found with exists(): not a literal view-string
            /** @phpstan-ignore argument.type */
            return $factory->make($view, $data)->render();
        } catch (Throwable $e) {
            $this->restore($factory, $state);

            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Factory $factory): array
    {
        return (function (array $names): array {
            $state = [];

            foreach ($names as $name) {
                if (property_exists($this, $name)) {
                    $state[$name] = $this->{$name};
                }
            }

            return $state;
        })->call($factory, self::STATE);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function restore(Factory $factory, array $state): void
    {
        (function (array $state): void {
            foreach ($state as $name => $value) {
                $this->{$name} = $value;
            }
        })->call($factory, $state);
    }
}
