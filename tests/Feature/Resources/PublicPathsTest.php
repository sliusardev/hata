<?php

use App\Models\User;
use Hata\Actions\Resources\EmptyRecordTrash;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Events\ResourcePathsMoved;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\ResourceRedirect;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resources;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogKit;
use Tests\Fixtures\Resources\CatalogKitResource;
use Tests\Fixtures\Resources\CatalogPart;
use Tests\Fixtures\Resources\CatalogPartResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);
    app(Resources::class)->register(new DealerResource);
    seedRolesAndPermissions();
});

/**
 * @param  array<string, mixed>  $more
 */
function catalogSection(string $slug, ?CatalogSection $parent = null, array $more = []): CatalogSection
{
    return CatalogSection::create(['name' => ucfirst($slug), 'slug' => $slug, 'parent_id' => $parent?->id, 'locale' => 'en', ...$more]);
}

function catalogItem(string $slug, ?CatalogSection $section, string $locale = 'en'): CatalogItem
{
    return CatalogItem::create(['name' => ucfirst($slug), 'slug' => $slug, 'section_id' => $section?->id, 'locale' => $locale]);
}

function catalogAdmin(): User
{
    return User::factory()->withPermissions(['admin.access', 'catalog-sections.edit', 'catalog-sections.delete', 'catalog-items.edit', 'catalog-items.delete'])->create();
}

it('stores the path of a root, a child section and an item', function () {
    $root = catalogSection('pumps');
    $child = catalogSection('deep', $root);
    $item = catalogItem('blue-pump', $child);

    expect($root->fresh()?->path)->toBe('pumps')
        ->and($child->fresh()?->path)->toBe('pumps/deep')
        ->and($item->fresh()?->path)->toBe('pumps/deep/blue-pump')
        ->and(app(ResourcePaths::class)->pathFor(app(Resources::class)->get('catalog-items'), $item))->toBe('pumps/deep/blue-pump');
});

it('makes a slug from the title, transliterating', function () {
    $section = CatalogSection::create(['name' => 'Насоси', 'locale' => 'en']);

    expect($section->slug)->toBe('nasosi')
        ->and($section->path)->toBe('nasosi');
});

it('suffixes a slug taken by a record of the other resource in the same base', function () {
    $pumps = catalogSection('pumps');
    catalogSection('a', $pumps);

    $item = catalogItem('a', $pumps);

    expect($item->slug)->toBe('a-2')
        ->and($item->fresh()?->path)->toBe('pumps/a-2');
});

it('moves every descendant and item on a rename and keeps redirects', function () {
    $root = catalogSection('pumps');
    $deep = catalogSection('deep', $root);
    $top = catalogItem('red-pump', $root);
    $low = catalogItem('blue-pump', $deep);

    $root->update(['slug' => 'water-pumps']);

    expect($root->fresh()?->path)->toBe('water-pumps')
        ->and($deep->fresh()?->path)->toBe('water-pumps/deep')
        ->and($top->fresh()?->path)->toBe('water-pumps/red-pump')
        ->and($low->fresh()?->path)->toBe('water-pumps/deep/blue-pump');

    $redirects = ResourceRedirect::query()->orderBy('path')->get()
        ->map(fn (ResourceRedirect $redirect): array => [$redirect->resource, $redirect->locale, $redirect->path, $redirect->record_key])
        ->all();

    expect($redirects)->toBe([
        ['catalog-sections', 'en', 'pumps', $root->id],
        ['catalog-sections', 'en', 'pumps/deep', $deep->id],
        ['catalog-items', 'en', 'pumps/deep/blue-pump', $low->id],
        ['catalog-items', 'en', 'pumps/red-pump', $top->id],
    ]);
});

it('moves in a fixed number of queries', function () {
    $count = function (int $descendants, string $slug): int {
        $root = catalogSection($slug);
        $parent = $root;

        for ($index = 1; $index <= $descendants; $index++) {
            $index % 2 === 0
                ? catalogItem("item-{$index}", $parent)
                : $parent = catalogSection("level-{$index}", $parent);
        }

        $root = CatalogSection::query()->findOrFail($root->id);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $root->update(['slug' => $slug.'-renamed']);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect(CatalogSection::query()->where('path', 'like', $slug.'/%')->count())->toBe(0)
            ->and(CatalogItem::query()->where('path', 'like', $slug.'-renamed/%')->count())->toBe(intdiv($descendants, 2));

        return $queries;
    };

    expect($count(3, 'few'))->toBe($count(30, 'many'));
});

it('removes a redirect whose path a record takes again', function () {
    $root = catalogSection('pumps');
    $deep = catalogSection('deep', $root);

    $root->update(['slug' => 'water-pumps']);
    $root->update(['slug' => 'pumps']);

    expect(ResourceRedirect::query()->whereIn('path', ['pumps', 'pumps/deep'])->exists())->toBeFalse()
        ->and(ResourceRedirect::query()->orderBy('path')->pluck('record_key', 'path')->all())
        ->toBe(['water-pumps' => $root->id, 'water-pumps/deep' => $deep->id])
        ->and($deep->fresh()?->path)->toBe('pumps/deep');
});

it('keeps languages apart', function () {
    $root = catalogSection('pumps');
    catalogSection('deep', $root);
    $uk = catalogSection('pumps', null, ['locale' => 'uk']);
    $ukChild = catalogSection('deep', $uk, ['locale' => 'uk']);

    $root->update(['slug' => 'water-pumps']);

    expect($uk->fresh()?->path)->toBe('pumps')
        ->and($ukChild->fresh()?->path)->toBe('pumps/deep')
        ->and(ResourceRedirect::query()->where('locale', 'uk')->exists())->toBeFalse();
});

it('detaches children before a delete for good', function () {
    $pumps = catalogSection('pumps');
    $item = catalogItem('blue-pump', $pumps);
    $pumps->delete();

    app(ForceDeleteRecord::class)->handle(catalogAdmin(), app(Resources::class)->get('catalog-sections'), $pumps);

    $item = $item->fresh();

    expect(CatalogSection::withTrashed()->find($pumps->id))->toBeNull()
        ->and($item?->section_id)->toBeNull()
        ->and($item?->path)->toBe('blue-pump')
        ->and(ResourceRedirect::query()->where('path', 'pumps/blue-pump')->value('record_key'))->toBe($item?->id)
        ->and(ResourceRedirect::query()->where('resource', 'catalog-sections')->where('record_key', $pumps->id)->exists())->toBeFalse();
});

it('leaves the children of a cascading foreign key to the database on a delete for good', function () {
    app(Resources::class)->register(new CatalogPartResource);
    $pumps = catalogSection('pumps');
    $part = CatalogPart::create(['name' => 'Gear', 'section_id' => $pumps->id, 'locale' => 'en']);
    $item = catalogItem('blue-pump', $pumps);
    $pumps->delete();

    app(ForceDeleteRecord::class)->handle(catalogAdmin(), app(Resources::class)->get('catalog-sections'), $pumps);

    expect(CatalogPart::query()->find($part->id))->toBeNull()
        ->and(ResourceRedirect::query()->where('resource', 'catalog-parts')->exists())->toBeFalse()
        ->and($item->fresh()?->path)->toBe('blue-pump');
});

it('refuses a delete for good that a restricting foreign key holds, and detaches nothing', function () {
    app(Resources::class)->register(new CatalogKitResource);
    $pumps = catalogSection('pumps');
    $kit = CatalogKit::create(['name' => 'Starter', 'section_id' => $pumps->id, 'locale' => 'en']);
    $item = catalogItem('blue-pump', $pumps);
    $pumps->delete();

    expect(fn () => app(ForceDeleteRecord::class)->handle(catalogAdmin(), app(Resources::class)->get('catalog-sections'), $pumps))
        ->toThrow(ProtectedActionException::class);

    expect(CatalogSection::withTrashed()->find($pumps->id))->not->toBeNull()
        ->and($kit->fresh()?->path)->toBe('pumps/starter')
        ->and($kit->fresh()?->section_id)->toBe($pumps->id)
        ->and($item->fresh()?->path)->toBe('pumps/blue-pump')
        ->and($item->fresh()?->section_id)->toBe($pumps->id)
        ->and(ResourceRedirect::query()->count())->toBe(0);
});

it('finds the public resource of a model that an admin-only resource registered first', function () {
    $resources = app(Resources::class);
    $admin = new class extends CatalogKitResource
    {
        public function key(): string
        {
            return 'kits-admin';
        }

        public function publicAddress(): ?PublicAddress
        {
            return null;
        }
    };
    $resources->register($admin);
    $resources->register($public = new CatalogKitResource);

    expect(app(ResourcePaths::class)->publicResourceOf(new CatalogKit))->toBe($public)
        ->and(CatalogKit::create(['name' => 'Starter', 'locale' => 'en'])->path)->toBe('starter');
});

it('detaches children before the trash is emptied, and those deleted with them stay out', function () {
    $pumps = catalogSection('pumps');
    $deep = catalogSection('deep', $pumps);
    $item = catalogItem('blue-pump', $deep);
    $pumps->delete();
    $deep->delete();

    app(EmptyRecordTrash::class)->handle(catalogAdmin(), app(Resources::class)->get('catalog-sections'));

    expect(CatalogSection::withTrashed()->count())->toBe(0)
        ->and($item->fresh()?->path)->toBe('blue-pump')
        ->and(ResourceRedirect::query()->pluck('record_key', 'path')->all())->toBe(['pumps/deep/blue-pump' => $item->id]);
});

it('suffixes a restored record whose path was taken meanwhile and stores no redirect for it', function () {
    $pumps = catalogSection('pumps');
    $deep = catalogSection('deep', $pumps);
    $pumps->delete();
    // Taken behind Hata's back: a trashed record's path counts for every save Hata sees, and the unique index holds it
    // in its own table, so only a row of another table that shares the base (an item at the base) can take it.
    DB::table('fixture_catalog_items')->insert(['name' => 'Other', 'slug' => 'pumps', 'path' => 'pumps', 'locale' => 'en', 'translation_group' => (string) str()->ulid()]);

    app(RestoreRecord::class)->handle(catalogAdmin(), app(Resources::class)->get('catalog-sections'), $pumps);

    expect($pumps->fresh()?->slug)->toBe('pumps-2')
        ->and($pumps->fresh()?->path)->toBe('pumps-2')
        ->and($deep->fresh()?->path)->toBe('pumps-2/deep')
        ->and(ResourceRedirect::query()->count())->toBe(0);
});

it('moves more records than one statement may name, the redirects written a chunk at a time', function () {
    $pumps = catalogSection('pumps');
    $count = PathPrefix::CHUNK + 20;
    DB::table('fixture_catalog_sections')->insert(array_map(fn (int $n): array => [
        'name' => "Child {$n}", 'slug' => "c{$n}", 'path' => "pumps/c{$n}", 'parent_id' => $pumps->id,
        'locale' => 'en', 'translation_group' => (string) str()->ulid(),
    ], range(1, $count)));

    DB::enableQueryLog();
    $pumps->update(['slug' => 'water']);
    $writes = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'resource_redirects') && ! str_starts_with($query['query'], 'select'));

    expect(CatalogSection::query()->where('path', 'like', 'water/%')->count())->toBe($count)
        ->and(ResourceRedirect::query()->count())->toBe($count + 1)
        ->and(ResourceRedirect::query()->where('path', "pumps/c{$count}")->exists())->toBeTrue()
        ->and(count($writes))->toBe(5); // two inserts; the deletes of 2 × 521 paths, three
});

it('dispatches ResourcePathsMoved with the old and new paths', function () {
    Event::fake([ResourcePathsMoved::class]);
    $root = catalogSection('pumps');

    $root->update(['slug' => 'water-pumps']);

    Event::assertDispatchedTimes(ResourcePathsMoved::class, 1);
    Event::assertDispatched(ResourcePathsMoved::class, fn (ResourcePathsMoved $event): bool => $event->resourceKey === 'catalog-sections'
        && $event->locale === 'en'
        && $event->oldPath === 'pumps'
        && $event->newPath === 'water-pumps');
});

it('gives a flat non-translatable record its slug as the path with a null locale scope', function () {
    $dealer = Dealer::create(['name' => 'Kyiv Pumps']);
    $other = Dealer::create(['name' => 'Kyiv Pumps']);

    $dealer->update(['slug' => 'kyiv']);

    expect($dealer->fresh()?->path)->toBe('kyiv')
        ->and($other->fresh()?->path)->toBe('kyiv-pumps-2')
        ->and(ResourceRedirect::query()->get(['resource', 'locale', 'path', 'record_key'])->toArray())
        ->toBe([['resource' => 'dealers', 'locale' => null, 'path' => 'kyiv-pumps', 'record_key' => $dealer->id]]);
});

it('saves a record whose path does not change with the update alone', function () {
    $section = catalogSection('pumps');

    DB::enableQueryLog();
    DB::flushQueryLog();
    $section->update(['name' => 'Pumps and more']);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Unchanged path: the update alone.
    expect($queries)->toBe(1);
});

it('moves a record to a path given in code, with the records below it', function () {
    $root = catalogSection('pumps');
    $item = catalogItem('blue-pump', $root);

    app(ResourcePaths::class)->move(app(Resources::class)->get('catalog-sections'), $root, 'pumps-old');

    expect($root->path)->toBe('pumps-old')
        ->and($root->fresh()?->path)->toBe('pumps-old')
        ->and($item->fresh()?->path)->toBe('pumps-old/blue-pump')
        ->and(ResourceRedirect::query()->orderBy('path')->pluck('path')->all())->toBe(['pumps', 'pumps/blue-pump']);
});
