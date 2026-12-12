<?php

use App\Models\User;
use Hata\Models\Setting;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeSettings;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

const SETTINGS_PAGE_MANIFEST = <<<'PHP'
<?php

use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Textarea;

return [
    'name' => 'theme::meta.name',
    'settings' => [
        TextInput::make('phone')->label('theme::settings.phone'),
        ColorPicker::make('accent'),
        Textarea::make('footer_text')->translatable(),
    ],
];
PHP;

const TABBED_SETTINGS_MANIFEST = <<<'PHP'
<?php

use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Textarea;

return [
    'name' => 'Tabbed',
    'settings' => [
        'contacts' => ['label' => 'theme::settings.tabs.contacts', 'icon' => 'phone', 'fields' => [TextInput::make('phone'), TextInput::make('email')]],
        'look' => ['label' => 'Look', 'icon' => 'no-such-icon-anywhere', 'fields' => [ColorPicker::make('accent')]],
        'footer' => ['label' => 'Footer', 'fields' => [Textarea::make('footer_text')->translatable()]],
    ],
];
PHP;

beforeEach(function () {
    seedRolesAndPermissions();

    useThemesFolder([
        'nyam' => SETTINGS_PAGE_MANIFEST,
        'bare' => "<?php\n\nreturn ['name' => 'Bare'];\n",
        'tabbed' => TABBED_SETTINGS_MANIFEST,
    ]);

    $path = config('hata.themes.path').'/nyam';
    File::ensureDirectoryExists("{$path}/lang/en");
    File::put("{$path}/lang/en/meta.php", "<?php\n\nreturn ['name' => 'Nyam look'];\n");
    File::put("{$path}/lang/en/settings.php", "<?php\n\nreturn ['phone' => 'Phone number'];\n");

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
});

function themeSettingsManager(): User
{
    return User::factory()->withPermissions(['admin.access', 'themes.manage'])->create();
}

it('draws the fields of an inactive theme, a translatable one once per language, with the theme\'s own labels', function () {
    File::put(config('hata.themes.path').'/nyam/functions.php', "<?php\n\nthrow new RuntimeException('functions.php must not load on the settings page');\n");

    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->assertOk()
        ->assertSee('Nyam look')
        ->assertSee('Phone number')
        ->assertSee('wire:model="values.phone"', escape: false)
        ->assertSee('wire:model="values.accent"', escape: false)
        ->assertSee('wire:model="values.footer_text.uk"', escape: false)
        ->assertSee('wire:model="values.footer_text.en"', escape: false)
        ->assertSee('data-test="theme-settings-inactive"', escape: false);

    expect(app(SiteSettings::class)->value('theme'))->toBeNull();
});

it('gives an empty colour a white picker under an empty swatch, never an empty value, and a stored one its colour', function () {
    $this->actingAs(themeSettingsManager());

    $empty = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])->html();

    expect($empty)->toMatch('/type="color"\s+value="#ffffff"/')
        ->not->toMatch('/type="color"\s+value=""/')
        ->toMatch('/<span\s+x-show="hex === null"\s+aria-hidden="true"/');

    $filled = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->set('values.accent', '#1A2B3C')
        ->html();

    expect($filled)->toMatch('/type="color"\s+value="#1a2b3c"/')
        ->toMatch('/x-show="hex === null"\s+style="display: none"/');
});

it('saves a text, a colour and a translatable field, which the theme then answers', function () {
    $this->actingAs(themeSettingsManager());

    Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->set('values.phone', '+380 44 000')
        ->set('values.accent', '#1A2B3C')
        ->set('values.footer_text.uk', 'Київ')
        ->set('values.footer_text.en', 'Kyiv')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'success');

    app(SiteSettings::class)->put(['theme' => 'nyam']);
    app(ContentLocales::class)->setCurrent('en');

    expect(theme('phone'))->toBe('+380 44 000')
        ->and(theme('accent'))->toBe('#1a2b3c')
        ->and(theme('footer_text'))->toBe('Kyiv');

    app(ContentLocales::class)->setCurrent('uk');

    expect(theme('footer_text'))->toBe('Київ');
});

it('shows the stored values when the page opens again', function () {
    app(ThemeSettings::class)->put(app(ThemeRepository::class)->find('nyam'), ['phone' => '123', 'footer_text' => ['en' => 'Kyiv']]);
    $this->actingAs(themeSettingsManager());

    Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->assertSet('values.phone', '123')
        ->assertSet('values.footer_text.en', 'Kyiv')
        ->assertSet('values.footer_text.uk', null);
});

it('shows an invalid colour under its field, once, and stores nothing', function () {
    $this->actingAs(themeSettingsManager());

    $html = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->set('values.phone', 'kept back')
        ->set('values.accent', 'red')
        ->call('save')
        ->assertHasErrors(['values.accent'])
        ->html();

    // The card's own `values` error (the settings too large) does not repeat a field's error.
    expect(substr_count($html, __('hata::content.form.color_invalid')))->toBe(1);

    expect(Setting::query()->where('key', 'theme.nyam')->exists())->toBeFalse();
});

it('is 404 for a theme without settings, a missing theme and what is not a key', function (string $key) {
    $this->actingAs(themeSettingsManager())->get('/admin/themes/'.$key)->assertNotFound();
})->with(['no settings' => 'bare', 'missing' => 'gone', 'not a key' => 'Nyam', 'dots' => '..']);

it('is forbidden without themes.manage, also in the action', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());
    $this->get(route('admin.pages.themes.settings', ['key' => 'nyam']))->assertForbidden();

    $this->actingAs(themeSettingsManager());
    $component = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam']);

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $component->set('values.phone', '1')->call('save')->assertForbidden();

    expect(Setting::query()->where('key', 'theme.nyam')->exists())->toBeFalse();
});

it('links the theme card and a file usage to the page', function () {
    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes'))
        ->assertOk()
        ->assertSee('data-test="row-action-settings-nyam"', escape: false)
        ->assertSee(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->assertDontSee('data-test="row-action-settings-bare"', escape: false);

    $setting = Setting::query()->create(['key' => 'theme.nyam', 'value' => []]);

    expect(app(ThemeSettings::class)->usageUrl($setting, 'theme.nyam.hero', themeSettingsManager()))
        ->toBe(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->and(app(ThemeSettings::class)->usageUrl($setting, 'theme.nyam.hero', User::factory()->withPermissions(['admin.access'])->create()))
        ->toBeNull();
});

it('draws a tabbed theme with the tabs at the side, the theme\'s tab labels, and only the open tab\'s fields', function (?string $tab) {
    $path = config('hata.themes.path').'/tabbed';
    File::ensureDirectoryExists("{$path}/lang/en");
    File::put("{$path}/lang/en/settings.php", "<?php\n\nreturn ['tabs' => ['contacts' => 'Contacts and phones']];\n");

    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', array_filter(['key' => 'tabbed', 'tab' => $tab])))
        ->assertOk()
        ->assertSee('data-test="theme-settings-tabs"', escape: false)
        ->assertSee('data-test="theme-settings-tab-look"', escape: false)
        ->assertSee('Contacts and phones')
        ->assertSee(route('admin.pages.themes.settings', ['key' => 'tabbed', 'tab' => 'footer']))
        ->assertSee('wire:model="values.phone"', escape: false)
        ->assertSee('wire:model="values.email"', escape: false)
        ->assertDontSee('wire:model="values.accent"', escape: false)
        ->assertDontSee('wire:model="values.footer_text.uk"', escape: false);
})->with(['no tab' => null, 'an unknown tab' => 'nope', 'not a key' => '../x']);

it('opens the tab named in the address, drawing a tab whose icon Flux lacks without one', function () {
    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'tabbed', 'tab' => 'look']))
        ->assertOk()
        ->assertSee('wire:model="values.accent"', escape: false)
        ->assertDontSee('wire:model="values.phone"', escape: false);
});

it('validates and saves only the open tab, keeping the other tabs\' stored values and ignoring a forged value of theirs', function () {
    $settings = app(ThemeSettings::class);
    $theme = app(ThemeRepository::class)->find('tabbed');
    $settings->put($theme, ['phone' => '123', 'footer_text' => ['uk' => 'Київ']]);
    $this->actingAs(themeSettingsManager());

    Livewire::withQueryParams(['tab' => 'look'])
        ->test('hata::admin.themes.settings', ['key' => 'tabbed'])
        ->assertSet('tab', 'look')
        ->assertSet('values', ['accent' => null])
        ->set('values.accent', '#1A2B3C')
        ->set('values.phone', 'forged')
        ->set('values.footer_text', ['uk' => 'forged'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('saved.accent', '#1A2B3C')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'success');

    expect(Setting::query()->where('key', 'theme.tabbed')->sole()->value)
        ->toBe(['phone' => '123', 'footer_text' => ['uk' => 'Київ'], 'accent' => '#1a2b3c']);
});

it('does not validate the other tabs\' fields, and keeps the open tab fixed for the page', function () {
    File::put(config('hata.themes.path').'/tabbed/theme.php', str_replace("TextInput::make('email')", "TextInput::make('email')->required()", TABBED_SETTINGS_MANIFEST));
    $this->actingAs(themeSettingsManager());

    $component = Livewire::withQueryParams(['tab' => 'look'])
        ->test('hata::admin.themes.settings', ['key' => 'tabbed'])
        ->set('values.accent', '#000000')
        ->call('save')
        ->assertHasNoErrors();

    expect(fn () => $component->set('tab', 'contacts'))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('draws a theme whose settings are a list without a tab bar', function () {
    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->assertOk()
        ->assertDontSee('data-test="theme-settings-tabs"', escape: false)
        ->assertDontSee('data-test="theme-settings-tabs-row"', escape: false)
        ->assertSee('data-theme-settings-form', escape: false);
});

it('keeps the Themes item of the sidebar current, and links back to the themes page', function () {
    $html = (string) $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->assertOk()
        ->getContent();

    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $link = (new DOMXPath($document))->query('//a[@data-flux-sidebar-item][@href="'.route('admin.pages.themes', absolute: false).'"]')->item(0);

    expect($link)->toBeInstanceOf(DOMElement::class)
        ->and($link?->hasAttribute('data-current'))->toBeTrue()
        ->and($html)->toContain('href="'.route('admin.pages.themes').'"');
});
