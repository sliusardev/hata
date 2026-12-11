<?php

use Hata\Enums\EntryStatus;
use Hata\Models\Media;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceImages;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);
});

/**
 * @param  array<string, mixed>  $more
 */
function helperSection(string $slug, ?CatalogSection $parent = null, array $more = []): CatalogSection
{
    return CatalogSection::create(['name' => ucfirst($slug), 'slug' => $slug, 'parent_id' => $parent?->id, 'locale' => 'en', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute(), ...$more]);
}

/**
 * @param  array<string, mixed>  $more
 */
function helperItem(string $slug, ?CatalogSection $section, array $more = []): CatalogItem
{
    return CatalogItem::create(['name' => ucfirst($slug), 'slug' => $slug, 'section_id' => $section?->id, 'locale' => 'en', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute(), ...$more]);
}

it('gives the newest public items of the current language, their images loaded, in two queries', function () {
    $pumps = helperSection('pumps');
    $photo = Media::factory()->image()->create();
    helperItem('a-pump', $pumps);
    helperItem('b-pump', $pumps, ['photo_id' => $photo->id]);
    helperItem('c-pump', $pumps, ['photo_id' => $photo->id]);
    helperItem('drafted', $pumps, ['status' => EntryStatus::Draft]);
    helperItem('nasos', null, ['locale' => 'uk']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $records = resource_records('catalog-items', 2);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($records->pluck('name')->all())->toBe(['C-pump', 'B-pump'])
        ->and($records->every(fn (CatalogItem $item): bool => $item->relationLoaded(ResourceImages::RELATION)))->toBeTrue()
        ->and($records->first()->publicImage?->is($photo))->toBeTrue()
        ->and($queries)->toBe(2);

    // remembered for the request
    DB::flushQueryLog();
    DB::enableQueryLog();
    resource_records('catalog-items', 2);
    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
});

it('gives the records of the page\'s language', function () {
    helperItem('a-pump', helperSection('pumps'));
    helperItem('nasos', null, ['locale' => 'uk']);

    app(ContentLocales::class)->setCurrent('uk');

    expect(resource_records('catalog-items')->pluck('name')->all())->toBe(['Nasos']);
});

it('gives the records filed under a record', function () {
    $pumps = helperSection('pumps');
    $deep = helperSection('deep', $pumps);
    helperSection('shallow', $pumps);
    helperSection('valves');
    helperItem('a-pump', $pumps);
    helperItem('b-pump', $deep);

    expect(resource_records('catalog-items', under: $pumps)->pluck('name')->all())->toBe(['A-pump'])
        ->and(resource_records('catalog-items', under: $deep)->pluck('name')->all())->toBe(['B-pump'])
        ->and(resource_records('catalog-sections', under: $pumps)->pluck('name')->sort()->values()->all())->toBe(['Deep', 'Shallow'])
        ->and(resource_records('catalog-sections', under: helperItem('c-pump', $pumps)))->toBeEmpty();
});

it('is empty for a key no resource has, and for a limit below 1', function () {
    helperItem('a-pump', helperSection('pumps'));

    expect(resource_records('nope'))->toBeEmpty()
        ->and(resource_records('catalog-items', 0))->toBeEmpty()
        ->and(resource_records('catalog-items', 1))->toHaveCount(1);
});

it('gives a resource without translations its records in every language', function () {
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'North', 'slug' => 'north']);
    Dealer::create(['name' => 'South', 'slug' => 'south']);

    app(ContentLocales::class)->setCurrent('uk');

    expect(resource_records('dealers')->pluck('name')->all())->toBe(['South', 'North']);
});

it('refuses a resource without public pages, whose records are the admin\'s', function () {
    expect(app(Resources::class)->find('makers'))->not->toBeNull();

    expect(fn () => resource_records('makers'))->toThrow(InvalidArgumentException::class, 'resource [makers] has none');
});
