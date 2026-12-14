<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Columns\TextColumn;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

uses(AssertsListQueries::class);

/*
 * A resource with public pages shows each record's address under its list's first column (the default description
 * of `Resources::register()`), read from the row's own columns.
 */

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
    seedRolesAndPermissions();
    DealerResource::$tableSelect = null;
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new DealerResource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'dealers.view', 'catalog-sections.view', 'makers.view'])->create());
});

afterEach(function () {
    DealerResource::$tableSelect = null;
});

function addressLineList(string $resource, array $query = []): string
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource])->html();
}

function addressLineDealers(int $count): void
{
    foreach (range(1, $count) as $ignored) {
        Dealer::create(['name' => 'Dealer '.Str::random(6)]);
    }
}

it('shows a record\'s public address under its title, in the record\'s language, relative to the site', function () {
    $pumps = CatalogSection::create(['name' => 'Pumps', 'slug' => 'pumps', 'locale' => 'en', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute()]);
    CatalogSection::create(['name' => 'Deep', 'slug' => 'deep', 'parent_id' => $pumps->id, 'locale' => 'en', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute()]);
    CatalogSection::create(['name' => 'Насоси', 'slug' => 'nasosy', 'locale' => 'uk', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute()]);
    Dealer::create(['name' => 'Acme']);

    expect(addressLineList('catalog-sections'))
        ->toContain('data-test="cell-description">/catalog/pumps</span>')
        ->toContain('data-test="cell-description">/catalog/pumps/deep</span>')
        ->toContain('data-test="cell-description">/ua/kataloh/nasosy</span>')
        ->and(addressLineList('dealers'))->toContain('data-test="cell-description">/dealers/acme</span>');
});

it('reads the address columns of a resource that names its list\'s columns', function () {
    DealerResource::$tableSelect = ['name'];
    Dealer::create(['name' => 'Acme']);

    expect(addressLineList('dealers'))->toContain('data-test="cell-description">/dealers/acme</span>');
});

it('shows no address line on a resource without public pages', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    User::factory()->create(['name' => 'Somebody']);

    expect(addressLineList('users'))->not->toContain('data-test="cell-description"');
});

it('lets a site turn the address line off or replace it', function () {
    Dealer::create(['name' => 'Acme', 'city' => 'Lviv']);
    $resource = app(Resources::class)->get('dealers');

    Hata::columns($resource->target())->modify('name', fn () => TextColumn::make('name')->description(null)->toTableColumn($resource, 10));
    expect(addressLineList('dealers'))->not->toContain('data-test="cell-description"');

    Hata::columns($resource->target())->modify('name', fn () => TextColumn::make('name')->description(fn (Dealer $dealer): ?string => $dealer->city)->toTableColumn($resource, 10));
    expect(addressLineList('dealers'))->toContain('data-test="cell-description">Lviv</span>')->not->toContain('/dealers/acme</span>');
});

it('adds no query to the list, for 1 row or 20', function () {
    $this->assertListQueriesStable(addressLineDealers(...), fn () => addressLineList('dealers'));

    // the same count as the list without the line
    $count = function (): int {
        addressLineList('dealers');
        DB::flushQueryLog();
        DB::enableQueryLog();
        addressLineList('dealers');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $with = $count();
    $resource = app(Resources::class)->get('dealers');
    Hata::columns($resource->target())->modify('name', fn (TableColumn $column) => $column->with(description: null));

    expect(addressLineList('dealers'))->not->toContain('data-test="cell-description"')
        ->and($count())->toBe($with);
});
