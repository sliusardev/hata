<?php

use Hata\Models\ResourceRedirect;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSectionResource;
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
 * A row written around the model (no events): no path, and a slug only when given.
 *
 * @param  array<string, mixed>  $more
 */
function rawRow(string $table, string $name, array $more = []): int
{
    return (int) DB::table($table)->insertGetId([
        'name' => $name,
        'locale' => 'en',
        'translation_group' => (string) Str::ulid(),
        'status' => 'published',
        'published_at' => now()->subMinute(),
        'created_at' => now(),
        'updated_at' => now(),
        ...$more,
    ]);
}

/**
 * @return array<int, array{slug: string|null, path: string|null}> key => slug and path
 */
function rawPaths(string $table): array
{
    return DB::table($table)->orderBy('id')->get(['id', 'slug', 'path'])
        ->mapWithKeys(fn (object $row): array => [(int) $row->id => ['slug' => $row->slug, 'path' => $row->path]])
        ->all();
}

it('builds the slugs and paths of raw rows, roots first, and is idempotent', function () {
    // the child rows come before their root, so an order by key is not the tree's
    $deep = rawRow('fixture_catalog_sections', 'Deep wells');
    $root = rawRow('fixture_catalog_sections', 'Pumps');
    DB::table('fixture_catalog_sections')->where('id', $deep)->update(['parent_id' => $root]);
    $deeper = rawRow('fixture_catalog_sections', 'Deeper', ['parent_id' => $deep, 'slug' => 'kept-slug']);
    $twin = rawRow('fixture_catalog_sections', 'Pumps');
    $nasosy = rawRow('fixture_catalog_sections', 'Насоси', ['locale' => 'uk']);
    $item = rawRow('fixture_catalog_items', 'Blue pump', ['section_id' => $deeper]);
    $loose = rawRow('fixture_catalog_items', 'Loose');

    $this->artisan('hata:resources-paths')
        ->expectsOutputToContain('Built the paths of 5 of 5 records of [catalog-sections]; 0 not reached from a root.')
        ->expectsOutputToContain('Built the paths of 2 of 2 records of [catalog-items]; 0 not reached from a root.')
        ->assertSuccessful();

    expect(rawPaths('fixture_catalog_sections'))->toBe([
        $deep => ['slug' => 'deep-wells', 'path' => 'pumps/deep-wells'],
        $root => ['slug' => 'pumps', 'path' => 'pumps'],
        $deeper => ['slug' => 'kept-slug', 'path' => 'pumps/deep-wells/kept-slug'],
        $twin => ['slug' => 'pumps-2', 'path' => 'pumps-2'],
        $nasosy => ['slug' => 'nasosy', 'path' => 'nasosy'],
    ])->and(rawPaths('fixture_catalog_items'))->toBe([
        $item => ['slug' => 'blue-pump', 'path' => 'pumps/deep-wells/kept-slug/blue-pump'],
        $loose => ['slug' => 'loose', 'path' => 'loose'],
    ])->and(ResourceRedirect::query()->count())->toBe(0);

    $this->get('/catalog/pumps/deep-wells/kept-slug/blue-pump')->assertOk();

    $this->artisan('hata:resources-paths')
        ->expectsOutputToContain('Built the paths of 0 of 5 records of [catalog-sections]; 0 not reached from a root.')
        ->expectsOutputToContain('Built the paths of 0 of 2 records of [catalog-items]; 0 not reached from a root.')
        ->assertSuccessful();

    expect(rawPaths('fixture_catalog_sections')[$twin])->toBe(['slug' => 'pumps-2', 'path' => 'pumps-2']);
});

it('rebuilds a path that no longer follows its parent, without a redirect', function () {
    $root = rawRow('fixture_catalog_sections', 'Pumps', ['slug' => 'pumps', 'path' => 'pumps']);
    $child = rawRow('fixture_catalog_sections', 'Wells', ['slug' => 'wells', 'path' => 'old/wells', 'parent_id' => $root]);

    $this->artisan('hata:resources-paths', ['resource' => 'catalog-sections'])
        ->expectsOutputToContain('Built the paths of 1 of 2 records of [catalog-sections]; 0 not reached from a root.')
        ->doesntExpectOutputToContain('catalog-items')
        ->assertSuccessful();

    expect(rawPaths('fixture_catalog_sections')[$child])->toBe(['slug' => 'wells', 'path' => 'pumps/wells'])
        ->and(ResourceRedirect::query()->count())->toBe(0);
});

it('includes trashed rows', function () {
    $trashed = rawRow('fixture_catalog_sections', 'Old', ['deleted_at' => now()]);

    $this->artisan('hata:resources-paths', ['resource' => 'catalog-sections'])->assertSuccessful();

    expect(rawPaths('fixture_catalog_sections')[$trashed]['path'])->toBe('old');
});

it('fills a resource without translations', function () {
    app(Resources::class)->register(new DealerResource);
    $id = (int) DB::table('fixture_dealers')->insertGetId(['name' => 'North Star', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('hata:resources-paths', ['resource' => 'dealers'])->assertSuccessful();

    expect(rawPaths('fixture_dealers')[$id])->toBe(['slug' => 'north-star', 'path' => 'north-star']);
});

it('refuses a key that is not a resource with public pages', function () {
    $this->artisan('hata:resources-paths', ['resource' => 'nope'])
        ->expectsOutputToContain('Unknown resource with public pages [nope].')
        ->assertFailed();
});

it('skips a record whose path would pass the column\'s length, naming it', function () {
    $root = rawRow('fixture_catalog_sections', str_repeat('a', 200));
    $child = rawRow('fixture_catalog_sections', str_repeat('b', 60), ['parent_id' => $root]);

    $this->artisan('hata:resources-paths', ['resource' => 'catalog-sections'])
        ->expectsOutputToContain("Skipped the record [{$child}] of [catalog-sections]: its path would be longer than 255 characters.")
        ->expectsOutputToContain('Built the paths of 1 of 2 records of [catalog-sections]')
        ->assertSuccessful();

    expect(rawPaths('fixture_catalog_sections')[$child]['path'])->toBeNull();
});

it('counts the rows no root leads to', function () {
    $first = rawRow('fixture_catalog_sections', 'First');
    $second = rawRow('fixture_catalog_sections', 'Second', ['parent_id' => $first]);
    // a cycle: no root above either
    DB::table('fixture_catalog_sections')->where('id', $first)->update(['parent_id' => $second]);
    rawRow('fixture_catalog_sections', 'Root');

    $this->artisan('hata:resources-paths', ['resource' => 'catalog-sections'])
        ->expectsOutputToContain('Built the paths of 1 of 1 records of [catalog-sections]; 2 not reached from a root.')
        ->assertSuccessful();
});

it('builds the paths of content types\' rows too, each type in its own address space', function () {
    app(ContentTypes::class)->register(new ProductsType);
    $insert = fn (string $type, string $slug, ?int $parent = null): int => (int) DB::table('entries')->insertGetId([
        'entry_group_id' => DB::table('entry_groups')->insertGetId(['type' => $type, 'created_at' => now(), 'updated_at' => now()]),
        'type' => $type, 'locale' => 'en', 'title' => ucfirst($slug), 'slug' => $slug, 'path' => 'raw-'.$slug, 'parent_id' => $parent,
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $about = $insert('pages', 'about');
    $team = $insert('pages', 'team', $about);
    $product = $insert('products', 'about');

    $this->artisan('hata:resources-paths')->assertSuccessful();

    expect(DB::table('entries')->whereIn('id', [$about, $team, $product])->orderBy('id')->pluck('path')->all())
        ->toBe(['about', 'about/team', 'about'])
        ->and(ResourceRedirect::query()->count())->toBe(0);
});
