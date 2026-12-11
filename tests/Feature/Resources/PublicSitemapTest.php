<?php

use Hata\Enums\EntryStatus;
use Hata\Resources\Resources;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

/**
 * English (the default, unprefixed), Ukrainian at `/ua`, German at `/de` (where the catalogue has no base) and French
 * switched off; the catalogue and the dealers registered.
 */
beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true, 'prefix' => 'ua'],
            ['code' => 'de', 'active' => true],
            ['code' => 'fr', 'active' => false],
        ],
        'content_default_locale' => 'en',
    ]);
});

function sitemapCatalog(): void
{
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);
}

function resourceSitemap(): string
{
    return test()->get('/sitemap.xml')->assertOk()->streamedContent();
}

/**
 * @return list<string> every <loc>
 */
function resourceSitemapLocs(string $xml): array
{
    preg_match_all('#<loc>([^<]+)</loc>#', $xml, $matches);

    return $matches[1];
}

/**
 * The `<url>` line of the address.
 */
function resourceSitemapLine(string $xml, string $url): ?string
{
    preg_match('#<url><loc>'.preg_quote($url, '#').'</loc>.*?</url>#', $xml, $matches);

    return $matches[0] ?? null;
}

/**
 * @param  array<string, mixed>  $more
 */
function sitemapSection(string $slug, ?CatalogSection $parent = null, array $more = []): CatalogSection
{
    return CatalogSection::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'parent_id' => $parent?->id,
        'locale' => 'en',
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

/**
 * @param  array<string, mixed>  $more
 */
function sitemapItem(string $slug, ?CatalogSection $section, array $more = []): CatalogItem
{
    return CatalogItem::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'section_id' => $section?->id,
        'locale' => 'en',
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

it('lists a base owner\'s list in each language with a base, with each other as alternates', function () {
    sitemapCatalog();

    $xml = resourceSitemap();
    $line = resourceSitemapLine($xml, url('/catalog'));

    expect(resourceSitemapLocs($xml))->toContain(url('/catalog'), url('/ua/kataloh'))
        ->not->toContain(url('/de/catalog'))
        ->and($line)->toContain('<xhtml:link rel="alternate" hreflang="uk" href="'.url('/ua/kataloh').'"/>')
        ->and($line)->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.url('/catalog').'"/>')
        ->and($xml)->not->toContain('hreflang="de"');
});

it('lists every public record in its language with its lastmod and its translations as alternates', function () {
    sitemapCatalog();
    $pumps = sitemapSection('pumps');
    sitemapSection('nasosy', more: ['locale' => 'uk', 'translation_group' => $pumps->translation_group]);
    // German has no base: neither a line nor an alternate
    sitemapSection('pumpen', more: ['locale' => 'de', 'translation_group' => $pumps->translation_group]);
    $deep = sitemapSection('deep', $pumps);
    $item = sitemapItem('blue-pump', $deep);

    $xml = resourceSitemap();
    $pumpsLine = resourceSitemapLine($xml, url('/catalog/pumps'));

    expect(resourceSitemapLocs($xml))->toContain(url('/catalog/pumps'), url('/ua/kataloh/nasosy'), url('/catalog/pumps/deep'), url('/catalog/pumps/deep/blue-pump'))
        ->and($xml)->not->toContain('pumpen')
        ->and($pumpsLine)->toContain('<lastmod>'.$pumps->fresh()->updated_at->utc()->toAtomString().'</lastmod>')
        ->and($pumpsLine)->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.url('/catalog/pumps').'"/>')
        ->and($pumpsLine)->toContain('<xhtml:link rel="alternate" hreflang="uk" href="'.url('/ua/kataloh/nasosy').'"/>')
        ->and(resourceSitemapLine($xml, url('/ua/kataloh/nasosy')))->toContain('hreflang="en" href="'.url('/catalog/pumps').'"')
        // a record without a translation has no alternates
        ->and(resourceSitemapLine($xml, url('/catalog/pumps/deep/blue-pump')))->toContain('<lastmod>'.$item->fresh()->updated_at->utc()->toAtomString().'</lastmod>')
        ->not->toContain('xhtml:link');
});

it('leaves out drafts, scheduled and trashed records, rows without a path and translations that are not public', function () {
    sitemapCatalog();
    $pumps = sitemapSection('pumps');
    sitemapSection('nasosy', more: ['locale' => 'uk', 'translation_group' => $pumps->translation_group, 'status' => EntryStatus::Draft]);
    sitemapSection('drafted', more: ['status' => EntryStatus::Draft]);
    sitemapSection('later', more: ['published_at' => now()->addDay()]);
    sitemapSection('gone')->delete();
    DB::table('fixture_catalog_sections')->insert(['name' => 'Raw', 'locale' => 'en', 'translation_group' => (string) Str::ulid(), 'status' => 'published', 'published_at' => now()->subMinute()]);

    $xml = resourceSitemap();

    expect($xml)->not->toContain('nasosy')
        ->not->toContain('drafted')
        ->not->toContain('later')
        ->not->toContain('gone')
        ->and(resourceSitemapLine($xml, url('/catalog/pumps')))->not->toContain('xhtml:link');
});

it('lists a record of a resource without translations once per language, the languages alternates of each other', function () {
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    $xml = resourceSitemap();
    $line = resourceSitemapLine($xml, url('/dealers/north'));

    expect(resourceSitemapLocs($xml))->toContain(url('/dealers'), url('/dealers/north'), url('/ua/dealers/north'), url('/de/dealers/north'))
        ->not->toContain(url('/fr/dealers/north'))
        ->and($line)->toContain('hreflang="uk" href="'.url('/ua/dealers/north').'"')
        ->and($line)->toContain('hreflang="de" href="'.url('/de/dealers/north').'"');
});

it('leaves out a resource that is not in the sitemap', function () {
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function inSitemap(): bool
        {
            return false;
        }
    });
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    expect(resourceSitemap())->not->toContain('/dealers');
});

it('moves Last-Modified when an item is saved', function () {
    sitemapCatalog();
    $this->travelTo(now()->subDay());
    $item = sitemapItem('blue-pump', sitemapSection('pumps'));
    $this->travelBack();

    $before = strtotime((string) $this->get('/sitemap.xml')->headers->get('Last-Modified'));

    $this->travel(5)->minutes();
    $item->update(['name' => 'Bluer pump']);

    $after = strtotime((string) $this->get('/sitemap.xml')->headers->get('Last-Modified'));

    expect($after)->toBeGreaterThan($before)
        ->and($after)->toBe($item->fresh()->updated_at->getTimestamp());
});

it('moves Last-Modified when a scheduled item goes live without a write', function () {
    sitemapCatalog();
    $this->travelTo(now()->subDays(2));
    $section = sitemapSection('pumps');
    $soon = sitemapItem('soon', $section, ['published_at' => now()->addDays(3)]);
    $this->travelBack();

    $before = strtotime((string) $this->get('/sitemap.xml')->headers->get('Last-Modified'));

    $this->travelTo($soon->published_at->addMinute());
    $after = strtotime((string) $this->get('/sitemap.xml')->headers->get('Last-Modified'));

    expect($after)->toBeGreaterThan($before)
        ->and($after)->toBe($soon->published_at->getTimestamp());
});

it('reads the records in the same number of queries for 3 records as for 30', function () {
    sitemapCatalog();

    $sections = function (int $from, int $to): void {
        for ($i = $from; $i <= $to; $i++) {
            $section = sitemapSection("section-{$i}");
            sitemapSection("rozdil-{$i}", more: ['locale' => 'uk', 'translation_group' => $section->translation_group]);
            sitemapItem("item-{$i}", $section);
        }
    };

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        resourceSitemap();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $sections(1, 3);
    $few = $count();

    $sections(4, 30);
    $many = $count();

    expect(substr_count(resourceSitemap(), '<url>'))->toBeGreaterThanOrEqual(90)
        ->and($many)->toBe($few);
});

it('leaves out a record and an alternate the resource\'s public query excludes', function () {
    app(Resources::class)->register(new class extends CatalogSectionResource
    {
        public function key(): string
        {
            return 'catalog-sections';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('name', '<>', 'Hidden');
        }
    });
    $pumps = sitemapSection('pumps');
    sitemapSection('hidden', more: ['name' => 'Hidden', 'locale' => 'uk', 'translation_group' => $pumps->translation_group]);
    sitemapSection('secret', more: ['name' => 'Hidden']);

    $xml = resourceSitemap();

    expect(resourceSitemapLocs($xml))->toContain(url('/catalog/pumps'))
        ->and($xml)->not->toContain('hidden')
        ->not->toContain('secret')
        ->and(resourceSitemapLine($xml, url('/catalog/pumps')))->not->toContain('xhtml:link');
});

it('lists every record across chunks when the public query has an order of its own', function () {
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->with('nonexistent')->orderByDesc('name');
        }
    });
    $total = ResourceSource::SITEMAP_CHUNK + 20;
    // names follow the keys, so an order by name descending ahead of the key would page wrongly between chunks
    $rows = array_map(fn (int $i): array => ['name' => sprintf('d%04d', $i), 'slug' => "dealer-{$i}", 'path' => "dealer-{$i}", 'created_at' => now(), 'updated_at' => now()], range(1, $total));

    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('fixture_dealers')->insert($chunk);
    }

    $locs = array_filter(resourceSitemapLocs(resourceSitemap()), fn (string $loc): bool => str_starts_with($loc, url('/dealers').'/'));

    expect(array_values(array_diff($locs, array_map(fn (int $i): string => url("/dealers/dealer-{$i}"), range(1, $total)))))->toBe([])->and($locs)->toHaveCount($total);
});
