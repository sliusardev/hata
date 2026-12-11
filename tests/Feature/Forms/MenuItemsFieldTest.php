<?php

use App\Models\User;
use Hata\Actions\Content\CreateEntry;
use Hata\Actions\Content\UpdateEntry;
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
    return app(CreateEntry::class)->handle($actor, app(ContentTypes::class)->get($type), $locale, [
        'title' => 'Main menu', 'slug' => $slug, 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => $fields,
    ]);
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

    expect(array_keys(menuErrors($this->admin, $deep)))->toBe(['fields.items.0.children.0.children.0.children']);

    $tooMany = array_fill(0, 5, menuItem('One', ['kind' => 'home'], [menuItem('Two', ['kind' => 'home'])]));

    expect(array_keys(menuErrors($this->admin, $tooMany)))->toBe(['fields.items']);
});

it('refuses a URL that is not http(s), mailto, tel or a path of the site', function (string $url) {
    expect(array_keys(menuErrors($this->admin, [menuItem('Bad', ['kind' => 'url', 'url' => $url])])))->toBe(['fields.items.0.link.url'])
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
        'fields.items.0.link.group', 'fields.items.1.link.group', 'fields.items.2.link.group',
        'fields.items.3.link.type', 'fields.items.4.link.kind',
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

    $ukrainian = app(CreateEntry::class)->handle($this->admin, app(ContentTypes::class)->get('navigations'), 'uk', [
        'title' => 'Головне меню', 'slug' => 'main', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['items' => $copy],
    ], $english);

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

        public function icon(): string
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

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.content.create', ['type' => 'navigations'])
        ->assertSeeHtml('data-test="menu-items-items"')
        ->set('form.title', 'Main menu')
        ->set('form.slug', 'main')
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items', '0')
        ->call('addMenuItem', 'items', '0.0')
        ->call('addMenuItem', 'items', '0.0.0')
        ->call('addMenuItem', 'items', '7')
        ->call('addMenuItem', 'title');

    $items = $form->get('form.fields.items');

    expect($items)->toHaveCount(2)
        ->and($items[0]['children'][0]['children'])->toHaveCount(1)
        ->and($items[0]['children'][0]['children'][0]['children'])->toBe([])
        ->and($items[0]['id'])->toMatch('/^[a-z0-9]{8}$/')->not->toBe($items[1]['id']);

    $form->assertSeeHtml('data-test="menu-item-items-0.0.0"')
        ->set('form.fields.items.0.label', 'About')
        ->set('form.fields.items.0.link.group', $this->about->entry_group_id)
        ->set('form.fields.items.0.children.0.label', 'Team')
        ->set('form.fields.items.0.children.0.link.kind', 'home')
        ->set('form.fields.items.0.children.0.children.0.label', 'Mail')
        ->set('form.fields.items.0.children.0.children.0.link.kind', 'url')
        ->set('form.fields.items.0.children.0.children.0.link.url', 'mailto:team@example.com')
        ->set('form.fields.items.1.label', 'Contacts')
        ->set('form.fields.items.1.link.kind', 'url')
        ->set('form.fields.items.1.link.url', '/contacts')
        ->assertSee('About us')
        ->call('indentMenuItem', 'items', '0')
        ->call('outdentMenuItem', 'items', '0.0.0')
        ->call('moveMenuItem', 'items', '0.1', -1)
        ->call('indentMenuItem', 'items', '1')
        ->call('moveMenuItem', 'items', '1', -1)
        ->call('addMenuItem', 'items')
        ->call('removeMenuItem', 'items', '1')
        ->call('removeMenuItem', 'items', '5.5')
        ->call('removeMenuItem', 'items', '../0')
        ->call('save')
        ->assertHasNoErrors();

    $stored = Entry::query()->where('type', 'navigations')->firstOrFail()->fields['items'];

    expect(array_column($stored, 'label'))->toBe(['About'])
        ->and(array_column($stored[0]['children'], 'label'))->toBe(['Mail', 'Team', 'Contacts'])
        ->and($stored[0]['children'][1]['children'])->toBe([]);
});

it('offers no fourth level and keeps the tree within three levels when indenting', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.content.create', ['type' => 'navigations'])
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items', '1')
        ->call('addMenuItem', 'items', '1.0')
        ->assertDontSeeHtml('wire:click="addMenuItem(\'items\', \'1.0.0\')"')
        ->assertSeeHtml('wire:click="addMenuItem(\'items\', \'1.0\')"')
        ->call('indentMenuItem', 'items', '1');

    expect($form->get('form.fields.items.1.children.0.children'))->toHaveCount(1)
        ->and($form->get('form.fields.items.0.children'))->toBe([]);
});

it('places a dragged item with its children anywhere in the tree, by ids, within three levels', function () {
    $this->actingAs($this->admin);

    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.content.create', ['type' => 'navigations'])
        ->call('addMenuItem', 'items')
        ->assertDispatched('menu-item-added')
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items')
        ->call('addMenuItem', 'items', '0')
        ->call('addMenuItem', 'items', '0.0');

    [$a, $b, $c] = array_column($form->get('form.fields.items'), 'id');
    $a1 = $form->get('form.fields.items.0.children.0.id');
    $a11 = $form->get('form.fields.items.0.children.0.children.0.id');
    $tree = function (array $items) use (&$tree): array {
        return array_map(fn (array $item): array => [$item['id'] => $tree($item['children'])], $items);
    };

    // under another item, with its child
    $form->call('placeMenuItem', 'items', $a1, $c, 0);
    $nested = [[$a => []], [$b => []], [$c => [[$a1 => [[$a11 => []]]]]]];
    expect($tree($form->get('form.fields.items')))->toBe($nested);

    // refused: deeper than three levels, into itself or its own child, an unknown item or parent or field
    $form->call('placeMenuItem', 'items', $b, $a11, 0)
        ->call('placeMenuItem', 'items', $c, $a, 0)
        ->call('placeMenuItem', 'items', $a1, $a1, 0)
        ->call('placeMenuItem', 'items', $a1, $a11, 0)
        ->call('placeMenuItem', 'items', 'nope', $a, 0)
        ->call('placeMenuItem', 'items', $b, 'nope', 0)
        ->call('placeMenuItem', 'title', $b, $a, 0);
    expect($tree($form->get('form.fields.items')))->toBe($nested);

    // to the top, between two items
    $form->call('placeMenuItem', 'items', $a1, '', 1);
    expect($tree($form->get('form.fields.items')))->toBe([[$a => []], [$a1 => [[$a11 => []]]], [$b => []], [$c => []]]);

    // a position past the end is the end
    $form->call('placeMenuItem', 'items', $a, $a1, 9);
    expect($tree($form->get('form.fields.items')))->toBe([[$a1 => [[$a11 => []], [$a => []]]], [$b => []], [$c => []]]);
});

it('names each item in its bar by its label or its target, and says where it leads', function () {
    $menu = storeBlock($this->admin, 'navigations', ['items' => [
        menuItem('', ['kind' => 'entry', 'group' => $this->about->entry_group_id]),
        menuItem('Write to us', ['kind' => 'url', 'url' => '/contacts']),
    ]]);
    $this->actingAs($this->admin);

    Livewire::test('hata::admin.content.edit', ['type' => 'navigations', 'entry' => $menu])
        ->assertSeeHtmlInOrder(['data-menu-title', 'About us', 'data-menu-title', 'Write to us', '/contacts'])
        ->assertSeeHtml('data-test="menu-items-hint"')
        ->assertSeeHtml('data-test="menu-item-handle"');
});

it('loads the titles of every linked record of the form in one query', function () {
    $pages = Entry::factory()->page()->count(4)->sequence(fn ($sequence) => ['slug' => "page-{$sequence->index}", 'path' => "page-{$sequence->index}", 'title' => "Page {$sequence->index}"])->create();
    $translation = Entry::factory()->translationOf($pages[0], 'uk')->create(['title' => 'Сторінка нуль']);
    $menu = storeBlock($this->admin, 'navigations', ['items' => $pages->map(fn (Entry $page) => menuItem('', ['kind' => 'entry', 'group' => $page->entry_group_id]))->all()]);
    $this->actingAs($this->admin);

    DB::enableQueryLog();
    Livewire::test('hata::admin.content.edit', ['type' => 'navigations', 'entry' => $menu])
        ->assertSee(['Page 0', 'Page 3'])
        ->assertDontSee($translation->title);
    $lookups = collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/entry_group_id[`"]? in/i', $query['query']) === 1);

    expect($lookups)->toHaveCount(1);
});

it('searches records of routable types in the form\'s language and hands the chosen group to the link', function () {
    $this->actingAs($this->admin);
    Entry::factory()->create(['type' => 'banners', 'title' => 'About banner', 'slug' => 'about-banner', 'path' => 'about-banner']);
    $ukrainian = Entry::factory()->translationOf($this->about, 'uk')->create(['title' => 'Про нас about']);

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'form.fields.items.0.link', locale: 'en')
        ->assertSet('open', true)
        ->set('search', 'about')
        ->assertSee('About us')
        ->assertDontSee('About banner')
        ->assertDontSee($ukrainian->title)
        ->call('pick', $this->about->id)
        ->assertDispatched('link-entry-chosen', target: 'form.fields.items.0.link', group: $this->about->entry_group_id)
        ->assertSet('open', false);

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'form.fields.items.0.link', locale: 'uk')
        ->call('pick', $this->about->id)
        ->assertNotDispatched('link-entry-chosen');
});

it('edits a link inside a repeater\'s row, at its nested path', function () {
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.content.create', ['type' => 'teasers'])
        ->set('form.title', 'Teasers')
        ->set('form.slug', 'teasers')
        ->call('addRepeaterRow', 'cards')
        ->call('addRepeaterRow', 'cards')
        ->call('addRepeaterRow', 'cards')
        ->set('form.fields.cards.2.title', 'Read about us')
        ->set('form.fields.cards.2.link.kind', 'entry')
        ->set('form.fields.cards.2.link.group', $this->about->entry_group_id)
        ->assertSeeHtml('data-test="link-form.fields.cards.2.link"')
        ->assertSeeHtml("target: 'form.fields.cards.2.link'")
        ->assertSee('About us')
        ->set('form.fields.cards.0.link.kind', 'url')
        ->set('form.fields.cards.0.link.url', 'javascript:alert(1)')
        ->call('save')
        ->assertHasErrors(['form.fields.cards.0.link.url', 'form.fields.cards.1.link.kind'])
        ->call('removeRepeaterRow', 'cards', 1)
        ->set('form.fields.cards.0.link.url', 'https://example.com')
        ->set('form.fields.more.kind', 'home')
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

    $view = Livewire::test('hata::admin.content.edit', ['type' => 'navigations', 'entry' => $menu])
        ->assertDontSeeHtml('data-test="menu-items-items-add"')
        ->call('addMenuItem', 'items')
        ->call('removeMenuItem', 'items', '0');

    expect($view->get('form.fields.items'))->toHaveCount(1);
});

it('updates a stored menu without changing its items\' ids', function () {
    $menu = storeBlock($this->admin, 'navigations', ['items' => [menuItem('Home', ['kind' => 'home'], id: 'keep01')]]);
    $form = app(ContentTypes::class)->get('navigations')->field('items')->toForm($menu->fields['items']);
    $form[0]['label'] = 'Start';

    app(UpdateEntry::class)->handle($this->admin, $menu, [
        'title' => 'Main menu', 'slug' => 'main', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['items' => $form],
    ]);

    expect($menu->fresh()->fields['items'][0])->toMatchArray(['id' => 'keep01', 'label' => 'Start']);
});

it('withholds the title of a linked record whose type the editor may not list, and keeps the link on save', function () {
    $draft = Entry::factory()->page()->create(['title' => 'Secret plan', 'slug' => 'secret', 'path' => 'secret', 'status' => 'draft']);
    $menu = storeBlock($this->admin, 'navigations', ['items' => [
        menuItem('', ['kind' => 'entry', 'group' => $draft->entry_group_id], id: 'item01'),
        menuItem('', ['kind' => 'entry', 'group' => $this->about->entry_group_id], id: 'item02'),
    ]]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'navigations.view', 'navigations.edit'])->create());

    Livewire::test('hata::admin.content.edit', ['type' => 'navigations', 'entry' => $menu])
        ->assertDontSee('Secret plan')
        ->assertDontSee('About us')
        ->assertSee(__('hata::content.form.link.withheld'))
        ->set('form.title', 'Footer menu')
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

    Livewire::test('hata::admin.content.edit', ['type' => 'navigations', 'entry' => $menu])
        ->assertSee('About us')
        ->assertDontSee(__('hata::content.form.link.withheld'));
});
