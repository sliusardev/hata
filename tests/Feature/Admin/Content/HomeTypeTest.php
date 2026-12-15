<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Content\Types\HomeType;
use Hata\Content\Types\PagesType;
use Hata\Exceptions\ProtectedActionException;
use Hata\Livewire\Admin\Settings\ContentTypesSettingsPage;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\ProductsType;

/**
 * The home page's type (`hata.content.home`): one record per content language in one group, edited from its menu
 * item, whose list address opens the form; view and edit permissions only; never deleted.
 */
beforeEach(function () {
    $this->useHomeType();
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

function homeEditor(): User
{
    return User::factory()->withRole('editor')->create();
}

/**
 * @param  array<string, string>  $query
 */
function homeCreateForm(array $query): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => HomeType::KEY]);
}

function savedHome(string $locale, string $title, array $query = []): Entry
{
    homeCreateForm(['locale' => $locale, ...$query])->set('data.title', $title)->call('save')->assertHasNoErrors();

    return Entry::query()->ofType(HomeType::KEY)->where('locale', $locale)->sole();
}

it('is registered from the config, after the types, with the home icon and no address', function () {
    $types = app(ContentTypes::class);
    $home = $types->home();

    expect($home)->toBeInstanceOf(HomeType::class)
        ->and(array_key_last($types->all()))->toBe('home')
        ->and($home->navigationIcon())->toBe('home')
        ->and($home->routable())->toBeFalse()
        ->and($home->publicAddress())->toBeNull()
        ->and($home->hasTemplates())->toBeTrue()
        ->and(array_map(fn ($type) => $type->key(), $types->routable()))->not->toContain('home')
        ->and(array_map(fn ($type) => $type->key(), $types->registeredRoutable()))->not->toContain('home');
});

it('is the first item of the content group, for those who may view it', function () {
    $items = app(AdminMenu::class)->for(homeEditor())['content']['items'];

    expect($items[0]->key)->toBe('content.home')
        ->and($items[0]->label)->toBe(__('hata::content.types.home.plural'))
        ->and($items[0]->icon)->toBe('home')
        ->and($items[0]->url())->toBe(route('admin.content.index', ['resource' => 'home'], false));

    $pagesOnly = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();

    expect(collect(app(AdminMenu::class)->for($pagesOnly)['content']['items'])->pluck('key')->all())->not->toContain('content.home');
});

it('registers only view and edit, which the role matrix lists and the sync writes', function () {
    expect(app(PermissionRegistry::class)->groups()['home'])->toBe(['home.view', 'home.edit']);

    Permission::query()->delete();
    Artisan::call('hata:permissions-sync');

    expect(Permission::query()->where('name', 'like', 'home.%')->orderBy('name')->pluck('name')->all())->toBe(['home.edit', 'home.view']);

    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::test('hata::admin.resources.create', ['resource' => 'roles'])
        ->assertSee(__('hata::permissions.items.home.view'))
        ->assertSee(__('hata::permissions.items.home.edit'))
        ->assertDontSeeHtml('home.create')
        ->assertDontSeeHtml('home.delete');
});

it('maps create to edit and never allows delete, for a super-admin neither', function () {
    $home = app(ContentTypes::class)->home();
    $editor = homeEditor();
    $viewer = User::factory()->withPermissions(['admin.access', 'home.view'])->create();
    $superAdmin = User::factory()->withRole('super-admin')->create();

    expect($home->allows('create', $editor))->toBeTrue()
        ->and($home->allows('create', $viewer))->toBeFalse()
        ->and($home->allows('view', $viewer))->toBeTrue()
        ->and($home->allows('delete', $editor))->toBeFalse()
        ->and($home->allows('delete', $superAdmin))->toBeFalse()
        ->and($home->allows('forceDelete', $superAdmin))->toBeFalse();
});

it('opens the create form of the default language from the list address, writing nothing', function () {
    $this->actingAs(homeEditor());

    $this->get(route('admin.content.index', ['resource' => 'home']))
        ->assertRedirect(route('admin.content.create', ['resource' => 'home', 'locale' => 'en']));

    $this->get(route('admin.content.create', ['resource' => 'home', 'locale' => 'en']))
        ->assertOk()
        ->assertDontSeeHtml('data-test="back-to-list"')
        ->assertDontSeeHtml('wire:model="address.slug"')
        ->assertDontSeeHtml('data.parent_id');

    expect(Entry::query()->count())->toBe(0)->and(EntryGroup::query()->count())->toBe(0);
});

it('opens the language\'s record, else a translation of the group in that language', function () {
    $this->actingAs(homeEditor());
    $en = savedHome('en', 'Welcome');

    $this->get(route('admin.content.index', ['resource' => 'home']))
        ->assertRedirect(route('admin.content.edit', ['resource' => 'home', 'record' => $en->id]));

    $this->get(route('admin.content.index', ['resource' => 'home', 'locale' => 'uk']))
        ->assertRedirect(route('admin.content.create', ['resource' => 'home', 'locale' => 'uk', 'from' => $en->id]));

    // a language that is not switched on falls back to the default one
    $this->get(route('admin.content.index', ['resource' => 'home', 'locale' => 'fr']))
        ->assertRedirect(route('admin.content.edit', ['resource' => 'home', 'record' => $en->id]));

    expect(Entry::query()->count())->toBe(1);
});

it('stays on its edit page after a save, without a back link', function () {
    $this->actingAs(homeEditor());
    $en = savedHome('en', 'Welcome');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $en->id])
        ->set('data.title', 'Hello')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDontSeeHtml('data-test="back-to-list"')
        ->assertSee(__('hata::content.types.home.plural'));

    expect($en->fresh()->title)->toBe('Hello');
});

it('offers View on site to the home address in the record\'s language while it is public', function () {
    $this->actingAs(homeEditor());
    $en = savedHome('en', 'Welcome');
    $uk = savedHome('uk', 'Вітаємо', ['from' => (string) $en->id]);
    $uk->update(['status' => 'published', 'published_at' => now()->subMinute()]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $uk->id])
        ->assertSeeHtml('data-test="view-record"')
        ->assertSeeHtml('href="'.url('/uk').'"');

    $uk->update(['status' => 'draft']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $uk->id])
        ->assertDontSeeHtml('data-test="view-record"');
});

it('joins a new language\'s record to the group, from the language card or without it', function () {
    $this->actingAs(homeEditor());
    $en = savedHome('en', 'Welcome');
    $uk = savedHome('uk', 'Вітаємо', ['from' => (string) $en->id]);

    expect($uk->entry_group_id)->toBe($en->entry_group_id);

    // a create page opened without `from` joins it too
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'pl', 'active' => true]],
    ]);
    $pl = savedHome('pl', 'Witamy');

    expect($pl->entry_group_id)->toBe($en->entry_group_id)
        ->and(EntryGroup::query()->where('type', 'home')->count())->toBe(1);
});

it('refuses a second home in a language that has one', function () {
    $this->actingAs(homeEditor());
    savedHome('en', 'Welcome');

    homeCreateForm(['locale' => 'en'])->set('data.title', 'Another')->call('save')->assertHasErrors(['locale']);

    expect(fn () => saveEntry(homeEditor(), 'home', 'en', ['title' => 'Again']))
        ->toThrow(ValidationException::class, __('hata::content.form.home_exists'))
        ->and(Entry::query()->ofType('home')->count())->toBe(1);
});

it('offers no delete on the form, and every delete is refused', function () {
    $superAdmin = User::factory()->withRole('super-admin')->create();
    $this->actingAs($superAdmin);
    $en = savedHome('en', 'Welcome');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $en->id])
        ->assertSet('canDelete', false)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->call('confirmDelete')
        ->assertForbidden();

    $home = app(Resources::class)->find('home');

    expect(fn () => app(DeleteRecord::class)->handle($superAdmin, $home, $en))->toThrow(AuthorizationException::class)
        ->and($home->deletionDenial($en, $superAdmin))->toBe(__('hata::content.form.home_undeletable'))
        ->and($en->fresh()->trashed())->toBeFalse();
});

it('has no switch in Site settings → Content types', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $rows = Livewire::test(ContentTypesSettingsPage::class)->instance()->contentTypeRows;

    expect(array_map(fn (array $row): string => $row['type']->key(), $rows))->toBe(['pages']);
});

it('refuses the key home for a site\'s own type', function () {
    $type = new class extends ProductsType
    {
        public function key(): string
        {
            return 'home';
        }
    };

    expect(fn () => (new ContentTypes(new PermissionRegistry))->register($type))
        ->toThrow(InvalidArgumentException::class, 'cannot use the key [home]');
});

it('refuses a home config that names another type', function () {
    config(['hata.content.home' => PagesType::class, 'hata.content.types' => []]);
    app()->forgetInstance(ContentTypes::class);
    app()->forgetInstance(PermissionRegistry::class);

    expect(fn () => app(ContentTypes::class))->toThrow(InvalidArgumentException::class, '`hata.content.home` must name');
});

it('has no type, permissions, menu item or admin address with the config null', function () {
    withBootConfig($this, ['hata.content.home' => null], function () {
        $types = app(ContentTypes::class);
        $admin = User::factory()->withRole('super-admin')->create();

        expect($types->home())->toBeNull()
            ->and($types->pattern())->not->toContain('home')
            ->and(app(PermissionRegistry::class)->groups())->not->toHaveKey('home')
            ->and(collect(app(AdminMenu::class)->for($admin)['content']['items'] ?? [])->pluck('key')->all())->not->toContain('content.home');

        $this->actingAs($admin)->get('/admin/content/home')->assertNotFound();
    });
});

it('keeps the homes one group: no unlink, link or language move, in the card or on the server', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'pl', 'active' => true]],
    ]);
    $editor = homeEditor();
    $this->actingAs($editor);
    $en = savedHome('en', 'Welcome');
    $uk = savedHome('uk', 'Вітаємо', ['from' => (string) $en->id]);
    $home = app(Resources::class)->find('home');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $en->id])
        ->assertDontSeeHtml('data-test="unlink-translation"')
        ->assertDontSeeHtml('data-test="translation-unlink-uk"')
        ->assertDontSeeHtml('data-test="record-locale-move"')
        ->call('confirmUnlink', $uk->id)
        ->assertNotFound();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $en->id])
        ->set('locale', 'pl')
        ->assertSet('locale', 'en');

    expect(fn () => app(UnlinkTranslation::class)->handle($editor, $home, $uk))->toThrow(ProtectedActionException::class, __('hata::resources.translations.fixed'))
        ->and(fn () => app(LinkTranslation::class)->handle($editor, $home, $en, $uk))->toThrow(ProtectedActionException::class, __('hata::resources.translations.fixed'))
        ->and(fn () => saveEntry($editor, 'home', 'pl', ['title' => 'Welcome'], record: $en->fresh()))->toThrow(ValidationException::class, __('hata::resources.translations.fixed'))
        ->and($en->fresh()->locale)->toBe('en')
        ->and($uk->fresh()->entry_group_id)->toBe($en->entry_group_id);
});

it('takes the create lock, so two first homes never start two groups', function () {
    $this->actingAs(homeEditor());
    app(ContentTypes::class)->home()->lockWaitSeconds = 0;
    $held = Cache::lock(HomeType::CREATE_LOCK, 30);
    $held->get();

    homeCreateForm(['locale' => 'en'])->set('data.title', 'Welcome')->call('save')->assertHasErrors(['locale' => __('hata::content.form.home_busy')]);

    expect(Entry::query()->count())->toBe(0);

    $held->release();
    savedHome('en', 'Welcome');

    // released when the save's transaction ended
    $again = Cache::lock(HomeType::CREATE_LOCK, 30);

    expect($again->get())->toBeTrue();

    $again->release();
});

it('refuses the list address to a user without the home\'s permissions, before any redirect', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    $this->get(route('admin.content.index', ['resource' => 'home']))->assertForbidden();

    expect(session(Toast::SESSION_KEY))->toBeNull();
});

it('sends a user who may only view to a home that exists, else to the dashboard with a toast', function () {
    $viewer = User::factory()->withPermissions(['admin.access', 'home.view'])->create();
    $this->actingAs($viewer);

    $this->get(route('admin.content.index', ['resource' => 'home']))->assertRedirect(route('admin.dashboard'));

    expect(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::content.form.home_missing'));

    $this->actingAs(homeEditor());
    $en = savedHome('en', 'Welcome');
    $this->actingAs($viewer);

    $this->get(route('admin.content.index', ['resource' => 'home', 'locale' => 'uk']))
        ->assertRedirect(route('admin.content.edit', ['resource' => 'home', 'record' => $en->id]));
});

it('refuses delete, forceDelete and restore of a home entry at the Gate, for a super-admin too', function () {
    $superAdmin = User::factory()->withRole('super-admin')->create();
    $this->actingAs($superAdmin);
    $en = savedHome('en', 'Welcome');
    $page = Entry::factory()->create();

    foreach ([$superAdmin, homeEditor()] as $user) {
        foreach (['delete', 'forceDelete', 'restore'] as $ability) {
            expect(Gate::forUser($user)->allows($ability, $en))->toBeFalse();
        }
    }

    expect(Gate::forUser($superAdmin)->allows('update', $en))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('delete', $page))->toBeTrue();
});
