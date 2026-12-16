<?php

use App\Models\User;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Enums\SystemRole;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Pest\Browser\Api\AwaitableWebpage;

beforeEach(function () {
    app(ContentTypes::class)->register(new MenuBlock);
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

/**
 * A menu block of three items, the second with a sub-item, opened in its edit form once its drag is ready.
 */
function openMenu(): AwaitableWebpage
{
    $item = fn (string $id, array $children = []): array => ['id' => $id, 'label' => strtoupper($id), 'link' => ['kind' => 'home'], 'children' => $children];
    $menu = Entry::factory()->published()->create([
        'type' => 'menu',
        'title' => 'Main menu',
        'slug' => 'main-menu',
        'path' => 'main-menu',
        'fields' => ['items' => [$item('a'), $item('b', [$item('b1')]), $item('c')]],
    ]);

    $page = visit(route('admin.content.edit', ['resource' => 'menu', 'record' => $menu->id]))->assertNoJavaScriptErrors();
    test()->waitUntil($page, 'window.Alpine?.$data(document.querySelector("[data-menu-row] [data-sort-handle]"))?.sorter');

    return $page;
}

/**
 * The menu as drawn: each item's id and level.
 *
 * @return list<string>
 */
function menuTree(AwaitableWebpage $page): array
{
    return $page->script('Array.from(document.querySelectorAll("[data-menu-row]")).map((row) => row.dataset.id + ":" + row.dataset.level)');
}

function menuHandle(string $id): string
{
    return '[data-menu-row][data-id="'.$id.'"] [data-sort-handle]';
}

function menuSaid(AwaitableWebpage $page): string
{
    return trim((string) $page->script('document.querySelector("[x-ref=sortLive]").textContent'));
}

it('moves an item by the keyboard, says each step and keeps the focus on its handle', function () {
    $page = openMenu();

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:1']);

    $page->keys(menuHandle('c'), ['ArrowUp']);
    expect(menuSaid($page))->toContain('Moving “C”.');

    $page->keys(menuHandle('c'), ['ArrowUp', 'ArrowUp', 'ArrowUp']);
    expect(menuSaid($page))->toBe('Position 1 of 3 at the top level.');

    $page->keys(menuHandle('c'), ['Enter']);
    $this->waitUntil($page, 'document.querySelector("[data-menu-row]").dataset.id === "c"');

    expect(menuTree($page))->toBe(['c:1', 'a:1', 'b:1', 'b1:2'])
        ->and(menuSaid($page))->toBe('Moved to the top level, position 1 of 3.');

    $this->waitUntil($page, 'document.activeElement?.closest("[data-menu-row]")?.dataset.id === "c"');
});

it('makes an item a sub-item and back by the keyboard, mirrored right to left', function () {
    $page = openMenu();

    $page->keys(menuHandle('c'), ['ArrowRight']);
    expect(menuSaid($page))->toBe('Moving “C”. Position 2 of 2 under “B”.');

    $page->keys(menuHandle('c'), ['Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-menu-row][data-id="c"]\').dataset.level === "2"');

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:2'])
        ->and(menuSaid($page))->toBe('Now a sub-item of “B”, position 2 of 2.');

    $page->script('document.documentElement.dir = "rtl"');
    $page->keys(menuHandle('c'), ['ArrowRight', 'Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-menu-row][data-id="c"]\').dataset.level === "1"');

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:1']);
});

it('holds a keyboard move to the menu\'s depth', function () {
    config(['hata.content.menu_depth' => 2]);
    $page = openMenu();

    // b1 under a sub-item would be a third level: right goes no deeper than the second
    $page->keys(menuHandle('c'), ['ArrowRight', 'ArrowRight', 'ArrowRight']);
    expect(menuSaid($page))->toBe('Position 2 of 2 under “B”.');

    $page->keys(menuHandle('c'), ['Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-menu-row][data-id="c"]\').dataset.level === "2"');

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:2']);
});

it('puts an item back on Escape, by the keyboard and during a drag', function () {
    $page = openMenu();

    $page->keys(menuHandle('c'), ['ArrowUp', 'ArrowUp', 'Escape']);

    expect(menuSaid($page))->toBe('Move cancelled.')
        ->and(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:1'])
        ->and($page->script('document.querySelector("[data-sort-grabbed]")'))->toBeNull();

    // a pointer drag held over the first place, then Escape: the row is back and nothing is sent
    $page->script(<<<'JS'
        (() => {
            const handle = document.querySelector('[data-menu-row][data-id="c"] [data-sort-handle]');
            const target = document.querySelector('[data-menu-row][data-id="a"]').getBoundingClientRect();
            const from = handle.getBoundingClientRect();
            const at = (type, x, y, on = window) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, pointerId: 1, isPrimary: true, button: 0, buttons: 1, clientX: x, clientY: y }));

            at('pointerdown', from.left + 4, from.top + 4, handle);
            for (let step = 1; step <= 8; step++) {
                at('pointermove', from.left + 4, from.top + 4 + ((target.top + 2) - (from.top + 4)) * step / 8);
            }
        })()
    JS);
    $this->waitUntil($page, 'document.querySelector("[data-menu-row][data-dragging]") !== null');

    $page->script('window.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }))');
    $this->waitUntil($page, 'document.querySelector("[data-menu-row][data-dragging]") === null');

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:1']);
});

it('drags an item with the pointer to another place and under another item', function () {
    $page = openMenu();

    // c onto the top half of a: first
    $this->dragTo($page, menuHandle('c'), '[data-menu-row][data-id="a"]', 40, 4);
    $this->waitUntil($page, 'document.querySelector("[data-menu-row]").dataset.id === "c"');

    expect(menuTree($page))->toBe(['c:1', 'a:1', 'b:1', 'b1:2']);

    // a onto the bottom half of c, shifted right by two steps: under c
    $this->dragTo($page, menuHandle('a'), '[data-menu-row][data-id="c"]', 120, 30);
    $this->waitUntil($page, 'document.querySelector(\'[data-menu-row][data-id="a"]\').dataset.level === "2"');

    expect(menuTree($page))->toBe(['c:1', 'a:2', 'b:1', 'b1:2']);
});

it('puts an item back when the focus leaves its handle mid-move, and says so', function () {
    $page = openMenu();

    $page->keys(menuHandle('c'), ['ArrowUp', 'ArrowUp']);
    $page->keys(menuHandle('c'), ['Tab']);

    expect(menuSaid($page))->toBe('Move cancelled.')
        ->and(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:1'])
        ->and($page->script('document.querySelector("[data-sort-grabbed]")'))->toBeNull();
});

it('takes an item up with Enter, as a screen reader sends it, and drops it with Space', function () {
    $page = openMenu();

    $page->keys(menuHandle('a'), ['Enter']);
    expect(menuSaid($page))->toBe('Moving “A”. Position 1 of 3 at the top level.');

    $page->keys(menuHandle('a'), ['ArrowDown', ' ']);
    $this->waitUntil($page, 'document.querySelector("[data-menu-row]").dataset.id === "b"');

    // the place right after b, above its sub-item, is under b
    expect(menuTree($page))->toBe(['b:1', 'a:2', 'b1:2', 'c:1']);
});

it('holds a drag and a keyboard move to the position chosen in the form', function () {
    useThemesFolder(['levels' => '<?php return ["name" => "Levels", "positions" => ["header" => ["label" => "Header", "menuDepth" => 2]]];']);
    app(SiteSettings::class)->put(['theme' => 'levels']);
    $page = openMenu();

    // the field's own three levels: c can go under b1
    $page->keys(menuHandle('c'), ['ArrowRight', 'ArrowRight']);
    expect(menuSaid($page))->toBe('Position 1 of 1 under “B1”.');
    $page->keys(menuHandle('c'), ['Escape']);

    $page->select('[data-test="placement-position"]', 'header');
    $this->waitUntil($page, 'document.querySelector(\'[data-test="menu-items-theme-depth"]\') !== null');
    $this->waitUntil($page, 'window.Alpine.$data(document.querySelector("[data-menu-row] [data-sort-handle]"))?.sorter');

    $page->keys(menuHandle('c'), ['ArrowRight', 'ArrowRight', 'Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-menu-row][data-id="c"]\').dataset.level === "2"');

    expect(menuTree($page))->toBe(['a:1', 'b:1', 'b1:2', 'c:2']);

    // a pointer drag far to the right stays at the second level too
    $this->dragTo($page, menuHandle('a'), '[data-menu-row][data-id="c"]', 400, -4);
    $this->waitUntil($page, 'document.querySelector("[data-menu-row]").dataset.id === "b"');

    expect(menuTree($page))->toBe(['b:1', 'b1:2', 'c:2', 'a:2']);
});
