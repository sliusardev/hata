<?php

use App\Models\User;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\SystemRole;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;

beforeEach(function () {
    app(ContentTypes::class)->register(new TextBlock);
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());

    foreach (['Alpha', 'Beta', 'Gamma'] as $place => $title) {
        $block = Entry::factory()->published()->create(['type' => 'text', 'title' => $title, 'slug' => Str::slug($title), 'path' => Str::slug($title)]);
        BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => 'footer', 'order' => ($place + 1) * 10, 'visibility' => 'all']);
    }
});

function openPositions(): AwaitableWebpage
{
    $page = visit(route('admin.pages.block-positions'))->assertNoJavaScriptErrors();
    test()->waitUntil($page, 'window.Alpine?.$data(document.querySelector("[data-test=position-rows-footer] [data-sort-handle]"))?.sorter');

    return $page;
}

/**
 * The titles of the footer's blocks, as drawn.
 *
 * @return list<string>
 */
function footerBlocks(): array
{
    return Entry::query()
        ->join('block_placements', 'block_placements.entry_group_id', '=', 'entries.entry_group_id')
        ->where('block_placements.position', 'footer')
        ->orderBy('block_placements.order')
        ->pluck('entries.title')
        ->all();
}

it('drags a block to another place, saves it at once and undoes the move', function () {
    $page = openPositions();
    $row = fn (string $title): string => '[data-test=position-rows-footer] [data-position-block="'.Entry::query()->where('title', $title)->value('entry_group_id').'"]';

    $this->dragTo($page, $row('Gamma').' [data-sort-handle]', $row('Alpha'), 60, 3);
    $this->waitUntil($page, 'document.querySelector("[data-test=positions-undo]")?.checkVisibility()');

    expect(footerBlocks())->toBe(['Gamma', 'Alpha', 'Beta']);

    $page->click('[data-test="positions-undo-button"]');
    $page->assertSee('The move is undone.');

    expect(footerBlocks())->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('moves a block by the keyboard and offers the undo for it too', function () {
    $page = openPositions();
    $handle = '[data-test=position-rows-footer] [data-position-block="'.Entry::query()->where('title', 'Alpha')->value('entry_group_id').'"] [data-sort-handle]';

    // the first arrow takes the block up and moves it a place
    $page->keys($handle, ['ArrowDown', 'Enter']);
    $this->waitUntil($page, 'document.querySelector("[data-test=positions-undo]")?.checkVisibility()');

    expect(footerBlocks())->toBe(['Beta', 'Alpha', 'Gamma'])
        ->and(trim((string) $page->script('document.querySelector("[data-test=position-rows-footer]").closest("[x-data]").querySelector("[x-ref=sortLive]").textContent')))
        ->toBe('Moved to position 2 of 3.');
});

it('keeps the focus on the moved block\'s handle after a drop and after the undo, and undoes with Ctrl+Z', function () {
    $page = openPositions();
    $group = (string) Entry::query()->where('title', 'Alpha')->value('entry_group_id');
    $handle = '[data-test=position-rows-footer] [data-position-block="'.$group.'"] [data-sort-handle]';
    $focused = 'document.activeElement?.closest("[data-position-block]")?.dataset.positionBlock === "'.$group.'"';

    $page->keys($handle, ['ArrowDown', 'Enter']);
    $this->waitUntil($page, 'document.querySelector("[data-test=positions-undo]")?.checkVisibility()');
    $this->waitUntil($page, $focused);

    $page->click('[data-test="positions-undo-button"]');
    $page->assertSee('The move is undone.');
    $this->waitUntil($page, $focused);

    expect(footerBlocks())->toBe(['Alpha', 'Beta', 'Gamma']);

    // the shortcut, from anywhere but a text field
    $page->keys($handle, ['ArrowDown', 'Enter']);
    $this->waitUntil($page, 'document.querySelector("[data-test=positions-undo]")?.checkVisibility()');
    expect(footerBlocks())->toBe(['Beta', 'Alpha', 'Gamma']);

    $page->keys($handle, ['Control+z']);
    $this->waitUntil($page, 'document.querySelector("[data-test=positions-undo]") === null');

    expect(footerBlocks())->toBe(['Alpha', 'Beta', 'Gamma']);
});
