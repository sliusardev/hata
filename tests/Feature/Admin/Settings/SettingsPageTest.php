<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Models\Setting;
use Hata\Notifications\Notification;
use Hata\Pages\Pages;
use Hata\Pages\SettingsCluster;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\ShopSettingsPage;

class ShopSettingsPageWithUndefinedField extends ShopSettingsPage
{
    public function form(): array
    {
        return [...parent::form(), TextInput::make('shop_undefined')];
    }
}

class ShopSettingsPageWithPlainSecret extends ShopSettingsPage
{
    public function form(): array
    {
        return [Section::make('Payment provider')->schema([TextInput::make('shop_api_token')])];
    }
}

class ShopStoredOnlyPage extends ShopSettingsPage
{
    public function form(): array
    {
        return [TextInput::make('shop_note'), TextInput::make('shop_hidden')->password()];
    }
}

class ShopRefusingPage extends ShopSettingsPage
{
    public array $seen = [];

    protected function beforeSave(array $changed): bool
    {
        $this->seen = array_keys($changed);

        return false;
    }
}

class ShopSettingsModuleProvider extends ServiceProvider
{
    public function boot(): void
    {
        ShopSettingsPage::register();
    }
}

beforeEach(function () {
    ShopSettingsPage::register();
    // the page was added after the routes were registered: give it its route as the booted app would
    Route::get('admin/settings/shop', fn () => '')->name('admin.pages.shop-settings');
    Route::getRoutes()->refreshNameLookups();
    seedRolesAndPermissions();

    $this->shopAdmin = User::factory()->withPermissions(['admin.access', 'shop.settings'])->create();
});

it('is a page of the settings cluster with its own permission and the key without -settings as its slug', function () {
    $entry = app(Pages::class)->find('shop-settings');

    expect($entry?->cluster)->toBeInstanceOf(SettingsCluster::class)
        ->and($entry?->permission)->toBe('shop.settings')
        ->and($entry?->page->slug())->toBe('shop')
        ->and($entry?->path())->toBe('settings/shop');
});

it('opens with the values in effect, a secret left empty', function () {
    config(['shop.currency' => 'EUR', 'shop.token' => 'from-env']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSet('data.shop_currency', 'EUR')
        ->assertSet('data.shop_api_token', '')
        ->assertSet('loaded', ['shop_currency' => 'EUR'])
        ->assertDontSee('from-env');
});

it('stores only the changed keys and reloads the page with a message', function () {
    config(['shop.currency' => 'EUR', 'shop.token' => 'from-env']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->set('data.shop_currency', 'USD')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.shop-settings'));

    expect(Setting::query()->pluck('value', 'key')->all())->toBe(['shop_currency' => 'USD'])
        ->and(config('shop.currency'))->toBe('USD');

    Notification::assertNotified(__('hata::site_settings.messages.saved'));
});

it('stores nothing when nothing changed, with the same message', function () {
    config(['shop.currency' => 'EUR']);
    $before = Setting::count();

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.shop-settings'));

    expect(Setting::count())->toBe($before);

    Notification::assertNotified(__('hata::site_settings.messages.saved'));
});

it('opens with a stored value over config, and a change replaces it', function () {
    config(['shop.currency' => 'EUR']);
    app(SiteSettings::class)->put(['shop_currency' => 'USD']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSet('data.shop_currency', 'USD')
        ->set('data.shop_currency', 'GBP')
        ->call('save');

    expect(Setting::query()->where('key', 'shop_currency')->value('value'))->toBe('GBP');
});

it('an empty secret keeps the stored one, a typed one is stored encrypted', function () {
    config(['shop.currency' => 'EUR']);
    app(SiteSettings::class)->put(['shop_api_token' => 'old-token']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSet('data.shop_api_token', '')
        ->set('data.shop_currency', 'USD')
        ->call('save');

    expect(Crypt::decryptString(Setting::query()->where('key', 'shop_api_token')->value('value')))->toBe('old-token');

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->set('data.shop_api_token', '   ')
        ->call('save')
        ->assertHasNoErrors();

    expect(Crypt::decryptString(Setting::query()->where('key', 'shop_api_token')->value('value')))->toBe('old-token');

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->set('data.shop_api_token', 'new-token')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.shop_api_token', '');

    $stored = Setting::query()->where('key', 'shop_api_token')->value('value');

    expect($stored)->not->toBe('new-token')
        ->and(Crypt::decryptString($stored))->toBe('new-token')
        ->and(config('shop.token'))->toBe('new-token');
});

it('validation errors keep everything unsaved', function () {
    config(['shop.currency' => 'EUR']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->set('data.shop_currency', 'EURO')
        ->set('data.shop_api_token', 'new-token')
        ->call('save')
        ->assertHasErrors(['data.shop_currency'])
        ->assertNoRedirect();

    expect(Setting::query()->whereIn('key', ['shop_currency', 'shop_api_token'])->count())->toBe(0);
});

it('beforeSave() gets the changed keys and can stop the save', function () {
    config(['shop.currency' => 'EUR']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopRefusingPage::class)
        ->set('data.shop_currency', 'USD')
        ->call('save')
        ->assertSet('seen', ['shop_currency'])
        ->assertNoRedirect();

    expect(Setting::query()->where('key', 'shop_currency')->exists())->toBeFalse();
});

it('is 403 without the page permission, and every request checks it again', function () {
    Livewire::actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create())
        ->test(ShopSettingsPage::class)
        ->assertForbidden();

    $saving = Livewire::actingAs($this->shopAdmin)->test(ShopSettingsPage::class)->set('data.shop_currency', 'USD');

    $this->shopAdmin->revokePermissionTo('shop.settings');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->shopAdmin->refresh();

    $saving->call('save')->assertForbidden();

    expect(Setting::query()->where('key', 'shop_currency')->exists())->toBeFalse();
});

it('draws the shared form with its save bar and leave guard', function () {
    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSeeHtml('data-test="page-form-root"')
        ->assertSeeHtml('data-test="save-page"')
        ->assertSeeHtml('data-test="field-shop_currency"');
});

it('a field that is not a defined setting is a mistake: thrown in testing, left out and logged elsewhere', function () {
    config(['shop.currency' => 'EUR']);

    expect(fn () => Livewire::actingAs($this->shopAdmin)->test(ShopSettingsPageWithUndefinedField::class))
        ->toThrow(Exception::class, 'is not a defined site setting');

    app()->detectEnvironment(fn (): string => 'production');
    Log::spy();

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPageWithUndefinedField::class)
        ->assertDontSeeHtml('data-test="field-shop_undefined"')
        ->set('data.shop_undefined', 'injected')
        ->set('data.shop_currency', 'USD')
        ->call('save')
        ->assertHasNoErrors();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'shop_undefined'));

    expect(Setting::query()->pluck('value', 'key')->all())->toBe(['shop_currency' => 'USD']);
});

// thrown while the page mounts (a LogicException, wrapped by the test's view)
it('refuses an encrypted key on a field that is not a password', function () {
    expect(fn () => Livewire::actingAs($this->shopAdmin)->test(ShopSettingsPageWithPlainSecret::class))
        ->toThrow(Exception::class, 'must be a TextInput::password()');
});

it('fills a stored-only key from its stored value and never sends an encrypted one', function () {
    app(SiteSettings::class)->define('shop_note', null)->define('shop_hidden', null, encrypted: true);
    app(SiteSettings::class)->putStoredOnly(['shop_note' => 'plain note', 'shop_hidden' => 'top secret']);

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopStoredOnlyPage::class)
        ->assertSet('data.shop_note', 'plain note')
        ->assertSet('data.shop_hidden', '')
        ->assertDontSee('top secret');
});

it('a module adds its page to the cluster: served under /admin/settings, a tab beside Hata\'s', function () {
    withClusterModules($this, [ShopSettingsModuleProvider::class], function () {
        seedRolesAndPermissions();
        $user = User::factory()->withPermissions(['admin.access', 'settings.edit', 'shop.settings'])->create();

        expect(route('admin.pages.shop-settings', absolute: false))->toBe('/admin/settings/shop')
            ->and(array_map(fn ($entry): string => $entry->key, app(Pages::class)->pagesOf('settings')))->toContain('site-settings', 'access-settings', 'mail-settings', 'shop-settings');

        test()->actingAs($user)->get('/admin/settings/shop')
            ->assertOk()
            ->assertSee('Currency')
            ->assertSee('href="'.route('admin.pages.site-settings').'"', false);

        // only the module's permission: the cluster opens its page, and Hata's tabs are not drawn
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'shop.settings'])->create());
        test()->get('/admin/settings')->assertRedirect('/admin/settings/shop');
    });
});

it('draws Save under its form as a form action, which a module may change and run through the runner', function () {
    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSeeHtml('data-test="save-bar-button"');

    Hata::formActions('pages.shop-settings')->modify('save', fn (Action $action) => $action->label('Store settings'));

    Livewire::actingAs($this->shopAdmin)
        ->test(ShopSettingsPage::class)
        ->assertSee('Store settings')
        ->set('data.shop_currency', 'UAH')
        ->callAction('save');

    expect(app(SiteSettings::class)->value('shop_currency'))->toBe('UAH');
});
