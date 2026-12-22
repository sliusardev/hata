<?php

use App\Models\User;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Models\Entry;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Content\ContentTypes;

beforeEach(function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType)->register(new TagsType);
});

/**
 * The Content group's rows for a user: key => children keys.
 *
 * @return array<string, list<string>>
 */
function contentRows(User $user): array
{
    $menu = app(AdminMenu::class);

    return collect($menu->tree($menu->for($user)['content']['items']))
        ->mapWithKeys(fn (array $row): array => [$row['item']->key => array_map(fn ($child) => $child->key, $row['children'])])
        ->all();
}

it('folds a type\'s taxonomies into its row', function () {
    expect(contentRows(User::factory()->withRole('super-admin')->create()))->toBe([
        'content.pages' => [],
        'content.posts' => ['content.categories', 'content.tags'],
        'pages.media' => [],
        'form-messages' => ['forms'],
    ]);
});

it('makes a child whose parent the user cannot see a row of its own', function () {
    $user = User::factory()->withPermissions(['admin.access', 'categories.view'])->create();

    expect(contentRows($user))->toHaveKey('content.categories')
        ->and(contentRows($user)['content.categories'])->toBe([])
        ->and(contentRows($user))->not->toHaveKey('content.posts');

    $html = $this->actingAs($user)->get(route('admin.content.index', 'categories'))->getContent();

    expect($html)->not->toContain('aria-controls="menu-sub-');
});

it('keeps a grandchild as a row of its own (one level of submenus)', function () {
    $menu = app(AdminMenu::class);
    $item = fn (string $key, ?string $parent = null) => new AdminMenuItem($key, $key, 'folder', 'admin.dashboard', null, 'content', parent: $parent);

    $rows = $menu->tree([$item('a'), $item('b', 'a'), $item('c', 'b')]);

    expect(array_map(fn (array $row) => [$row['item']->key, array_map(fn ($child) => $child->key, $row['children'])], $rows))
        ->toBe([['a', ['b']], ['c', []]]);
});

it('draws the submenu open for the section you are in and folded elsewhere', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $tag = Entry::factory()->create(['type' => 'tags', 'title' => 'Steel', 'slug' => 'steel', 'path' => 'steel']);

    foreach ([route('admin.content.index', 'posts'), route('admin.content.index', 'tags'), route('admin.content.edit', ['resource' => 'tags', 'record' => $tag->id])] as $url) {
        $html = $this->get($url)->assertOk()->getContent();

        expect($html)->toMatch('/data-menu-parent="content.posts"\s+data-menu-current/')
            ->toContain('aria-controls="menu-sub-content.posts"')
            ->toMatch('/<div id="menu-sub-content\.posts" data-menu-submenu\s+class=/')
            ->toMatch('/id="menu-sub-content\.posts"[^>]*>.*?'.preg_quote(route('admin.content.index', 'categories', false), '/').'/s');
    }

    $html = $this->get(route('admin.content.index', 'pages'))->getContent();

    expect($html)->not->toMatch('/data-menu-parent="content.posts"\s+data-menu-current/')
        ->toMatch('/<div id="menu-sub-content\.posts" data-menu-submenu\s+hidden/')
        ->toContain('aria-expanded="false"');
});

it('names the submenu toggle in both languages', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    expect($this->get(route('admin.dashboard'))->getContent())->toContain('aria-label="Show or hide Posts"');

    app()->setLocale('uk');

    expect(__('hata::common.menu.toggle_submenu', ['label' => 'Записи']))->toBe('Показати або сховати «Записи»');
});
