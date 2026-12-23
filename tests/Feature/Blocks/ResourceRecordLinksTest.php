<?php

use App\Models\User;
use Hata\Blocks\BlockContext;
use Hata\Blocks\MenuLink;
use Hata\Blocks\MenuResolver;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Enums\EntryStatus;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Link;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    seedRolesAndPermissions();

    app(ContentTypes::class)->register(new MenuBlock)->register(new SliderBlock);
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);

    $resources = app(Resources::class);
    $resources->register(new CatalogSectionResource);
    $resources->register(new class extends CatalogItemResource
    {
        /**
         * Whether the public query leaves out the items named "Hidden", as a site's own condition would.
         */
        public static bool $narrowed = false;

        /**
         * Whether the public query joins the sections (which have an `id`, a `translation_group`, a `locale` and a
         * `path` too) without a select of its own (`'star'`: with a bare `select('*')`), to keep the items of published
         * sections, as a site's may.
         */
        public static string|bool $joined = false;

        public function key(): string
        {
            return 'catalog-items';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()
                ->when(self::$narrowed, fn (Builder $query) => $query->where('name', '!=', 'Hidden'))
                ->when(self::$joined === 'star', fn (Builder $query) => $query->select('*'))
                ->when(self::$joined !== false, fn (Builder $query) => $query
                    ->join('fixture_catalog_sections', 'fixture_catalog_sections.id', '=', 'fixture_catalog_items.section_id')
                    ->where('fixture_catalog_sections.status', EntryStatus::Published->value));
        }
    });
    $resources->find('catalog-items')::$narrowed = false;
    $resources->find('catalog-items')::$joined = false;
    $resources->register(new DealerResource);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
    $this->page = Entry::factory()->page()->published()->create(['title' => 'About us', 'slug' => 'about-us', 'path' => 'about-us']);
    Entry::factory()->page()->published()->translationOf($this->page, 'uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
});

/**
 * A published section of the catalogue in a language, in the translation group of `$of` when given.
 *
 * @param  array<string, mixed>  $more
 */
function linkedSection(string $name, string $locale = 'en', ?CatalogSection $of = null, array $more = []): CatalogSection
{
    return CatalogSection::create([
        'name' => $name,
        'slug' => Str::slug($name),
        'locale' => $locale,
        'translation_group' => $of?->translation_group,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

/**
 * A published item of the catalogue in a section, in the translation group of `$of` when given.
 */
function linkedItem(string $name, CatalogSection $section, string $locale = 'en', ?CatalogItem $of = null): CatalogItem
{
    return CatalogItem::create([
        'name' => $name,
        'slug' => Str::slug($name),
        'section_id' => $section->id,
        'locale' => $locale,
        'translation_group' => $of?->translation_group,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
}

/**
 * A record link as stored.
 *
 * @return array{kind: string, resource: string, record: int}
 */
function recordLink(string $resource, int $record): array
{
    return ['kind' => 'record', 'resource' => $resource, 'record' => $record];
}

/**
 * A placed, published menu block holding the items, in English, its Ukrainian translation sharing them.
 *
 * @param  list<array<string, mixed>>  $items
 */
function recordMenu(array $items): Entry
{
    $menu = Entry::factory()->published()->create(['type' => 'menu', 'title' => 'Catalogue', 'fields' => ['items' => $items]]);
    Entry::factory()->published()->translationOf($menu, 'uk')->create(['title' => 'Каталог', 'fields' => ['items' => $items]]);

    BlockPlacement::query()->create([
        'entry_group_id' => $menu->entry_group_id,
        'position' => 'footer',
        'order' => 0,
        'visibility' => 'all',
        'targets' => null,
        'fallback' => false,
    ]);

    return $menu;
}

/**
 * A menu item as stored.
 *
 * @param  array<string, mixed>  $link
 * @return array<string, mixed>
 */
function recordItem(array $link, ?string $label = null): array
{
    return ['id' => Str::lower(Str::random(8)), 'label' => $label, 'link' => $link, 'children' => []];
}

/**
 * The footer position's HTML on a page.
 */
function recordFooter(string $html): string
{
    preg_match('~<footer data-test="position-footer">(.*?)</footer>~s', $html, $match);

    return trim((string) preg_replace('~>\s+<~', '><', $match[1] ?? 'MISSING WRAPPER'));
}

/**
 * Validation errors of saving a menu block with the items, by key.
 *
 * @param  list<array<string, mixed>>  $items
 * @return array<string, list<string>>
 */
function recordMenuErrors(User $actor, array $items): array
{
    try {
        saveEntry($actor, 'menu', 'en', [
            'title' => 'Menu', 'slug' => 'menu-'.Str::lower(Str::random(8)), 'parent_id' => null, 'author_id' => null, 'image_id' => null,
            'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
            'seo_description' => null, 'body' => null, 'fields' => ['items' => $items],
        ]);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('stores a record link as the resource and the record, and binds every key in the form', function () {
    $pumps = linkedSection('Pumps');

    expect(MenuLink::from(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => (string) $pumps->id, 'url' => 'x'])?->toArray())
        ->toBe(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => $pumps->id])
        ->and(MenuLink::from(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => null]))->toBeNull()
        ->and(MenuLink::from(['kind' => 'record', 'resource' => '', 'record' => 3]))->toBeNull()
        ->and(MenuLink::from(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => 'a b']))->toBeNull()
        ->and(MenuLink::formValue(null, 'record'))->toBe(['kind' => 'record', 'group' => null, 'type' => '', 'url' => '', 'resource' => '', 'record' => null]);
});

it('accepts a record of a public resource and refuses another resource, a missing record or none', function () {
    app(Resources::class)->register(new NoteResource);
    $pumps = linkedSection('Pumps');
    $trashed = linkedSection('Old');
    $trashed->delete();
    $note = Note::query()->forceCreate(['title' => 'Private']);

    expect(recordMenuErrors($this->admin, [
        recordItem(recordLink('catalog-sections', $pumps->id)),
        recordItem(recordLink('catalog-sections', $trashed->id)),
    ]))->toBe([]);

    expect(array_keys(recordMenuErrors($this->admin, [
        recordItem(recordLink('notes', $note->id)),
        recordItem(recordLink('catalog-sections', 999999)),
        recordItem(recordLink('nothing', 1)),
        recordItem(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => null]),
    ])))->toEqualCanonicalizing([
        'data.fields.items.0.link.resource',
        'data.fields.items.1.link.record',
        'data.fields.items.2.link.resource',
        'data.fields.items.3.link.record',
    ]);
});

it('checks the records a menu links in one query per resource', function () {
    $sections = collect(range(1, 4))->map(fn (int $i): CatalogSection => linkedSection("Section {$i}"));
    $dealer = Dealer::create(['name' => 'North', 'slug' => 'north']);
    $items = [...$sections->map(fn (CatalogSection $section): array => recordItem(recordLink('catalog-sections', $section->id)))->all(), recordItem(recordLink('dealers', $dealer->id))];

    DB::enableQueryLog();
    $errors = recordMenuErrors($this->admin, $items);
    $lookups = collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/from [`"]?fixture_(catalog_sections|dealers)[`"]?/i', $query['query']) === 1);
    DB::disableQueryLog();

    expect($errors)->toBe([])->and($lookups)->toHaveCount(2);
});

it('leads to the record in the visitor\'s language, following its translations, and to a dealer in every language', function () {
    $pumps = linkedSection('Pumps');
    linkedSection('Насоси', 'uk', $pumps);
    $dealer = Dealer::create(['name' => 'North', 'slug' => 'north']);
    recordMenu([recordItem(recordLink('catalog-sections', $pumps->id)), recordItem(recordLink('dealers', $dealer->id), 'Our dealer')]);

    $en = recordFooter($this->get('/about-us')->assertOk()->getContent());
    $uk = recordFooter($this->get('/ua/pro-nas')->assertOk()->getContent());

    expect($en)->toContain('<a href="'.url('/catalog/pumps').'">Pumps</a>')
        ->and($en)->toContain('<a href="'.url('/dealers/north').'">Our dealer</a>')
        ->and($uk)->toContain('<a href="'.url('/ua/kataloh/nasosi').'">Насоси</a>')
        ->and($uk)->toContain('<a href="'.url('/ua/dealers/north').'">Our dealer</a>');
});

it('follows a rename, and leaves out a target that is hidden or gone in the language', function () {
    $pumps = linkedSection('Pumps');
    $draft = linkedSection('Draft', more: ['status' => EntryStatus::Draft]);
    $gone = linkedSection('Gone');
    recordMenu([
        recordItem(recordLink('catalog-sections', $pumps->id)),
        recordItem(recordLink('catalog-sections', $draft->id)),
        recordItem(recordLink('catalog-sections', $gone->id)),
    ]);
    $gone->delete();

    $pumps->update(['slug' => 'water-pumps']);

    $en = recordFooter($this->get('/about-us')->assertOk()->getContent());
    $uk = recordFooter($this->get('/ua/pro-nas')->assertOk()->getContent());

    expect($en)->toContain('<a href="'.url('/catalog/water-pumps').'">Pumps</a>')
        ->and($en)->not->toContain('Draft')
        ->and($en)->not->toContain('Gone')
        ->and($uk)->not->toContain('<a');

    $this->actingAs($this->admin);

    expect(recordFooter($this->get('/about-us')->assertOk()->getContent()))->not->toContain('Draft');
});

it('resolves every record link of a page in one query per resource, translatable ones included, whatever their number', function () {
    $count = function (int $links): int {
        CatalogItem::query()->forceDelete();
        CatalogSection::query()->forceDelete();
        Dealer::query()->delete();
        Entry::query()->where('type', 'menu')->forceDelete();
        BlockPlacement::query()->delete();

        $items = [];

        for ($i = 1; $i <= $links; $i++) {
            $section = linkedSection("Section {$links}-{$i}");
            $ukSection = linkedSection("Розділ {$links}-{$i}", 'uk', $section);
            $item = linkedItem("Item {$links}-{$i}", $section);
            linkedItem("Виріб {$links}-{$i}", $ukSection, 'uk', $item);
            $dealer = Dealer::create(['name' => "Dealer {$links}-{$i}", 'slug' => "dealer-{$links}-{$i}"]);
            $items[] = recordItem(recordLink('catalog-sections', $section->id));
            $items[] = recordItem(recordLink('catalog-items', $item->id));
            $items[] = recordItem(recordLink('dealers', $dealer->id));
        }

        recordMenu($items);
        $this->get('/ua/pro-nas')->assertOk()->assertSee("Розділ {$links}-{$links}")->assertSee("Виріб {$links}-{$links}");

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/ua/pro-nas')->assertOk();
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        expect($queries->filter(fn (array $query): bool => str_contains($query['query'], 'fixture_catalog_sections')))->toHaveCount(1)
            ->and($queries->filter(fn (array $query): bool => str_contains($query['query'], 'fixture_catalog_items')))->toHaveCount(1)
            ->and($queries->filter(fn (array $query): bool => str_contains($query['query'], 'fixture_dealers')))->toHaveCount(1);

        return $queries->count();
    };

    expect($count(1))->toBe($count(5));
});

it('gives a guest no link when the translation in the language is a draft, scheduled or in the trash', function (string $state) {
    $pumps = linkedSection('Pumps');
    $ukrainian = linkedSection('Насоси', 'uk', $pumps, match ($state) {
        'draft' => ['status' => EntryStatus::Draft],
        'scheduled' => ['published_at' => now()->addDay()],
        default => [],
    });

    if ($state === 'trashed') {
        $ukrainian->delete();
    }

    recordMenu([recordItem(recordLink('catalog-sections', $pumps->id))]);

    expect(recordFooter($this->get('/about-us')->assertOk()->getContent()))->toContain(url('/catalog/pumps'))
        ->and(recordFooter($this->get('/ua/pro-nas')->assertOk()->getContent()))->not->toContain('<a')->not->toContain('Насоси');
})->with(['draft', 'scheduled', 'trashed']);

it('gives a guest no link to a record its resource leaves out of its public query', function () {
    app(Resources::class)->find('catalog-items')::$narrowed = true;
    $section = linkedSection('Pumps');
    $ukSection = linkedSection('Насоси', 'uk', $section);
    $shown = linkedItem('Shown', $section);
    linkedItem('Показаний', $ukSection, 'uk', $shown);
    $hidden = linkedItem('Hidden', $section);
    linkedItem('Hidden', $ukSection, 'uk', $hidden);
    recordMenu([recordItem(recordLink('catalog-items', $shown->id)), recordItem(recordLink('catalog-items', $hidden->id))]);

    $en = recordFooter($this->get('/about-us')->assertOk()->getContent());
    $uk = recordFooter($this->get('/ua/pro-nas')->assertOk()->getContent());

    expect($en)->toContain('Shown')->not->toContain('Hidden')
        ->and($uk)->toContain('Показаний')->not->toContain('Hidden');
});

it('links a record of a resource whose public query joins another table with the same columns', function (string|bool $joined) {
    app(Resources::class)->find('catalog-items')::$joined = $joined;
    // ids apart, so a section's id or path taken for the item's would show
    linkedSection('Spare 1');
    linkedSection('Spare 2');
    $section = linkedSection('Pumps');
    $ukSection = linkedSection('Насоси', 'uk', $section);
    $item = linkedItem('Blue pump', $section);
    linkedItem('Синій насос', $ukSection, 'uk', $item);
    $drafted = linkedSection('Drafts', more: ['status' => EntryStatus::Draft]);
    $hidden = linkedItem('Hidden pump', $drafted);
    recordMenu([recordItem(recordLink('catalog-items', $item->id)), recordItem(recordLink('catalog-items', $hidden->id))]);

    $en = recordFooter($this->get('/about-us')->assertOk()->getContent());
    $uk = recordFooter($this->get('/ua/pro-nas')->assertOk()->getContent());

    expect($en)->toContain('<a href="'.url('/catalog/pumps/blue-pump').'">Blue pump</a>')->not->toContain('Hidden')
        ->and($uk)->toContain('<a href="'.url('/ua/kataloh/nasosi/sinii-nasos').'">Синій насос</a>');

    app(ContentLocales::class)->setCurrent('en');

    // a plain list of the public query too: the item's own id and path, not the joined section's
    expect(resource_records('catalog-items')->map(fn (CatalogItem $record): array => [$record->id, $record->path])->all())->toBe([[$item->id, 'pumps/blue-pump']]);
})->with(['no select' => true, 'select *' => 'star']);

it('lists the records of a public resource in the form\'s language and hands the chosen one to the link', function () {
    $this->actingAs($this->admin);
    app(Resources::class)->register(new NoteResource);
    $pumps = linkedSection('Pumps');
    $ukrainian = linkedSection('Насоси pumps', 'uk', $pumps);
    linkedSection('Valves');

    $picker = Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'en', kind: 'record', resource: 'catalog-sections')
        ->assertSet('open', true)
        ->assertSet('resourceKey', 'catalog-sections')
        ->assertSee('Valves')
        ->set('search', 'pump')
        ->assertSee('Pumps')
        ->assertDontSee('Valves')
        ->assertDontSee($ukrainian->name);

    expect(array_keys($picker->instance()->resources))->toBe(['catalog-sections', 'catalog-items', 'dealers']);

    $picker->call('pickRecord', (string) $pumps->id)
        ->assertDispatched('link-entry-chosen', target: 'data.fields.items.0.link', resource: 'catalog-sections', record: $pumps->id)
        ->assertSet('open', false);

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'en', kind: 'record', resource: 'catalog-sections')
        ->call('pickRecord', (string) $ukrainian->id)
        ->assertNotDispatched('link-entry-chosen');

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'en', kind: 'record', resource: 'notes')
        ->assertSet('resourceKey', 'catalog-sections');
});

it('names a linked record in the menu editor, loading the titles in one query per resource', function () {
    $this->actingAs($this->admin);
    $pumps = linkedSection('Pumps');
    $dealer = Dealer::create(['name' => 'North', 'slug' => 'north']);
    $menu = recordMenu([recordItem(recordLink('catalog-sections', $pumps->id)), recordItem(recordLink('dealers', $dealer->id)), recordItem(recordLink('dealers', 999999))]);

    DB::enableQueryLog();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'menu', 'record' => $menu->id])
        ->assertSeeHtmlInOrder(['data-menu-title', 'Pumps', 'data-menu-title', 'North'])
        ->assertSee(__('hata::content.form.link.missing'));
    $lookups = collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/from [`"]?fixture_(catalog_sections|dealers)[`"]?/i', $query['query']) === 1);
    DB::disableQueryLog();

    expect($lookups)->toHaveCount(2);
});

it('asks for a resource and a record, and saves the record a link editor chose', function () {
    $this->actingAs($this->admin);
    $pumps = linkedSection('Pumps');

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'menu'])
        ->set('data.title', 'Catalogue')
        ->set('address.slug', 'catalogue')
        ->call('addMenuItem', 'items')
        ->set('data.fields.items.0.link.kind', 'record')
        ->assertSee(__('hata::content.form.link.not_chosen'))
        ->assertSeeHtml("kind: 'record'")
        ->call('save')
        ->assertHasErrors(['data.fields.items.0.link.resource', 'data.fields.items.0.link.record'])
        ->set('data.fields.items.0.link.resource', 'catalog-sections')
        ->set('data.fields.items.0.link.record', $pumps->id)
        ->assertSee('Pumps')
        ->call('save')
        ->assertRedirect();

    expect(Entry::query()->where('type', 'menu')->sole()->fields['items'][0]['link'])
        ->toEqual(['kind' => 'record', 'resource' => 'catalog-sections', 'record' => $pumps->id]);
});

it('marks a record link current on the page of the record it leads to, through the block context', function () {
    $pumps = linkedSection('Pumps');
    $ukrainian = linkedSection('Насоси', 'uk', $pumps);
    $valves = linkedSection('Valves');
    $context = new BlockContext;
    $resolver = fn (): MenuResolver => tap(new MenuResolver('uk', $context, app(ContentTypes::class), app(ContentLocales::class)), fn (MenuResolver $resolver) => $resolver->load([MenuLink::record('catalog-sections', $pumps->id), MenuLink::record('catalog-sections', $valves->id)]));

    expect($resolver()->link(recordLink('catalog-sections', $pumps->id))['current'])->toBeFalse();

    $context->forResourceRecord('catalog-sections', $ukrainian->id);

    expect($resolver()->link(recordLink('catalog-sections', $pumps->id)))->toBe(['url' => url('/ua/kataloh/nasosi'), 'label' => 'Насоси', 'current' => true]);

    $context->forRecord($this->page);

    expect($context->isResourceRecord('catalog-sections', $ukrainian->id))->toBeFalse();
});

it('picks nothing for a key that cannot be the record\'s, and offers the kind only to a user who may view a public resource', function () {
    $this->actingAs($this->admin);
    linkedSection('Pumps');

    Livewire::test('hata::entry-link-picker')
        ->dispatch('choose-link-entry', target: 'data.fields.items.0.link', locale: 'en', kind: 'record', resource: 'catalog-sections')
        ->call('pickRecord', 'abc')
        ->assertNotDispatched('link-entry-chosen')
        ->assertSet('open', true);

    $menu = recordMenu([recordItem(['kind' => 'home'])]);

    expect(array_keys(Livewire::test('hata::admin.resources.edit', ['resource' => 'menu', 'record' => $menu->id])->instance()->linkResources))
        ->toBe(['catalog-sections', 'catalog-items', 'dealers']);

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'menu.view', 'menu.edit'])->create());

    expect(Livewire::test('hata::admin.resources.edit', ['resource' => 'menu', 'record' => $menu->id])->instance()->linkResources)->toBe([]);
});

it('leads to the list of a public resource, current on it, and offers no list a resource does not have', function () {
    $list = ['kind' => 'list', 'type' => 'catalog-sections'];
    $url = (string) app(Resources::class)->find('catalog-sections')?->listUrl('en');

    expect(recordMenuErrors($this->admin, [recordItem($list, 'Catalogue')]))->toBe([])
        ->and(array_keys(Link::listTypes('en')))->toContain('catalog-sections', 'dealers')->not->toContain('catalog-items', 'notes')
        ->and($url)->not->toBe('')
        ->and(list_url('catalog-sections'))->toBe($url)
        ->and(list_url('catalog-items'))->toBeNull();

    $links = new MenuResolver('en', app(BlockContext::class), app(ContentTypes::class), app(ContentLocales::class));
    expect($links->link($list, 'Catalogue'))->toBe(['url' => $url, 'label' => 'Catalogue', 'current' => false]);

    app(BlockContext::class)->forList(app(Resources::class)->find('catalog-sections') ?? new CatalogSectionResource);
    expect($links->link($list)['current'] ?? null)->toBeTrue()
        ->and($links->link(['kind' => 'list', 'type' => 'catalog-items']))->toBeNull();
});
