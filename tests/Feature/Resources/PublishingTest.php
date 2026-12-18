<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Actions\Resources\SetRecordStatus;
use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new ProductResource);
    app(Resources::class)->register(new ProductCategoryResource);
});

/**
 * @param  list<string>  $actions
 */
function actingAsPublisher(array $actions = ['view', 'create', 'edit'], string $key = 'products'): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$key}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function publishingProduct(string $name, array $more = [], string $locale = 'en', ?string $group = null): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

/**
 * @param  array<string, mixed>  $query
 */
function publishingList(array $query = [], string $resource = 'products'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource]);
}

/**
 * @param  array<string, mixed>  $query
 */
function publishingCreateForm(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => 'products']);
}

it('starts a new record as published for an editor and as a draft for a creator', function () {
    actingAsPublisher();
    Carbon::setTestNow('2026-12-10 10:00:00');

    publishingCreateForm()
        ->assertSet('publication.status', 'published')
        ->assertSet('publication.published_at', '')
        ->assertSeeHtml('data-test="publication-card"')
        ->assertSeeHtml('x-text="saveLabel()"')
        // The sticky bar's Save carries the header's label.
        ->assertSeeHtmlInOrder(['data-test="save-bar"', 'data-test="save-bar-button"', 'x-text="saveLabel() ||'])
        ->set('data.name', 'Drill')
        ->set('data.slug', 'drill')
        ->call('save')
        ->assertHasNoErrors();

    $drill = Product::query()->where('slug', 'drill')->sole();
    expect($drill->status)->toBe(EntryStatus::Published)
        ->and($drill->published_at?->toDateTimeString())->toBe('2026-12-10 10:00:00')
        ->and($drill->state())->toBe(EntryState::Published);

    // A new translation starts as a draft, without a date.
    publishingCreateForm(['from' => (string) $drill->id, 'locale' => 'uk'])
        ->assertSet('publication.status', 'draft')
        ->assertSet('publication.published_at', '');

    $creator = actingAsPublisher(['view', 'create']);

    publishingCreateForm()
        ->assertSet('publication.status', 'draft')
        ->assertSeeHtml('data-test="status-locked"')
        ->set('data.name', 'Saw')
        ->set('data.slug', 'saw')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->where('slug', 'saw')->sole()->state())->toBe(EntryState::Draft);

    // A forged status is refused, and nothing is stored.
    publishingCreateForm()
        ->set('data.name', 'Plane')
        ->set('data.slug', 'plane')
        ->set('publication.status', 'published')
        ->call('save')
        ->assertHasErrors('publication.status');

    expect(Product::query()->where('slug', 'plane')->exists())->toBeFalse();

    expect(fn () => app(SaveRecord::class)->handle($creator, new ProductResource, null, ['name' => 'Rasp', 'slug' => 'rasp'], publication: ['status' => 'published', 'published_at' => null]))
        ->toThrow(ValidationException::class);
});

it('schedules with a future date', function () {
    actingAsPublisher();
    config(['hata.panel.timezone' => 'Europe/Kyiv']);
    Carbon::setTestNow('2026-12-10 10:00:00');
    $drill = publishingProduct('Drill');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $drill->id])
        ->assertSet('publication.status', 'draft')
        ->set('publication.status', 'published')
        ->set('publication.published_at', '2026-12-20T09:30')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('record-saved', fn (string $name, array $params): bool => ($params['state'] ?? null) === 'scheduled');

    $drill->refresh();
    // 09:30 in Kyiv is 07:30 UTC.
    expect($drill->state())->toBe(EntryState::Scheduled)
        ->and($drill->published_at?->toDateTimeString())->toBe('2026-12-20 07:30:00');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $drill->id])
        ->assertSet('publication.published_at', '2026-12-20T09:30')
        ->assertSeeHtml('data-test="record-state-scheduled"');
});

it('publishes from the list and dates it now', function () {
    actingAsPublisher();
    Carbon::setTestNow('2026-12-10 10:00:00');
    $draft = publishingProduct('Drill');
    $scheduled = publishingProduct('Saw', ['status' => EntryStatus::Published, 'published_at' => now()->addWeek()]);
    $published = publishingProduct('Plane', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()]);

    publishingList()
        ->assertSeeHtml('data-test="row-action-publish-'.$draft->id.'"')
        ->assertDontSeeHtml('data-test="row-action-unpublish-'.$draft->id.'"')
        ->assertSeeHtml('data-test="row-action-publish-'.$scheduled->id.'"')
        ->assertSeeHtml('data-test="row-action-unpublish-'.$scheduled->id.'"')
        ->assertDontSeeHtml('data-test="row-action-publish-'.$published->id.'"')
        ->assertSeeHtml('data-test="row-action-unpublish-'.$published->id.'"')
        ->assertSeeHtml('data-test="record-state-'.$draft->id.'" data-state="draft"')
        ->callAction('publish', record: $draft->id)
        ->assertSeeHtml('data-test="record-state-'.$draft->id.'" data-state="published"')
        ->callAction('publish', record: $scheduled->id);

    expect($draft->fresh()?->state())->toBe(EntryState::Published)
        ->and($draft->fresh()?->published_at?->toDateTimeString())->toBe('2026-12-10 10:00:00')
        ->and($scheduled->fresh()?->published_at?->toDateTimeString())->toBe('2026-12-10 10:00:00');
});

it('unpublishes in bulk', function () {
    actingAsPublisher();
    $one = publishingProduct('Drill', ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]);
    $two = publishingProduct('Saw', ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]);
    $kept = publishingProduct('Plane', ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]);

    publishingList()
        ->assertSeeHtml('data-test="bulk-action-publish"')
        ->assertSeeHtml('data-test="bulk-action-unpublish"')
        ->set('selected', [(string) $one->id, (string) $two->id])
        ->mountAction('unpublish', placement: 'bulk');

    expect($one->fresh()?->state())->toBe(EntryState::Draft)
        ->and($one->fresh()?->published_at)->not->toBeNull()
        ->and($two->fresh()?->state())->toBe(EntryState::Draft)
        ->and($kept->fresh()?->state())->toBe(EntryState::Published);

    publishingList()
        ->set('selected', [(string) $one->id, (string) $two->id])
        ->mountAction('publish', placement: 'bulk');

    expect($one->fresh()?->state())->toBe(EntryState::Published);
});

it('counts the tabs in one query', function () {
    actingAsPublisher();
    publishingProduct('Drill');
    publishingProduct('Saw', ['status' => EntryStatus::Published, 'published_at' => now()->addWeek()]);
    publishingProduct('Plane', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()]);
    publishingProduct('Rasp', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()]);
    publishingProduct('Рубанок', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()], 'uk');
    publishingProduct('Gone', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()])->delete();

    $list = publishingList();
    $page = $list->instance();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $counts = $page->counts();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($counts)->toBe(['all' => 5, 'published' => 3, 'drafts' => 1, 'scheduled' => 1, 'trash' => 1])
        ->and($queries)->toBe(1);

    $list->assertSeeHtml('data-test="tab-all"')
        ->assertSeeHtml('data-test="tab-scheduled"')
        ->assertSeeHtml('data-test="tab-trash"');

    // The language filter narrows the counts, the search does not.
    expect(publishingList(['filter' => ['locale' => 'uk'], 'q' => 'nothing'])->instance()->counts())
        ->toBe(['all' => 1, 'published' => 1, 'drafts' => 0, 'scheduled' => 0, 'trash' => 0]);
});

it('filters by tab', function () {
    actingAsPublisher();
    $draft = publishingProduct('Drill');
    $scheduled = publishingProduct('Saw', ['status' => EntryStatus::Published, 'published_at' => now()->addWeek()]);
    $published = publishingProduct('Plane', ['status' => EntryStatus::Published, 'published_at' => now()->subWeek()]);

    publishingList(['tab' => 'drafts'])
        ->assertSet('activeTab', 'drafts')
        ->assertSeeHtml('data-test="list-row-'.$draft->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$scheduled->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$published->id.'"')
        ->set('activeTab', 'scheduled')
        ->assertSeeHtml('data-test="list-row-'.$scheduled->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$draft->id.'"')
        ->set('activeTab', 'published')
        ->assertSeeHtml('data-test="list-row-'.$published->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$scheduled->id.'"');

    // A row action reaches only the tab's records.
    publishingList(['tab' => 'drafts'])->callAction('unpublish', record: $published->id)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    expect($published->fresh()?->state())->toBe(EntryState::Published);

    // An unknown tab is All; the trash is a tab of a resource with one.
    publishingList(['tab' => 'nonsense'])->assertSet('activeTab', 'all')->assertSeeHtml('data-test="list-row-'.$published->id.'"');
    publishingList()->set('activeTab', 'trash')->assertSet('activeTab', 'trash');
});

it('refuses publishing without edit', function () {
    $user = actingAsPublisher(['view', 'create', 'delete']);
    $draft = publishingProduct('Drill');

    publishingList()
        ->assertDontSeeHtml('data-test="row-action-publish-'.$draft->id.'"')
        ->assertDontSeeHtml('data-test="bulk-action-publish"')
        ->callAction('publish', record: $draft->id)
        ->assertForbidden();

    publishingList()->set('selected', [(string) $draft->id])->callAction('publish', placement: 'bulk')->assertForbidden();

    expect(fn () => app(SetRecordStatus::class)->handle($user, new ProductResource, $draft, EntryStatus::Published))
        ->toThrow(AuthorizationException::class)
        ->and($draft->fresh()?->state())->toBe(EntryState::Draft);
});

it('shows no tabs or status for a resource without publishing', function () {
    actingAsPublisher(key: 'product-categories');
    $category = ProductCategory::query()->create(['name' => 'Tools', 'locale' => 'en']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $list = publishingList(resource: 'product-categories');
    $sql = implode("\n", array_column(DB::getQueryLog(), 'query'));
    DB::disableQueryLog();

    $list->assertSeeHtml('data-test="list-row-'.$category->id.'"')
        ->assertDontSeeHtml('data-test="tab-all"')
        ->assertDontSeeHtml('data-test="record-state-')
        ->assertDontSeeHtml('data-test="row-action-publish-')
        ->assertDontSeeHtml('data-test="bulk-action-publish"')
        // one tab, no tab bar: nothing is set, the tab opens all the records
        ->assertSet('activeTab', '');

    expect($sql)->not->toContain('published_at')
        ->and($list->instance()->counts())->toBe([]);

    expect(publishingList(['tab' => 'drafts'], 'product-categories')->assertSeeHtml('data-test="list-row-'.$category->id.'"')->instance()->openTabKey())->toBe('all');

    Livewire::test('hata::admin.resources.create', ['resource' => 'product-categories'])
        ->assertDontSeeHtml('data-test="publication-card"')
        ->assertDontSeeHtml('x-text="saveLabel()"');
});
