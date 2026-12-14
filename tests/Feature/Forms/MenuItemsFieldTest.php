<?php

use App\Models\User;
use Hata\Blocks\MenuLink;
use Hata\Content\ContentType;
use Hata\Content\Types\PostsType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\NavigationsBlockType;
use Tests\Fixtures\Content\TeasersBlockType;

beforeEach(function () {
    app(ContentTypes::class)->register(new NavigationsBlockType)->register(new TeasersBlockType)->register(new BannersBlockType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
    $this->about = Entry::factory()->page()->published()->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);
});

/**
 * Stores a record of a fixture block type through the save action, as the admin form sends it.
 *
 * @param  array<string, mixed>  $fields
 */
function storeBlock(User $actor, string $type, array $fields, string $locale = 'en', string $slug = 'main'): Entry
{
    return saveEntry($actor, $type, $locale, ['title' => 'Main menu', 'slug' => $slug, 'status' => 'published', 'fields' => $fields]);
}

/**
 * Validation errors of storing a menu, by key.
 *
 * @param  array<int, mixed>  $items
 * @return array<string, list<string>>
 */
function menuErrors(User $actor, array $items): array
{
    try {
        storeBlock($actor, 'navigations', ['items' => $items], slug: 'menu-'.Str::lower(Str::random(8)));
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

/**
 * A menu item as the form sends it.
 *
 * @param  array<string, mixed>  $link
 * @param  list<array<string, mixed>>  $children
 * @return array<string, mixed>
 */
function menuItem(string $label, array $link, array $children = [], string $id = ''): array
{
    return ['id' => $id, 'label' => $label, 'link' => [...['kind' => '', 'group' => null, 'type' => '', 'url' => ''], ...$link], 'children' => $children];
}

it('stores a three-level tree with each link holding only its target', function () {
    $entry = storeBlock($this->admin, 'navigations', ['items' => [
        menuItem('  About  ', ['kind' => 'entry', 'group' => $this->about->entry_group_id, 'url' => 'https://ignored.test'], [
            menuItem('', ['kind' => 'home'], [
                menuItem('Mail', ['kind' => 'url', 'url' => '  mailto:hello@example.com'], id: 'deep1'),
            ], 'mid1'),
        ], 'top1'),
        menuItem('Call', ['kind' => 'url', 'url' => 'tel:+380441234567'], id: 'top1'),
    ]]);

    $items = $entry->fresh()->fields['items'];

    expect(keysSorted($items[0]))->toBe(keysSorted([
        'id' => 'top1',
        'label' => 'About',
        'link' => ['kind' => 'entry', 'group' => $this->about->entry_group_id],
        'children' => [[
            'id' => 'mid1',
            'label' => null,
            'link' => ['kind' => 'home'],
            'children' => [['id' => 'deep1', 'label' => 'Mail', 'link' => ['kind' => 'url', 'url' => 'mailto:hello@example.com'], 'children' => []]],
        ]],
    ]))
        ->and(keysSorted($items[1]['link']))->toBe(['kind' => 'url', 'url' => 'tel:+380441234567'])
        ->and($items[1]['id'])->toBeString()->not->toBe('top1');

    $form = app(ContentTypes::class)->get('navigations')->field('items')->toForm($items);

    expect($form[0]['link'])->toBe(['kind' => 'entry', 'group' => $this->about->entry_group_id, 'type' => '', 'url' => '', 'resource' => '', 'record' => null])
        ->and($form[0]['children'][0]['label'])->toBe('');
});

it('refuses a fourth level and more items than the field holds', function () {
    $deep = [menuItem('1', ['kind' => 'home'], [menuItem('2', ['kind' => 'home'], [menuItem('3', ['kind' => 'home'], [menuItem('4', ['kind' => 'home'])])])])];

    expect(array_keys(menuErrors($this->admin, $deep)))->toBe(['data.fields.items.0.children.0.children.0.children']);

    $tooMany = array_fill(0, 5, menuItem('One', ['kind' => 'home'], [menuItem('Two', ['kind' => 'home'])]));

    expect(array_keys(menuErrors($this->admin, $tooMany)))->toBe(['data.fields.items']);
});

it('refuses a URL that is not http(s), mailto, tel or a path of the site', function (string $url) {
    expect(array_keys(menuErrors($this->admin, [menuItem('Bad', ['kind' => 'url', 'url' => $url])])))->toBe(['data.fields.items.0.link.url'])
        ->and(MenuLink::isAllowedUrl($url))->toBeFalse();
})->with([
    'javascript:alert(1)',
    '  JaVaScRiPt:alert(1)',
    "\x01\tjavascript:alert(1)",
    'data:text/html,<script>alert(1)</script>',
    '//evil.example',
    '/\\evil.example',
    'https://',
    'ftp://example.com/file',
    "/about\njavascript:x",
    'about',
]);

it('accepts web addresses, mail, phone and paths of the site', function (string $url) {
    expect(MenuLink::isAllowedUrl($url))->toBeTrue()
        ->and(menuErrors($this->admin, [menuItem('Good', ['kind' => 'url', 'url' => $url])]))->toBe([]);
})->with(['https://example.com/a?b=1#c', 'HTTP://example.com', '/', '/contacts', 'mailto:hello@example.com', 'tel:+380441234567']);

it('links only records of routable types and lists of types that have one', function () {
    $banner = Entry::factory()->create(['type' => 'banners', 'title' => 'A banner', 'slug' => 'banner', 'path' => 'banner']);

    expect(array_keys(menuErrors($this->admin, [
        menuItem('Banner', ['kind' => 'entry', 'group' => $banner->entry_group_id]),
        menuItem('Nothing', ['kind' => 'entry', 'group' => 999999]),
        menuItem('Unchosen', ['kind' => 'entry']),
        menuItem('Pages', ['kind' => 'list', 'type' => 'pages']),
        menuItem('Odd', ['kind' => 'other']),
    ])))->toEqualCanonicalizing([
        'data.fields.items.0.link.group', 'data.fields.items.1.link.group', 'data.fields.items.2.link.group',
        'data.fields.items.3.link.type', 'data.fields.items.4.link.kind',
    ]);

    app(ContentTypes::class)->register(new PostsType);

    expect(menuErrors($this->admin, [menuItem('Blog', ['kind' => 'list', 'type' => 'posts'])]))->toBe([]);

    $this->about->delete();

    expect(menuErrors($this->admin, [menuItem('About', ['kind' => 'entry', 'group' => $this->about->entry_group_id])]))->toBe([]);
});

it('checks every linked record of a menu in one query', function () {
    $pages = Entry::factory()->page()->count(5)->sequence(fn ($sequence) => ['slug' => "page-{$sequence->index}", 'path' => "page-{$sequence->index}"])->create();
    $items = $pages->map(fn (Entry $page) => menuItem($page->title, ['kind' => 'entry', 'group' => $page->entry_group_id]))->all();

    DB::enableQueryLog();
    menuErrors($this->admin, $items);
    $lookups = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'entry_group_id') && str_contains($query['query'], 'distinct'));

    expect($lookups)->toHaveCount(1);
});

it('copies the tree into a new translation, and each translation keeps its own labels', function () {
    $english = storeBlock($this->admin, 'navigations', ['items' => [menuItem('About', ['kind' => 'entry', 'group' => $this->about->entry_group_id], [menuItem('Home', ['kind' => 'home'])])]]);

    $copy = $english->copyFor('uk')['fields']['items'];

    expect($copy[0]['label'])->toBe('About')
        ->and($copy[0]['link']['group'])->toBe($this->about->entry_group_id)
        ->and($copy[0]['children'][0]['label'])->toBe('Home');

    $copy[0]['label'] = 'Про нас';
    $copy[] = menuItem('Вакансії', ['kind' => 'url', 'url' => '/uk/vakansii']);

    $ukrainian = saveEntry($this->admin, 'navigations', 'uk', ['title' => 'Головне меню', 'slug' => 'main', 'status' => 'published', 'fields' => ['items' => $copy]], $english);

    expect($ukrainian->entry_group_id)->toBe($english->entry_group_id)
        ->and(array_column($ukrainian->fresh()->fields['items'], 'label'))->toBe(['Про нас', 'Вакансії'])
        ->and(array_column($english->fresh()->fields['items'], 'label'))->toBe(['About']);
});

/**
 * A flat type declaring the given fields.
 *
 * @param  list<Field>  $fields
 */
function menuTypeWithFields(array $fields): ContentType
{
    return new class($fields) extends ContentType
    {
        /**
         * @param  list<Field>  $declared
         */
        public function __construct(private readonly array $declared) {}

        public function key(): string
        {
            return 'menus';
        }

        public function navigationIcon(): string
        {
            return 'bars-3';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'menus';
        }

        public function fields(): array
        {
            return $this->declared;
        }
    };
}

it('refuses a shared menu, and a menu in a repeater\'s rows', function () {
    expect(fn () => app(ContentTypes::class)->register(menuTypeWithFields([MenuItems::make('items')->shared()])))
        ->toThrow(InvalidArgumentException::class, 'The field [items] of the content type [menus] is shared')
        ->and(fn () => Repeater::make('rows')->schema([MenuItems::make('items')]))->toThrow(InvalidArgumentException::class);
});

it('builds the tree in the form: add, nest up to three levels, move, indent, outdent, remove, then save', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'navigations'])
        ->assertSeeHtml('data-test="menu-items-fields.items"')
        ->set('data.title', 'Main menu')
        ->set('address.slug', 'main')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('addMenuItem', 'fields.items', '0.0')
        ->call('addMenuItem', 'fields.items', '0.0.0')
        ->call('addMenuItem', 'fields.items', '7')
        ->call('addMenuItem', 'fields.title');

    $items = $form->get('data.fields.items');

    expect($items)->toHaveCount(2)
        ->and($items[0]['children'][0]['children'])->toHaveCount(1)
        ->and($items[0]['children'][0]['children'][0]['children'])->toBe([])
        ->and($items[0]['id'])->toMatch('/^[a-z0-9]{8}$/')->not->toBe($items[1]['id']);

    $form->assertSeeHtml('data-test="menu-item-fields.items-0.0.0"')
        ->set('data.fields.items.0.label', 'About')
        ->set('data.fields.items.0.link.group', $this->about->entry_group_id)
        ->set('data.fields.items.0.children.0.label', 'Team')
        ->set('data.fields.items.0.children.0.link.kind', 'home')
        ->set('data.fields.items.0.children.0.children.0.label', 'Mail')
        ->set('data.fields.items.0.children.0.children.0.link.kind', 'url')
        ->set('data.fields.items.0.children.0.children.0.link.url', 'mailto:team@example.com')
        ->set('data.fields.items.1.label', 'Contacts')
        ->set('data.fields.items.1.link.kind', 'url')
        ->set('data.fields.items.1.link.url', '/contacts')
        ->assertSee('About us')
        ->call('indentMenuItem', 'fields.items', '0')
        ->call('outdentMenuItem', 'fields.items', '0.0.0')
        ->call('moveMenuItem', 'fields.items', '0.1', -1)
        ->call('indentMenuItem', 'fields.items', '1')
        ->call('moveMenuItem', 'fields.items', '1', -1)
        ->call('addMenuItem', 'fields.items')
        ->call('removeMenuItem', 'fields.items', '1')
        ->call('removeMenuItem', 'fields.items', '5.5')
        ->call('removeMenuItem', 'fields.items', '../0')
        ->call('save')
        ->assertHasNoErrors();

    $stored = Entry::query()->where('type', 'navigations')->firstOrFail()->fields['items'];

    expect(array_column($stored, 'label'))->toBe(['About'])
        ->and(array_column($stored[0]['children'], 'label'))->toBe(['Mail', 'Team', 'Contacts'])
        ->and($stored[0]['children'][1]['children'])->toBe([]);
});

it('offers no fourth level and keeps the tree within three levels when indenting', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'navigations'])
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '1')
        ->call('addMenuItem', 'fields.items', '1.0')
        ->assertDontSeeHtml('wire:click="addMenuItem(\'fields.items\', \'1.0.0\')"')
        ->assertSeeHtml('wire:click="addMenuItem(\'fields.items\', \'1.0\')"')
        ->call('indentMenuItem', 'fields.items', '1');

    expect($form->get('data.fields.items.1.children.0.children'))->toHaveCount(1)
        ->and($form->get('data.fields.items.0.children'))->toBe([]);
});

it('places a dragged item with its children anywhere in the tree, by ids, within three levels', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'navigations'])
        ->call('addMenuItem', 'fields.items')
        ->assertDispatched('menu-item-added')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('addMenuItem', 'fields.items', '0.0');

    [$a, $b, $c] = array_column($form->get('data.fields.items'), 'id');
    $a1 = $form->get('data.fields.items.0.children.0.id');
    $a11 = $form->get('data.fields.items.0.children.0.children.0.id');
    $tree = function (array $items) use (&$tree): array {
        return array_map(fn (array $item): array => [$item['id'] => $tree($item['children'])], $items);
    };

    // under another item, with its child
    $form->call('placeMenuItem', 'fields.items', $a1, $c, 0);
    $nested = [[$a => []], [$b => []], [$c => [[$a1 => [[$a11 => []]]]]]];
    expect($tree($form->get('data.fields.items')))->toBe($nested);

    // refused: deeper than three levels, into itself or its own child, an unknown item or parent or field
    $form->call('placeMenuItem', 'fields.items', $b, $a11, 0)
        ->call('placeMenuItem', 'fields.items', $c, $a, 0)
        ->call('placeMenuItem', 'fields.items', $a1, $a1, 0)
        ->call('placeMenuItem', 'fields.items', $a1, $a11, 0)
        ->call('placeMenuItem', 'fields.items', 'nope', $a, 0)
        ->call('placeMenuItem', 'fields.items', $b, 'nope', 0)
        ->call('placeMenuItem', 'fields.title', $b, $a, 0);
    expect($tree($form->get('data.fields.items')))->toBe($nested);

    // to the top, between two items
    $form->call('placeMenuItem', 'fields.items', $a1, '', 1);
    expect($tree($form->get('data.fields.items')))->toBe([[$a => []], [$a1 => [[$a11 => []]]], [$b => []], [$c => []]]);

    // a position past the end is the end
    $form->call('placeMenuItem', 'fields.items', $a, $a1, 9);
    expect($tree($form->get('data.fields.items')))->toBe([[$a1 => [[$a11 => []], [$a => []]]], [$b => []], [$c => []]]);
});

it('names each item in its bar by its label or its target, and says where it leads', function () {
    $menu = storeBlock($this->admin, 'navigations', ['items' => [
        menuItem('', ['kind' => 'entry', 'group' => $this->about->entry_group_id]),
        menuItem('Write to us', ['kind' => 'url', 'url' => '/contacts']),
    ]]);
    $this->actingAs($this->admin);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])
        ->assertSeeHtmlInOrder(['data-menu-title', 'About us', 'data-menu-title', 'Write to us', '/contacts'])
        ->assertSeeHtml('data-test="menu-items-hint"')
        ->assertSeeHtml('data-test="menu-item-handle"');
});

it('loads the titles of every linked record of the form in one query', function () {
    $pages = Entry::factory()->page()->count(4)->sequence(fn ($sequence) => ['slug' => "page-{$sequence->index}", 'path' => "page-{$sequence->index}", 'title' => "Page {$sequence->index}"])->create();
    $translation = Entry::factory()->translationOf($pages[0], 'uk')->create(['title' => 'Сторінка нуль']);
    $menu = storeBlock($this->admin, 'navigations', ['items' => $pages->map(fn (Entry $page) => menuItem('', ['kind' => 'entry', 'group' => $page->entry_group_id]))->all()]);
    $this->actingAs($this->admin);

    $single = storeBlock($this->admin, 'navigations', ['items' => [menuItem('', ['kind' => 'entry', 'group' => $pages[1]->entry_group_id])]], slug: 'single');
    $lookups = function (Entry $menu, array $see): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])->assertSee($see);

        return collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/entry_group_id[`"]? in/i', $query['query']) === 1)->count();
    };

    // the titles of four links cost what one link's does
    expect($lookups($menu, ['Page 0', 'Page 3']))->toBe($lookups($single, ['Page 1']));

    Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])->assertDontSee($translation->title);
});

it('searches records of routable types in the form\'s language and hands the chosen group to the link', function () {
    $this->actingAs($this->admin);
    Entry::factory()->create(['type' => 'banners', 'title' => 'About banner', 'slug' => 'about-banner', 'path' => 'about-banner']);
    $ukrainian = Entry::factory()->translationOf($this->about, 'uk')->create(['title' => 'Про нас about']);

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'en')
        ->assertSet('open', true)
        ->set('search', 'about')
        ->assertSee('About us')
        ->assertDontSee('About banner')
        ->assertDontSee($ukrainian->title)
        ->call('pick', $this->about->id)
        ->assertDispatched('link-entry-chosen', target: 'data.fields.items.0.link', group: $this->about->entry_group_id)
        ->assertSet('open', false);

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'uk')
        ->call('pick', $this->about->id)
        ->assertNotDispatched('link-entry-chosen');
});

it('edits a link inside a repeater\'s row, at its nested path', function () {
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'teasers'])
        ->set('data.title', 'Teasers')
        ->set('address.slug', 'teasers')
        ->call('addRepeaterRow', 'fields.cards')
        ->call('addRepeaterRow', 'fields.cards')
        ->call('addRepeaterRow', 'fields.cards')
        ->set('data.fields.cards.2.title', 'Read about us')
        ->set('data.fields.cards.2.link.kind', 'entry')
        ->set('data.fields.cards.2.link.group', $this->about->entry_group_id)
        ->assertSeeHtml('data-test="link-data.fields.cards.2.link"')
        ->assertSeeHtml("target: 'data.fields.cards.2.link'")
        ->assertSee('About us')
        ->set('data.fields.cards.0.link.kind', 'url')
        ->set('data.fields.cards.0.link.url', 'javascript:alert(1)')
        ->call('save')
        ->assertHasErrors(['data.fields.cards.0.link.url', 'data.fields.cards.1.link.kind'])
        ->call('removeRepeaterRow', 'fields.cards', 1)
        ->set('data.fields.cards.0.link.url', 'https://example.com')
        ->set('data.fields.more.kind', 'home')
        ->call('save')
        ->assertRedirect();

    $stored = Entry::query()->where('type', 'teasers')->firstOrFail()->fields;

    expect(keysSorted($stored['cards']))->toBe(keysSorted([
        ['title' => null, 'link' => ['kind' => 'url', 'url' => 'https://example.com']],
        ['title' => 'Read about us', 'link' => ['kind' => 'entry', 'group' => $this->about->entry_group_id]],
    ]))->and($stored['more'])->toBe(['kind' => 'home']);
});

it('stores no link for an optional link left empty, and leaves the tree alone in a read-only form', function () {
    $teaser = storeBlock($this->admin, 'teasers', ['cards' => [], 'more' => ['kind' => '', 'group' => null, 'type' => '', 'url' => '']]);

    expect($teaser->fresh()->fields['more'])->toBeNull();

    $menu = storeBlock($this->admin, 'navigations', ['items' => [menuItem('Home', ['kind' => 'home'])]]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'navigations.view'])->create());

    $view = Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])
        ->assertDontSeeHtml('data-test="menu-items-fields.items-add"')
        ->call('addMenuItem', 'fields.items')
        ->call('removeMenuItem', 'fields.items', '0');

    expect($view->get('data.fields.items'))->toHaveCount(1);
});

it('updates a stored menu without changing its items\' ids', function () {
    $menu = storeBlock($this->admin, 'navigations', ['items' => [menuItem('Home', ['kind' => 'home'], id: 'keep01')]]);
    $form = app(ContentTypes::class)->get('navigations')->field('items')->toForm($menu->fields['items']);
    $form[0]['label'] = 'Start';

    saveEntry($this->admin, $menu->type, $menu->locale, ['title' => 'Main menu', 'slug' => 'main', 'status' => 'published', 'fields' => ['items' => $form]], record: $menu);

    expect($menu->fresh()->fields['items'][0])->toMatchArray(['id' => 'keep01', 'label' => 'Start']);
});

it('withholds the title of a linked record whose type the editor may not list, and keeps the link on save', function () {
    $draft = Entry::factory()->page()->create(['title' => 'Secret plan', 'slug' => 'secret', 'path' => 'secret', 'status' => 'draft']);
    $menu = storeBlock($this->admin, 'navigations', ['items' => [
        menuItem('', ['kind' => 'entry', 'group' => $draft->entry_group_id], id: 'item01'),
        menuItem('', ['kind' => 'entry', 'group' => $this->about->entry_group_id], id: 'item02'),
    ]]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'navigations.view', 'navigations.edit'])->create());

    Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])
        ->assertDontSee('Secret plan')
        ->assertDontSee('About us')
        ->assertSee(__('hata::content.form.link.withheld'))
        ->set('data.title', 'Footer menu')
        ->call('save')
        ->assertHasNoErrors();

    $menu->refresh();

    expect($menu->title)->toBe('Footer menu')
        ->and(array_map(fn (array $item) => $item['link'], $menu->fields['items']))->toBe([
            ['kind' => 'entry', 'group' => $draft->entry_group_id],
            ['kind' => 'entry', 'group' => $this->about->entry_group_id],
        ]);
});

it('shows the title of a linked record to an editor who may list its type', function () {
    $menu = storeBlock($this->admin, 'navigations', ['items' => [menuItem('', ['kind' => 'entry', 'group' => $this->about->entry_group_id])]]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'navigations.edit', 'pages.view'])->create());

    Livewire::test('hata::admin.resources.edit', ['resource' => 'navigations', 'record' => $menu->id])
        ->assertSee('About us')
        ->assertDontSee(__('hata::content.form.link.withheld'));
});
