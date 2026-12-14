<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Enums\EntryStatus;
use Hata\Models\ResourceRedirect;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\MakerResource;

afterEach(function () {
    CatalogSectionResource::$savingUsing = null;
    DealerResource::$placement = 'title';
});

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
    seedRolesAndPermissions();
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);
    app(Resources::class)->register(new DealerResource);
});

function addressEditor(): User
{
    $user = User::factory()->withPermissions([
        'admin.access',
        'catalog-sections.view', 'catalog-sections.create', 'catalog-sections.edit',
        'catalog-items.view', 'catalog-items.create', 'catalog-items.edit',
        'dealers.view', 'dealers.create', 'dealers.edit',
        'makers.view', 'makers.create', 'makers.edit',
    ])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * A published section at `$slug` under `$parent`, in `$locale`.
 */
function addressSection(string $slug, ?CatalogSection $parent = null, string $locale = 'en'): CatalogSection
{
    return CatalogSection::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'parent_id' => $parent?->id,
        'locale' => $locale,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
    ]);
}

/**
 * @param  array<string, mixed>  $query
 */
function addressCreateForm(string $resource, array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => $resource]);
}

function addressEditForm(string $resource, int $id): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $resource, 'record' => $id]);
}

it('shows the Address card for a resource with public pages, and not for one without', function () {
    addressEditor();

    addressCreateForm('catalog-sections')->assertSeeHtml('data-test="resource-address"');
    addressCreateForm('makers')->assertDontSeeHtml('data-test="resource-address"');
});

it('draws the address as a field right under the title in the main column, not in the side column', function () {
    addressEditor();
    $pumps = addressSection('pumps');

    foreach ([addressCreateForm('catalog-sections')->html(), addressEditForm('catalog-sections', $pumps->id)->html()] as $html) {
        $title = strpos($html, 'data-test="field-name"');
        $address = strpos($html, 'data-test="resource-address"');
        $next = strpos($html, 'data-test="field-', $title + 1);

        expect($title)->toBeInt()
            ->and($address)->toBeGreaterThan($title)
            ->and($address)->toBeLessThan($next)
            ->and($address)->toBeLessThan(strpos($html, 'data-test="form-side"'))
            ->and(substr_count($html, 'data-test="resource-slug"'))->toBe(1);
    }
});

it('draws the Address card in the side column for a resource that puts it aside', function () {
    addressEditor();
    DealerResource::$placement = 'aside';

    $html = addressCreateForm('dealers')->html();

    expect(strpos($html, 'data-test="resource-address"'))->toBeGreaterThan(strpos($html, 'data-test="form-side"'))
        ->and($html)->toContain(__('hata::resources.form.address.slug'))
        ->and(substr_count($html, 'data-test="resource-slug"'))->toBe(1);

    DealerResource::$placement = 'title';
    $html = addressCreateForm('dealers')->html();

    // with nothing else in the side column the form has none
    expect($html)->not->toContain('data-test="form-side"')
        ->and(strpos($html, 'data-test="resource-address"'))->toBeGreaterThan(strpos($html, 'data-test="field-name"'));
});

it('shows the full address as a link for a saved record, with the header\'s View on site as the one button', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    $deep = addressSection('deep', $pumps);

    addressEditForm('catalog-sections', $deep->id)
        ->assertSet('address.slug', 'deep')
        ->assertSeeHtml('data-test="resource-address-url"')
        ->assertSee('/catalog/pumps/deep')
        ->assertSeeHtml('target="_blank"')
        ->assertSeeHtml('rel="noopener"')
        ->assertDontSeeHtml('data-test="open-on-site"');

    // A new record has no address to open yet; its prefix is shown before the slug.
    addressCreateForm('catalog-sections')
        ->assertSee('/catalog/')
        ->assertDontSeeHtml('data-test="resource-address-url"');

    // In Ukrainian: the language's prefix and the base in that language.
    addressCreateForm('catalog-sections', ['locale' => 'uk'])->assertSeeHtml('>/ua/kataloh/</bdi>');
});

it('lets a new record\'s slug follow its title field on every resource with an address, and on no other', function () {
    addressEditor();

    expect(addressCreateForm('catalog-sections')->html())->toContain('followSlug($state)');

    $name = collect(ResourceForm::for(new MakerResource)->fields())->firstWhere('name', 'name');
    expect($name->afterStateUpdatedJs)->toBeNull();
});

it('saves an empty slug as the slug of the title', function () {
    addressEditor();

    addressCreateForm('catalog-sections')
        ->set('data.name', 'Насоси для води')
        ->set('data.position', '0')
        ->set('address.slug', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(CatalogSection::query()->sole()->only(['slug', 'path']))->toBe(['slug' => 'nasosi-dlia-vodi', 'path' => 'nasosi-dlia-vodi']);
});

it('refuses a slug that is not in the slug format', function () {
    addressEditor();

    addressCreateForm('catalog-sections')
        ->set('data.name', 'Pumps')
        ->set('address.slug', 'Bad Slug')
        ->call('save')
        ->assertHasErrors(['address.slug' => [__('hata::resources.form.slug.format')]]);

    expect(CatalogSection::query()->count())->toBe(0);
});

it('refuses an item slug that gives a path a section holds, instead of a silent suffix', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    addressSection('a', $pumps);

    addressCreateForm('catalog-items')
        ->set('data.name', 'A')
        ->set('data.section_id', (string) $pumps->id)
        ->set('address.slug', 'a')
        ->call('save')
        ->assertHasErrors(['address.slug' => [__('hata::resources.form.slug.taken')]]);

    expect(CatalogItem::query()->count())->toBe(0);
});

it('refuses a reserved slug at the base', function () {
    addressEditor();

    addressCreateForm('catalog-sections')
        ->set('data.name', 'Admin')
        ->set('address.slug', 'admin')
        ->call('save')
        ->assertHasErrors(['address.slug' => [__('hata::resources.form.slug.reserved')]]);

    // Below a section the same slug is free: only the base's first level is reserved.
    $pumps = addressSection('pumps');

    addressCreateForm('catalog-sections')
        ->set('data.name', 'Admin')
        ->set('data.position', '0')
        ->set('data.parent_id', (string) $pumps->id)
        ->set('address.slug', 'admin')
        ->call('save')
        ->assertHasNoErrors();
});

it('starts a copy of a translation with the slug its title gives, following the title', function () {
    addressEditor();
    $pumps = addressSection('pumps');

    addressCreateForm('catalog-sections', ['from' => (string) $pumps->id, 'locale' => 'uk', 'copy' => '1'])
        ->assertSet('data.name', 'Pumps')
        ->assertSet('address.slug', 'pumps')
        ->assertSet('address.follows', true)
        ->set('data.name', 'Насоси')
        ->call('save')
        ->assertHasNoErrors();

    expect(CatalogSection::query()->where('locale', 'uk')->sole()->slug)->toBe('nasosi');
});

it('moves the record when its slug is renamed in the form, the old address answering 301', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    $deep = addressSection('deep', $pumps);

    addressEditForm('catalog-sections', $pumps->id)
        ->set('address.slug', 'water-pumps')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('address.slug', 'water-pumps');

    expect($deep->fresh()?->path)->toBe('water-pumps/deep');

    $this->get('/catalog/pumps')->assertMovedPermanently()->assertRedirect('/catalog/water-pumps');
    $this->get('/catalog/pumps/deep')->assertMovedPermanently()->assertRedirect('/catalog/water-pumps/deep');
});

it('saves a flat resource without translations through its Address card', function () {
    addressEditor();

    addressCreateForm('dealers')
        ->set('data.name', 'Acme')
        ->set('address.slug', 'acme-north')
        ->call('save')
        ->assertHasNoErrors();

    $this->get('/dealers/acme-north')->assertOk();
});

it('refuses a parent in another language when one is chosen, on the parent field', function () {
    $pumps = addressSection('pumps');
    $ukPumps = addressSection('nasosi', locale: 'uk');
    $deep = addressSection('deep', $pumps);
    // The form's select offers only the record's language; the lock refuses another one's whoever chose it.
    $deep->parent_id = $ukPumps->id;

    expect(fn () => app(ResourcePaths::class)->lockForSave(app(Resources::class)->get('catalog-sections'), $deep))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['parent_id' => [__('hata::resources.form.address.parent_language')]]);
        });
});

it('keeps a record saveable whose stored parent is in another language while the form keeps it', function () {
    $user = addressEditor();
    $ukPumps = addressSection('nasosi', locale: 'uk');
    // A plain save may file a record under another language's parent.
    $deep = addressSection('deep', $ukPumps);

    app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-sections'), $deep, ['name' => 'Deep again', 'parent_id' => (string) $ukPumps->id], address: ['slug' => 'deep']);

    expect($deep->fresh()?->name)->toBe('Deep again');
});

it('shows a refused change of language on the language card of the form', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    addressSection('deep', $pumps);
    // A saved record keeps its language in the form; a site's hook may still change it.
    CatalogSectionResource::$savingUsing = fn (Model $record) => $record->setAttribute('locale', 'uk');

    addressEditForm('catalog-sections', $pumps->id)
        ->call('save')
        ->assertHasErrors('locale')
        ->assertSeeHtml('data-test="translations-card"')
        ->assertSee(__('hata::resources.form.address.locale_has_children'));

    expect($pumps->fresh()?->locale)->toBe('en');
});

it('refuses a rename that would give a record below a path over 255 characters', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    $long = addressSection(str_repeat('a', 240), $pumps);

    expect($long->path)->toHaveLength(246);

    addressEditForm('catalog-sections', $pumps->id)
        ->set('address.slug', 'pumps-for-water-and-oil')
        ->call('save')
        ->assertHasErrors(['address.slug' => [__('hata::resources.form.slug.descendants_too_long', ['max' => 255])]]);

    expect($pumps->fresh()?->path)->toBe('pumps')
        ->and($long->fresh()?->path)->toBe('pumps/'.str_repeat('a', 240))
        ->and(ResourceRedirect::query()->count())->toBe(0);

    // A rename that fits goes through, and the record below moves with it.
    addressEditForm('catalog-sections', $pumps->id)
        ->set('address.slug', 'pump')
        ->call('save')
        ->assertHasNoErrors();

    expect($long->fresh()?->path)->toBe('pump/'.str_repeat('a', 240));
});

it('gives the parent select the paths of its choices, for the prefix to follow it in the browser', function () {
    addressEditor();
    $pumps = addressSection('pumps');
    $deep = addressSection('deep', $pumps);
    addressSection('other');

    $page = addressEditForm('catalog-sections', $deep->id)
        ->assertSeeHtml('data-address-parent="parent_id"')
        ->assertSeeHtml('data-path="pumps"')
        ->assertSeeHtml('x-text="addressPrefix()"');

    expect($page->instance()->addressCard)->toMatchArray([
        'root' => '/catalog/',
        'parents' => ['parent_id'],
        'known' => ['parent_id' => [(string) $pumps->id => 'pumps']],
    ]);

    expect(collect($page->instance()->searchRelated('parent', 'oth'))->firstWhere('label', 'Other'))
        ->toMatchArray(['path' => 'other']);

    // An item's section files it on the public site too.
    addressCreateForm('catalog-items')->assertSeeHtml('data-address-parent="section_id"');
});

it('refuses a change of language while records are filed under the record', function () {
    $pumps = addressSection('pumps');
    addressSection('deep', $pumps);

    expect(fn () => $pumps->forceFill(['locale' => 'uk'])->save())
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['locale' => [__('hata::resources.form.address.locale_has_children')]]);
        });

    expect($pumps->fresh()?->locale)->toBe('en');

    // Without children the language may change.
    $lonely = addressSection('lonely');
    $lonely->forceFill(['locale' => 'uk'])->save();

    expect($lonely->fresh()?->locale)->toBe('uk');
});

it('compares the filed-under-itself check within one language only', function () {
    // An English section `pumps` and a Ukrainian one at `pumps/x`, whose path starts with the English one's.
    $pumps = addressSection('pumps');
    $ukPumps = addressSection('pumps', locale: 'uk');
    $ukX = addressSection('x', $ukPumps, 'uk');

    $pumps->forceFill(['parent_id' => $ukX->id])->save();

    expect($pumps->fresh()?->path)->toBe('pumps/x/pumps');
});

it('refuses, under the lock, a parent that the record itself is above', function () {
    $user = addressEditor();
    $pumps = addressSection('pumps');
    $deep = addressSection('deep', $pumps);

    expect(fn () => app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-sections'), $pumps, ['name' => 'Pumps', 'parent_id' => (string) $deep->id], address: ['slug' => 'pumps']))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['data.parent_id' => [__('hata::resources.form.address.parent_below')]]);
        });

    expect($pumps->fresh()?->path)->toBe('pumps');
});

it('builds the path from the parent row read under the lock, not the loaded one', function () {
    $user = addressEditor();
    $other = addressSection('other');
    $pumps = addressSection('pumps');
    $item = CatalogItem::create(['name' => 'Blue', 'slug' => 'blue', 'section_id' => $other->id, 'locale' => 'en']);

    // The item is moved to a section that another request renamed after this one loaded it.
    $stale = CatalogSection::query()->findOrFail($pumps->id);
    DB::table('fixture_catalog_sections')->where('id', $pumps->id)->update(['slug' => 'water', 'path' => 'water']);
    $item->section_id = $pumps->id;
    $item->setRelation('section', $stale);

    app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-items'), $item, ['name' => 'Blue', 'section_id' => (string) $pumps->id], address: ['slug' => 'blue']);

    expect($item->fresh()?->path)->toBe('water/blue');
});

it('refuses a save of a record whose path another save changed meanwhile', function () {
    $user = addressEditor();
    $pumps = addressSection('pumps');
    $loaded = CatalogSection::query()->findOrFail($pumps->id);
    DB::table('fixture_catalog_sections')->where('id', $pumps->id)->update(['path' => 'moved']);

    expect(fn () => app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-sections'), $loaded, ['name' => 'Pumps'], address: ['slug' => 'pumps']))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toHaveKey('address.slug');
        });

    expect(ResourceRedirect::query()->count())->toBe(0);
});

/**
 * Inserts a row holding `$path` straight into the table once, from the model's `saving` event: after the save's checks
 * (the lock, `ResourceSlug`, the trait's suffix), before its write, as another save would in a race.
 */
function addressRaceAt(string $model, string $table, string $path, array $row = []): void
{
    $done = false;

    $model::saving(function () use (&$done, $table, $path, $row): void {
        if ($done) {
            return;
        }

        $done = true;
        DB::table($table)->insert(['name' => 'Taken', 'slug' => $path, 'path' => $path, 'created_at' => now(), 'updated_at' => now(), ...$row]);
    });
}

it('turns a path another save took after the checks into the "taken" error, through the unique index', function () {
    $user = addressEditor();
    addressRaceAt(CatalogSection::class, 'fixture_catalog_sections', 'pumps', ['locale' => 'en', 'translation_group' => (string) Str::ulid()]);

    expect(fn () => app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-sections'), null, ['name' => 'Pumps', 'position' => '0'], address: ['slug' => 'pumps']))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['address.slug' => [__('hata::resources.form.slug.taken')]]);
        });

    expect(CatalogSection::query()->withTrashed()->count())->toBe(0);
});

it('turns a rename into a path another save took into the "taken" error on a resource without translations', function () {
    $user = addressEditor();
    $dealer = Dealer::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    addressRaceAt(Dealer::class, 'fixture_dealers', 'north');

    expect(fn () => app(SaveRecord::class)->handle($user, app(Resources::class)->get('dealers'), $dealer, ['name' => 'Acme'], address: ['slug' => 'north']))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['address.slug' => [__('hata::resources.form.slug.taken')]]);
        });

    expect(Dealer::query()->pluck('path')->all())->toBe(['acme']);
});

it('draws the card of a saved record without a query, and reads nothing for a resource without public pages', function () {
    addressEditor();
    $deep = addressSection('deep', addressSection('pumps'));
    $page = addressEditForm('catalog-sections', $deep->id)->instance();
    unset($page->addressCard);

    DB::enableQueryLog();
    $card = $page->addressCard;

    expect(DB::getQueryLog())->toBe([])
        ->and($card['prefix'] ?? null)->toBe('/catalog/pumps/')
        ->and($card['url'] ?? null)->toEndWith('/catalog/pumps/deep');

    $maker = addressCreateForm('makers')->instance();
    unset($maker->addressCard);
    DB::flushQueryLog();

    expect($maker->addressCard)->toBeNull()
        ->and(DB::getQueryLog())->toBe([]);
});

/**
 * The locking selects a save ran (`SaveLock::rows()`: ordered by the key), in order, as [table, sql, bindings].
 *
 * @param  list<array{query: string, bindings: array<int, mixed>}>  $log
 * @return list<array{string, string, array<int, mixed>}>
 */
function addressLocks(array $log): array
{
    $locks = [];

    foreach ($log as $entry) {
        $sql = strtolower($entry['query']);

        if (str_starts_with($sql, 'select') && preg_match('/order by [`"]?(fixture_catalog_\w+)[`"]?\.[`"]?id[`"]?/', $sql, $match) === 1) {
            $locks[] = [$match[1], $sql, $entry['bindings']];
        }
    }

    return $locks;
}

it('locks the rows of a save in one key-ordered statement per table: the group, the record and its tree parent together', function () {
    $user = addressEditor();
    $pumps = addressSection('pumps');
    $deep = addressSection('deep', $pumps);
    $ukDeep = CatalogSection::create(['name' => 'Glyboko', 'slug' => 'glyboko', 'locale' => 'uk', 'translation_group' => $deep->translation_group]);

    DB::enableQueryLog();
    // `position` is shared: the save writes it to the Ukrainian record too, so the group's rows are locked.
    app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-sections'), $deep, ['name' => 'Deep', 'parent_id' => (string) $pumps->id, 'position' => '3'], address: ['slug' => 'deep']);
    $locks = addressLocks(DB::getQueryLog());

    expect($locks)->toHaveCount(1)
        ->and($locks[0][0])->toBe('fixture_catalog_sections')
        ->and($locks[0][1])->toContain('translation_group')
        ->and($locks[0][2])->toContain($deep->id, $pumps->id, $deep->translation_group);

    if (DB::getDriverName() !== 'sqlite') {
        expect($locks[0][1])->toContain('for update');
    }

    expect($ukDeep->fresh()?->position)->toBe(3);
});

it('locks an under() parent\'s table before the record\'s', function () {
    $user = addressEditor();
    $pumps = addressSection('pumps');
    $item = CatalogItem::create(['name' => 'Blue', 'slug' => 'blue', 'section_id' => $pumps->id, 'locale' => 'en']);

    DB::enableQueryLog();
    app(SaveRecord::class)->handle($user, app(Resources::class)->get('catalog-items'), $item, ['name' => 'Blue', 'section_id' => (string) $pumps->id], address: ['slug' => 'blue']);
    $locks = addressLocks(DB::getQueryLog());

    expect(array_column($locks, 0))->toBe(['fixture_catalog_sections', 'fixture_catalog_items'])
        ->and($locks[0][2])->toBe([$pumps->id])
        ->and($locks[1][2])->toBe([$item->id]);
});
