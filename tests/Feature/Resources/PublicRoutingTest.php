<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\ScopedDealer;
use Tests\Fixtures\Resources\ScopedDealerResource;

/**
 * The site's languages: English (the default, unprefixed) and Ukrainian at `/ua`, both on, plus `$more`.
 *
 * @param  list<array{code: string, active: bool}>  $more
 */
function routingLanguages(array $more = []): void
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ...$more],
        'content_default_locale' => 'en',
    ]);
}

beforeEach(function () {
    routingLanguages();
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);
});

/**
 * A published section (or `$status`), at `$slug` under `$parent`, in `$locale`, in `$group` when given.
 *
 * @param  array<string, mixed>  $more
 */
function routedSection(string $slug, string $locale = 'en', ?CatalogSection $parent = null, array $more = []): CatalogSection
{
    return CatalogSection::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'parent_id' => $parent?->id,
        'locale' => $locale,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

function routedItem(string $slug, ?CatalogSection $section, string $locale = 'en'): CatalogItem
{
    return CatalogItem::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'section_id' => $section?->id,
        'locale' => $locale,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
}

/**
 * Signed in, with the session cookie a browser would send, so the lookup goes on past LookUpContent.
 *
 * @param  list<string>  $permissions
 */
function routingViewer(array $permissions): void
{
    test()->actingAs(User::factory()->withPermissions($permissions)->create())
        ->withCookie((string) config('session.cookie'), 'a-session');
}

/**
 * The queries a request runs whose bindings hold `$binding` (the lookups of one path), or that name one of `$tables`.
 *
 * @param  list<string>  $tables
 * @return list<string>
 */
function routingQueries(Closure $request, ?string $binding = null, array $tables = []): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    return array_values(array_map(fn (array $query): string => $query['query'], array_filter($log, fn (array $query): bool => ($binding !== null && in_array($binding, $query['bindings'], true))
        || array_any($tables, fn (string $table): bool => str_contains($query['query'], $table)))));
}

/**
 * The `hreflang` codes the head of a response lists, `x-default` left out.
 *
 * @return list<string>
 */
function hreflangsOf(TestResponse $response): array
{
    preg_match_all('/<link rel="alternate" hreflang="([^"]+)"/', (string) $response->getContent(), $matches);

    return array_values(array_diff($matches[1], ['x-default']));
}

it('finds a section and an item at their addresses in each language', function () {
    $pumps = routedSection('pumps');
    routedSection('nasosi', 'uk', more: ['translation_group' => $pumps->translation_group]);
    routedItem('blue-pump', $pumps);

    $this->get('/catalog/pumps')->assertOk()->assertSeeText('Pumps');
    $this->get('/ua/kataloh/nasosi')->assertOk()->assertSeeText('Nasosi');
    $this->get('/catalog/pumps/blue-pump')->assertOk()->assertSeeText('Blue-pump');

    // the other language's base, and a path of the other language under it: not a resource's
    $this->get('/ua/catalog/pumps')->assertNotFound();
    $this->get('/kataloh/nasosi')->assertNotFound();
    $this->get('/catalog/nasosi')->assertNotFound();
});

it('answers 404 for a language missing from the base array', function () {
    routingLanguages([['code' => 'pl', 'active' => true]]);
    $pumps = routedSection('pumps');
    routedSection('nasosi', 'uk', more: ['translation_group' => $pumps->translation_group]);
    routedSection('pumps', 'pl', more: ['translation_group' => $pumps->translation_group]);

    $this->get('/pl/catalog/pumps')->assertNotFound();
    $this->get('/pl/kataloh/pumps')->assertNotFound();

    expect(hreflangsOf($this->get('/catalog/pumps')->assertOk()))->toBe(['en', 'uk']);
});

it('hides a draft, a scheduled and a trashed record from a guest before the session', function (string $state) {
    $section = routedSection('secret', more: match ($state) {
        'draft' => ['status' => EntryStatus::Draft, 'published_at' => null],
        'scheduled' => ['published_at' => now()->addDay()],
        default => [],
    });

    if ($state === 'trashed') {
        $section->delete();
    }

    $response = $this->get('/catalog/secret')->assertNotFound();

    expect($response->headers->getCookies())->toBe([]);
})->with(['draft', 'scheduled', 'trashed']);

it('previews a draft for a viewer with edit and refuses one with view only', function () {
    routedSection('draft', more: ['status' => EntryStatus::Draft, 'published_at' => null]);

    routingViewer(['catalog-sections.view']);
    $this->get('/catalog/draft')->assertNotFound();

    routingViewer(['catalog-sections.edit']);
    $response = $this->get('/catalog/draft')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', escape: false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('opens a record in a switched-off language only for a viewer with edit', function () {
    routingLanguages([['code' => 'pl', 'active' => false]]);
    app(Resources::class)->register(new DealerResource);
    seedRolesAndPermissions();
    Dealer::create(['name' => 'Acme', 'slug' => 'acme']);

    $this->get('/pl/dealers/acme')->assertNotFound();

    routingViewer(['dealers.view']);
    $this->get('/pl/dealers/acme')->assertNotFound();

    routingViewer(['dealers.edit']);
    $this->get('/pl/dealers/acme')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', escape: false);
});

it('redirects an old path with 301 and no-cache, and 404s a redirect to a hidden record for a guest', function () {
    $pumps = routedSection('pumps');
    routedItem('blue-pump', $pumps);
    $pumps->update(['slug' => 'water-pumps']);

    $this->get('/catalog/pumps')->assertStatus(301)->assertRedirect(url('/catalog/water-pumps'))
        ->assertHeader('Cache-Control', 'no-cache, private');
    $this->get('/catalog/pumps/blue-pump')->assertStatus(301)->assertRedirect(url('/catalog/water-pumps/blue-pump'));

    $pumps->update(['status' => EntryStatus::Draft]);

    $response = $this->get('/catalog/pumps')->assertNotFound();
    expect($response->headers->getCookies())->toBe([]);

    routingViewer(['catalog-sections.edit']);
    $this->get('/catalog/pumps')->assertStatus(301)->assertRedirect(url('/catalog/water-pumps'));
});

it('answers 404 for a redirect whose record is gone and deletes that redirect', function () {
    ResourceRedirect::query()->create(['resource' => 'catalog-items', 'locale' => 'en', 'path' => 'pumps/gone', 'record_key' => 9999]);

    $this->get('/catalog/pumps/gone')->assertNotFound();

    expect(ResourceRedirect::query()->where('path', 'pumps/gone')->exists())->toBeFalse();
});

it('keeps a redirect to a record a global scope hides, and answers it 404', function () {
    app(Resources::class)->register(new ScopedDealerResource);
    $closed = ScopedDealer::create(['name' => 'Closed', 'slug' => 'closed-shop', 'city' => 'closed']);
    ResourceRedirect::query()->create(['resource' => 'dealers', 'locale' => null, 'path' => 'old-shop', 'record_key' => $closed->id]);

    $this->get('/dealers/old-shop')->assertNotFound();

    expect(ResourceRedirect::query()->where('path', 'old-shop')->exists())->toBeTrue();
});

it('keeps a redirect to a trashed record and answers it 404', function () {
    $pumps = routedSection('pumps');
    $pumps->update(['slug' => 'water-pumps']);
    $pumps->delete();

    $this->get('/catalog/pumps')->assertNotFound();

    expect(ResourceRedirect::query()->where('path', 'pumps')->exists())->toBeTrue();
});

it('lists hreflang alternates of the public translations', function () {
    $pumps = routedSection('pumps');
    $uk = routedSection('nasosi', 'uk', more: ['translation_group' => $pumps->translation_group]);

    $response = $this->get('/catalog/pumps')->assertOk()
        ->assertSee('hreflang="uk" href="'.url('/ua/kataloh/nasosi').'"', escape: false);
    expect(hreflangsOf($response))->toBe(['en', 'uk']);

    $uk->update(['status' => EntryStatus::Draft]);

    // one address left: no alternates at all
    expect(hreflangsOf($this->get('/catalog/pumps')->assertOk()->assertDontSee('/ua/kataloh/nasosi')))->toBe([]);

    // an editor's switcher leads to the draft too
    routingViewer(['catalog-sections.edit']);
    expect(hreflangsOf($this->get('/catalog/pumps')->assertOk()))->toBe(['en', 'uk']);
});

it('serves a non-translatable flat record in every language', function () {
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'Acme', 'slug' => 'acme']);

    $this->get('/dealers/acme')->assertOk()->assertSeeText('Acme');
    $response = $this->get('/ua/dealers/acme')->assertOk()->assertSeeText('Acme')
        ->assertSee('hreflang="en" href="'.url('/dealers/acme').'"', escape: false);

    expect(hreflangsOf($response))->toBe(['en', 'uk']);
});

it('lists the base owner at the bare base', function () {
    $this->get('/catalog')->assertOk();
    $this->get('/ua/kataloh')->assertOk();
});

it('runs one lookup query for a section and two for an item (the section misses, the item hits), and none for /about', function () {
    $pumps = routedSection('pumps');
    routedItem('blue-pump', $pumps);
    Entry::factory()->page()->published()->inLocale('en')->create(['slug' => 'about', 'path' => 'about']);

    // warm up, so what is read once per process does not count
    $this->get('/catalog/pumps');

    expect(routingQueries(fn () => $this->get('/catalog/pumps')->assertOk(), binding: 'pumps'))->toHaveCount(1)
        ->and(routingQueries(fn () => $this->get('/catalog/pumps/blue-pump')->assertOk(), binding: 'pumps/blue-pump'))->toHaveCount(2)
        ->and(routingQueries(fn () => $this->get('/about')->assertOk(), tables: ['fixture_catalog', 'resource_redirects']))->toBe([])
        // the record, its translations and its children (a root has no ancestors); the default public query asks
        // nothing more
        ->and(routingQueries(fn () => $this->get('/catalog/pumps')->assertOk(), tables: ['fixture_catalog_sections']))->toHaveCount(3);
});

it('lets a site\'s own route win inside a resource base', function () {
    routedSection('special');
    $nasosi = routedSection('nasosi', 'uk');
    Route::localized(fn () => Route::get('catalog/special', fn () => 'site route'));
    Route::getRoutes()->refreshNameLookups();

    $this->get('/catalog/special')->assertOk()->assertSee('site route');
    $this->get('/ua/kataloh/nasosi')->assertOk()->assertSeeText($nasosi->name);
});

it('labels the Address card\'s link by the lookup\'s rule: a record the public query narrows out opens as a preview', function () {
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('name', '!=', 'hidden');
        }
    });
    $hidden = Dealer::create(['name' => 'hidden', 'slug' => 'hidden']);
    $shown = Dealer::create(['name' => 'Acme', 'slug' => 'acme']);
    seedRolesAndPermissions();
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'dealers.view', 'dealers.edit'])->create());
    $card = fn (Dealer $dealer): ?array => Livewire::test('hata::admin.resources.edit', ['resource' => 'dealers', 'record' => $dealer->id])->instance()->addressCard;

    expect($card($hidden))->toMatchArray(['open' => true, 'public' => false])
        ->and($card($shown))->toMatchArray(['open' => true, 'public' => true]);
});

it('runs the resource\'s own public query only when the hook is overridden', function () {
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('name', '!=', 'hidden');
        }
    });
    Dealer::create(['name' => 'hidden', 'slug' => 'hidden']);
    Dealer::create(['name' => 'Acme', 'slug' => 'acme']);

    $this->get('/dealers/hidden')->assertNotFound();
    $this->get('/dealers/acme')->assertOk();
});
