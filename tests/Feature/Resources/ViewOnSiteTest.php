<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Livewire\Admin\ResourceFormPage;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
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
        ->assertSeeHtml('data-test="row-action-viewOnSite-'.$pumps->id.'"')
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
    viewOnSiteList('catalog-sections')->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$draft->id.'"');

    viewOnSiteUser('catalog-sections', ['view']);
    viewOnSiteEdit('catalog-sections', $draft->id)->assertDontSeeHtml('data-test="view-record"');
    viewOnSiteList('catalog-sections')->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$draft->id.'"');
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

    // the row's item says why it leads nowhere, in place of the link
    $list = viewOnSiteList('catalog-sections');
    $item = Str::before(Str::after($list->html(), 'data-test="row-action-viewOnSite-'.$nasosy->id.'"'), '</p>');

    expect($item)->toContain(__('hata::content.form.language_off'));
    $list->assertDontSeeHtml('href="'.app(Resources::class)->get('catalog-sections')->getPublicUrl($nasosy).'"');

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
    viewOnSiteList('leaflets')->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$leaflet->id.'"');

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
    Hata::recordActions('resources.*')->remove('viewOnSite');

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
        ->assertSeeHtml('data-test="row-action-viewOnSite-'.$leaflet->id.'"')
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

it('draws the row item with the label, icon, new tab and url a site modified', function () {
    viewOnSiteUser('catalog-sections');
    $pumps = viewOnSiteSection('pumps');
    Hata::recordActions('resources.*')->modify('viewOnSite', fn (Action $action) => $action
        ->label('Open the page')
        ->icon('globe-alt')
        ->url(fn ($record): string => 'https://example.test/sections/'.$record->getKey(), false));

    $html = viewOnSiteList('catalog-sections')->html();
    $item = Str::between($html, 'data-test="row-action-viewOnSite-'.$pumps->id.'"', '</a>');
    $tag = Str::afterLast(Str::before($html, 'data-test="row-action-viewOnSite-'.$pumps->id.'"'), '<a ');

    expect($item)->toContain('Open the page')->not->toContain(__('hata::content.list.actions.view'))
        ->and($tag)->toContain('href="https://example.test/sections/'.$pumps->id.'"')->not->toContain('target="_blank"')
        ->and($html)->toContain('wire:key="row-action-viewOnSite-'.$pumps->id.'"')
        // Flux draws the named icon (globe-alt has a meridian path the arrow has not).
        ->and($item.$tag)->toContain(viewOnSiteIconMarkup('globe-alt'))->not->toContain(viewOnSiteIconMarkup('arrow-top-right-on-square'));
});

/**
 * The SVG Flux draws for an icon in a menu item, to tell icons apart in a page's HTML.
 */
function viewOnSiteIconMarkup(string $icon): string
{
    $svg = Blade::render('<flux:icon :icon="$icon" variant="mini" />', ['icon' => $icon]);

    return Str::between($svg, '<path', '/>');
}

/**
 * The dealers, their public query narrowed to leave out the one named "hidden".
 */
function narrowedDealers(): DealerResource
{
    $resource = new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('name', '!=', 'hidden');
        }
    };
    app(Resources::class)->register($resource);

    return $resource;
}

it('previews a record a narrowed public query hides, with one query shared by the header and the Address card', function () {
    narrowedDealers();
    $hidden = Dealer::create(['name' => 'hidden', 'slug' => 'hidden']);
    $shown = Dealer::create(['name' => 'Acme', 'slug' => 'acme']);

    viewOnSiteUser('dealers');
    viewOnSiteEdit('dealers', $hidden->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSee(__('hata::content.form.preview'));
    viewOnSiteEdit('dealers', $shown->id)->assertSee(__('hata::content.form.view'));

    $page = viewOnSiteEdit('dealers', $hidden->id)->instance();
    unset($page->viewOnSite, $page->addressCard);
    Closure::bind(fn () => $this->recordPublic = null, $page, ResourceFormPage::class)(); // a new request: the first render's memo is gone
    DB::flushQueryLog();
    DB::enableQueryLog();
    $page->viewOnSite;
    $page->addressCard;

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and(DB::getQueryLog()[0]['query'])->toContain('exists');

    // The list does not ask the narrowed query per row: an editor gets the item (a preview for the hidden one)...
    viewOnSiteList('dealers')
        ->assertSeeHtml('data-test="row-action-viewOnSite-'.$hidden->id.'"')
        ->assertSeeHtml('data-test="row-action-viewOnSite-'.$shown->id.'"');

    // ...a user who may only view gets none, as the Address card shows such a user no address.
    viewOnSiteUser('dealers', ['view']);
    viewOnSiteEdit('dealers', $hidden->id)->assertDontSeeHtml('data-test="view-record"');
    viewOnSiteList('dealers')
        ->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$hidden->id.'"')
        ->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$shown->id.'"');
});

it('treats every record as not public once a site removed the resources source', function () {
    viewOnSiteUser('catalog-sections');
    $pumps = viewOnSiteSection('pumps');
    Hata::publicSources()->remove('resources');

    viewOnSiteEdit('catalog-sections', $pumps->id)
        ->assertSeeHtml('data-test="view-record"')
        ->assertSee(__('hata::content.form.preview'))
        ->assertDontSee(__('hata::content.form.view'));
    viewOnSiteList('catalog-sections')->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$pumps->id.'"');
});
