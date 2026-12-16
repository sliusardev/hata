<?php

use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * A module's own tree on the shared drag (`sortableTree`), as admin-extensions.md shows it: categories in tree order,
 * each row with its level, its children right after it, the handle and the templates being Hata's partials. The drop
 * calls `place($id, $parent, $position)`, which moves the item with its children on the server.
 */
class SortableTreeFixture extends Component
{
    /**
     * @var list<array{id: string, parent: string, title: string}>
     */
    public array $nodes = [
        ['id' => 'a', 'parent' => '', 'title' => 'Tools'],
        ['id' => 'b', 'parent' => 'a', 'title' => 'Saws'],
        ['id' => 'c', 'parent' => 'a', 'title' => 'Drills'],
        ['id' => 'd', 'parent' => '', 'title' => 'Garden'],
    ];

    /**
     * Puts the item under `$parent` ('' for the top) at `$position` among its children (counted without the item).
     */
    public function place(string $id, string $parent, int $position): void
    {
        $moved = array_values(array_filter($this->nodes, fn (array $node): bool => $node['id'] === $id));

        // a forged move into the item itself is refused, as the menu editor refuses it
        if ($moved === [] || $parent === $id || in_array($parent, $this->descendants($id), true)) {
            return;
        }

        $others = array_values(array_filter($this->nodes, fn (array $node): bool => $node['id'] !== $id));
        $siblings = array_keys(array_filter($others, fn (array $node): bool => $node['parent'] === $parent));
        $at = $siblings[$position] ?? (($siblings === [] ? null : end($siblings) + 1) ?? count($others));
        array_splice($others, $at, 0, [['id' => $id, 'parent' => $parent, 'title' => $moved[0]['title']]]);

        $this->nodes = $others;
    }

    /**
     * @return list<string>
     */
    private function descendants(string $id): array
    {
        $found = [];

        foreach ($this->nodes as $node) {
            if ($node['parent'] === $id) {
                $found = [...$found, $node['id'], ...$this->descendants($node['id'])];
            }
        }

        return $found;
    }

    /**
     * The tree flattened in order, each row with its level.
     *
     * @return list<array{id: string, title: string, level: int}>
     */
    public function rows(string $parent = '', int $level = 1): array
    {
        $rows = [];

        foreach ($this->nodes as $node) {
            if ($node['parent'] === $parent) {
                $rows = [...$rows, ['id' => $node['id'], 'title' => $node['title'], 'level' => $level], ...$this->rows($node['id'], $level + 1)];
            }
        }

        return $rows;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div x-data="sortableTree({ action: 'place', maxDepth: 3 })">
                @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => true, 'tag' => 'div'])
                <div class="space-y-1.5" x-ref="list">
                    @foreach ($this->rows() as $row)
                        <div wire:key="node-{{ $row['id'] }}" data-sort-row data-id="{{ $row['id'] }}" data-level="{{ $row['level'] }}"
                            class="flex items-center gap-1 rounded-lg border data-[dragging]:hidden" style="margin-inline-start: calc({{ $row['level'] - 1 }} * var(--sort-indent, 1.75rem))">
                            @include('hata::partials.admin.sortable.handle', ['test' => 'node-handle-'.$row['id'], 'handleLabel' => null])
                            <span data-sort-title>{{ $row['title'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            BLADE;
    }
}

/**
 * @param  Testable<SortableTreeFixture>  $tree
 * @return list<string>
 */
function sortableTreeOrder(Testable $tree): array
{
    return array_map(fn (array $row): string => $row['id'].':'.$row['level'], $tree->instance()->rows());
}

it('draws a module\'s tree with the shared partials, each row with its id and level', function () {
    Livewire::test(SortableTreeFixture::class)
        ->assertSeeHtml("x-data=\"sortableTree({ action: 'place', maxDepth: 3 })\"")
        ->assertSeeHtml('x-ref="placeholder"')
        ->assertSeeHtml('x-ref="ghost"')
        ->assertSeeHtml('data-ghost-count')
        ->assertSeeHtml('x-on:pointerdown="dragStart($event)"')
        ->assertSeeHtml('data-test="node-handle-b"')
        ->assertSeeHtml('data-id="b" data-level="2"');
});

it('moves by the keyboard on the handle, with instructions and a live region in the interface language', function () {
    Livewire::test(SortableTreeFixture::class)
        ->assertSeeHtml('x-on:keydown="dragKey($event)"')
        ->assertSeeHtml('x-on:blur="dragBlur()"')
        ->assertSeeHtml('x-bind:aria-describedby="sortHelpId"')
        ->assertSeeHtml('aria-roledescription="movable item"')
        ->assertSeeHtml('data-sort-handle')
        ->assertSeeHtml('x-bind:id="sortHelpId"')
        ->assertSeeHtml('right or left to change its level')
        ->assertSeeHtml('aria-live="polite"')
        ->assertSeeHtml('x-ref="sortLive"')
        ->assertSeeHtml('data-moved-under="Now a sub-item of “:parent”, position :position of :count."');

    app()->setLocale('uk');

    Livewire::test(SortableTreeFixture::class)
        ->assertSeeHtml('aria-roledescription="елемент, що переміщується"')
        ->assertSeeHtml('data-cancelled="Переміщення скасовано."');
});

it('takes the drop as id, parent and position, the item moving with its children', function () {
    $tree = Livewire::test(SortableTreeFixture::class);

    // Tools, with its children, under Garden
    $tree->call('place', 'a', 'd', 0);
    expect(sortableTreeOrder($tree))->toBe(['d:1', 'a:2', 'b:3', 'c:3']);

    // Drills to the top, first
    $tree->call('place', 'c', '', 0);
    expect(sortableTreeOrder($tree))->toBe(['c:1', 'd:1', 'a:2', 'b:3']);

    // a move into its own subtree changes nothing
    $tree->call('place', 'd', 'b', 0);
    expect(sortableTreeOrder($tree))->toBe(['c:1', 'd:1', 'a:2', 'b:3']);
});

it('ships the keyboard moves in the built drag chunk', function () {
    $dist = dirname(__DIR__, 3).'/dist/';
    $manifest = json_decode((string) file_get_contents($dist.'.vite/manifest.json'), true);
    $core = collect($manifest)->first(fn (array $chunk): bool => ($chunk['src'] ?? null) === 'resources/js/sortable-core.js');

    expect($core)->toBeArray()
        ->and((string) file_get_contents($dist.$core['file']))->toContain('keyGrab')->toContain('keyStep')->toContain('keyDrop');
});

it('registers sortableTree as Alpine data in the built admin script', function () {
    $dist = dirname(__DIR__, 3).'/dist/';
    $manifest = json_decode((string) file_get_contents($dist.'.vite/manifest.json'), true);

    expect($manifest['resources/js/app.js']['file'] ?? null)->toBeString()
        ->and((string) file_get_contents($dist.$manifest['resources/js/app.js']['file']))->toContain('Alpine.data(`sortableTree`');
});
