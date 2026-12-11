<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Leaflet;
use Tests\Fixtures\Resources\LeafletResource;
use Tests\Fixtures\Resources\RoutedLeafletResource;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
    seedRolesAndPermissions();
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new LeafletResource);
    app(Resources::class)->register(new RoutedLeafletResource);
});

/**
 * @param  list<string>  $actions
 */
function viewOnSiteUser(string $resource, array $actions = ['view', 'create', 'edit']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$resource}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

function viewOnSiteSection(string $slug, EntryStatus $status = EntryStatus::Published, string $locale = 'en'): CatalogSection
{
    return CatalogSection::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'locale' => $locale,
        'status' => $status,
        'published_at' => $status === EntryStatus::Published ? now()->subMinute() : null,
    ]);
}

function viewOnSiteLeaflet(string $title): Leaflet
{
    return Leaflet::create(['title' => $title, 'locale' => 'en', 'translation_group' => (string) Str::ulid()]);
}

function viewOnSiteEdit(string $resource, int $id): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $resource, 'record' => $id]);
}

function viewOnSiteList(string $resource): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => $resource]);
}

it('offers "View on site" in the header and the row menu for a public record of a resource with an address', function () {
    viewOnSiteUser('catalog-sections');
    $pumps = viewOnSiteSection('pumps');
    $url = $pumps->publicUrl();

    viewOnSiteEdit('catalog-sections', $pumps->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSeeHtml('href="'.$url.'"')
        ->assertSee(__('hata::content.form.view'))
        ->assertDontSee(__('hata::content.form.preview'))
        ->assertDontSeeHtml('data-test="language-off-note"');

    viewOnSiteList('catalog-sections')
        ->assertSeeHtml('data-test="view-record-'.$pumps->id.'"')
        ->assertSeeHtml('href="'.$url.'"')
        ->assertSee(__('hata::content.list.actions.view'));
});

it('offers a "Preview" of a draft to an editor, and nothing to a user who may only view', function () {
    $draft = viewOnSiteSection('draft', EntryStatus::Draft);

    viewOnSiteUser('catalog-sections');
    viewOnSiteEdit('catalog-sections', $draft->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSee(__('hata::content.form.preview'));
    // The row menu offers public records only, as content's does.
    viewOnSiteList('catalog-sections')->assertDontSeeHtml('data-test="view-record-'.$draft->id.'"');

    viewOnSiteUser('catalog-sections', ['view']);
    viewOnSiteEdit('catalog-sections', $draft->id)->assertDontSeeHtml('data-test="view-record"');
    viewOnSiteList('catalog-sections')->assertDontSeeHtml('data-test="view-record-'.$draft->id.'"');
});

it('shows a public record to a user who may only view', function () {
    $pumps = viewOnSiteSection('pumps');

    viewOnSiteUser('catalog-sections', ['view']);
    viewOnSiteEdit('catalog-sections', $pumps->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSee(__('hata::content.form.view'));
});

it('shows the language-off note for a record in a switched-off language, a preview for an editor', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => false, 'prefix' => 'ua']],
    ]);
    viewOnSiteUser('catalog-sections');
    $nasosy = viewOnSiteSection('nasosy', locale: 'uk');

    viewOnSiteEdit('catalog-sections', $nasosy->id)
        ->assertSeeHtml('data-test="language-off-note"')
        ->assertSee(__('hata::content.form.language_off'))
        ->assertSeeHtml('data-test="view-record"')
        ->assertSee(__('hata::content.form.preview'));

    viewOnSiteList('catalog-sections')
        ->assertSeeHtml('data-test="language-off-note-'.$nasosy->id.'"')
        ->assertDontSeeHtml('data-test="view-record-'.$nasosy->id.'"');

    // A user who may only view gets the note, without the preview.
    viewOnSiteUser('catalog-sections', ['view']);
    viewOnSiteEdit('catalog-sections', $nasosy->id)
        ->assertSeeHtml('data-test="language-off-note"')
        ->assertDontSeeHtml('data-test="view-record"');
});

it('offers nothing in the trash', function () {
    viewOnSiteUser('catalog-sections', ['view', 'edit', 'delete']);
    $pumps = viewOnSiteSection('pumps');
    $pumps->delete();

    viewOnSiteEdit('catalog-sections', $pumps->id)->assertDontSeeHtml('data-test="view-record"');
});

it('offers nothing, and runs no query for it, for a resource without an address', function () {
    viewOnSiteUser('leaflets');
    $leaflet = viewOnSiteLeaflet('Spring');

    viewOnSiteEdit('leaflets', $leaflet->id)->assertDontSeeHtml('data-test="view-record"');
    viewOnSiteList('leaflets')->assertDontSeeHtml('data-test="view-record-'.$leaflet->id.'"');

    $page = viewOnSiteEdit('leaflets', $leaflet->id)->instance();
    unset($page->viewOnSite);
    DB::flushQueryLog();
    DB::enableQueryLog();

    expect($page->viewOnSite)->toBeNull()
        ->and(DB::getQueryLog())->toBe([]);

    // The list's queries are the same as without the row item registered at all.
    $count = function (): int {
        viewOnSiteList('leaflets');
        DB::flushQueryLog();
        viewOnSiteList('leaflets');

        return count(DB::getQueryLog());
    };
    $with = $count();
    Hata::rowActions('resources.*')->remove('view');

    expect($count())->toBe($with);
});

it('offers the address an overridden getPublicUrl() returns, as "View on site"', function () {
    viewOnSiteUser('routed-leaflets', ['view']);
    $leaflet = viewOnSiteLeaflet('Spring');

    viewOnSiteEdit('routed-leaflets', $leaflet->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSeeHtml('href="'.url('/leaflet-pages/'.$leaflet->id).'"')
        ->assertSee(__('hata::content.form.view'));

    viewOnSiteList('routed-leaflets')
        ->assertSeeHtml('data-test="view-record-'.$leaflet->id.'"')
        ->assertSeeHtml('href="'.url('/leaflet-pages/'.$leaflet->id).'"');
});

it('runs as many queries for a list of two rows as for one of ten', function () {
    viewOnSiteUser('catalog-sections', ['view', 'edit', 'delete']);
    $seed = function (int $count, int $from): void {
        foreach (range($from, $from + $count - 1) as $i) {
            viewOnSiteSection('section-'.$i, $i % 2 === 0 ? EntryStatus::Published : EntryStatus::Draft);
        }
    };
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        viewOnSiteList('catalog-sections');

        return count(DB::getQueryLog());
    };

    $seed(2, 1);
    viewOnSiteList('catalog-sections');
    $few = $count();
    $seed(8, 3);

    expect($count())->toBe($few);
});

it('draws the header button and the Address card of the default public query without a query', function () {
    viewOnSiteUser('catalog-sections');
    $pumps = viewOnSiteSection('pumps');
    $page = viewOnSiteEdit('catalog-sections', $pumps->id)->instance();
    unset($page->viewOnSite, $page->addressCard);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $page->viewOnSite;
    $page->addressCard;

    expect(DB::getQueryLog())->toBe([]);
});
