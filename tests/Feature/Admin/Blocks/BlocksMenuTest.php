<?php

use App\Models\User;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Models\Entry;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    app(ContentTypes::class)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);
    seedRolesAndPermissions();
});

/**
 * The Content group's rows for a user: key => children keys.
 *
 * @return array<string, list<string>>
 */
function blockMenuRows(User $user): array
{
    $menu = app(AdminMenu::class);

    return collect($menu->tree($menu->for($user)['content']['items'] ?? []))
        ->mapWithKeys(fn (array $row): array => [$row['item']->key => array_map(fn ($child) => $child->key, $row['children'])])
        ->all();
}

/**
 * Whether the sidebar link to a path is marked as the current page.
 */
function blocksLinkIsCurrent(string $html, string $path): bool
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $link = (new DOMXPath($document))->query('//*[@data-flux-sidebar-item][@href="'.$path.'"]')->item(0);

    return $link instanceof DOMElement && $link->hasAttribute('data-current');
}

it('shows one Blocks item after the content types, with no submenu, leading to the Blocks cluster', function () {
    $admin = User::factory()->withRole('super-admin')->create();

    expect(blockMenuRows($admin))->toBe([
        'content.pages' => [],
        'blocks' => [],
        'pages.media' => [],
        'form-messages' => ['forms'],
    ]);

    $this->actingAs($admin)->get(route('admin.clusters.blocks'))->assertRedirect(route('admin.blocks.all.index'));

    $html = $this->get(route('admin.blocks.all.index'))->assertOk()->getContent();

    expect($html)->toContain('href="'.route('admin.clusters.blocks', absolute: false).'"')
        ->and(blocksLinkIsCurrent($html, route('admin.clusters.blocks', absolute: false)))->toBeTrue();
});

it('marks Blocks as the current item on both tabs and on the forms of block types only', function () {
    $admin = User::factory()->withRole('super-admin')->create();
    $block = Entry::factory()->published()->create(['type' => 'text', 'title' => 'Note', 'slug' => 'note', 'path' => 'note']);
    $page = Entry::factory()->published()->create();
    $blocks = route('admin.clusters.blocks', absolute: false);

    $this->actingAs($admin);

    foreach ([route('admin.pages.block-positions'), route('admin.content.create', 'contacts'), route('admin.content.edit', ['resource' => 'text', 'record' => $block->id])] as $url) {
        expect(blocksLinkIsCurrent($this->get($url)->assertOk()->getContent(), $blocks))->toBeTrue();
    }

    foreach ([route('admin.content.index', 'pages'), route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id])] as $url) {
        expect(blocksLinkIsCurrent($this->get($url)->assertOk()->getContent(), $blocks))->toBeFalse();
    }
});

it('shows Blocks only to those who may list an active block type', function () {
    $user = User::factory()->withPermissions(['admin.access', 'contacts.view'])->create();

    expect(blockMenuRows($user))->toBe(['blocks' => []]);

    $none = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();

    expect(blockMenuRows($none))->toBe(['content.pages' => []]);

    app(SiteSettings::class)->put(['content_disabled_types' => ['contacts']]);
    app()->forgetScopedInstances(); // a new request: the group's permissions are read once per request

    expect(blockMenuRows($user))->toBe([]);
});

it('leaves Blocks out when every block type is off', function () {
    $admin = User::factory()->withRole('super-admin')->create();

    app(SiteSettings::class)->put(['content_disabled_types' => ['text', 'slider']]);

    expect(blockMenuRows($admin))->toHaveKey('blocks');

    app(SiteSettings::class)->put(['content_disabled_types' => ['text', 'contacts', 'slider', 'menu']]);

    expect(blockMenuRows($admin))->not->toHaveKey('blocks');
});

it('asks each block type\'s list permission once per user while building the menu', function () {
    $user = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();
    $asked = [];
    Gate::before(function ($actor, string $ability, array $arguments) use (&$asked): ?bool {
        if ($ability === 'viewAny' && is_string($arguments[1] ?? null)) {
            $asked[] = $arguments[1];
        }

        return null;
    });

    expect(blockMenuRows($user))->toBe(['content.pages' => []])
        ->and(array_count_values(array_filter($asked, fn (string $type): bool => $type !== 'pages')))
        ->toBe(['text' => 1, 'contacts' => 1, 'slider' => 1, 'menu' => 1]);
});
