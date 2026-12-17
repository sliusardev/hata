<?php

use App\Models\User;
use Hata\Models\Setting;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeSettings;
use Illuminate\Support\Facades\File;
use Livewire\Exceptions\MethodNotFoundException;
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
        ->assertSee('wire:model="data.phone"', escape: false)
        ->assertSee('wire:model="data.accent"', escape: false)
        ->assertSee('wire:model="data.footer_text.uk"', escape: false)
        ->assertSee('wire:model="data.footer_text.en"', escape: false)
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
        ->set('data.accent', '#1A2B3C')
        ->html();

    expect($filled)->toMatch('/type="color"\s+value="#1a2b3c"/')
        ->toMatch('/x-show="hex === null"\s+style="display: none"/');
});

it('saves a text, a colour and a translatable field, which the theme then answers', function () {
    $this->actingAs(themeSettingsManager());

    Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->set('data.phone', '+380 44 000')
        ->set('data.accent', '#1A2B3C')
        ->set('data.footer_text.uk', 'Київ')
        ->set('data.footer_text.en', 'Kyiv')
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
        ->assertSet('data.phone', '123')
        ->assertSet('data.footer_text.en', 'Kyiv')
        ->assertSet('data.footer_text.uk', null);
});

it('shows an invalid colour under its field, once, and stores nothing', function () {
    $this->actingAs(themeSettingsManager());

    $html = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])
        ->set('data.phone', 'kept back')
        ->set('data.accent', 'red')
        ->call('save')
        ->assertHasErrors(['data.accent'])
        ->html();

    // The page's own `values` error (the settings too large) does not repeat a field's error.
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
    $component = Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])->set('data.phone', '1');

    // every request is authorized, a repeater row's or a media pick's too, not only the save
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $component->call('save')->assertForbidden();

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

it('draws a tabbed theme with the tabs at the side, the theme\'s tab labels, and every tab\'s fields, the first tab open', function (?string $tab) {
    $path = config('hata.themes.path').'/tabbed';
    File::ensureDirectoryExists("{$path}/lang/en");
    File::put("{$path}/lang/en/settings.php", "<?php\n\nreturn ['tabs' => ['contacts' => 'Contacts and phones']];\n");

    $html = $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', array_filter(['key' => 'tabbed', 'tab' => $tab])))
        ->assertOk()
        ->assertSee('data-test="form-tabs"', escape: false)
        ->assertSee('data-test="form-tab-look"', escape: false)
        ->assertSee('Contacts and phones')
        ->assertSee('wire:model="data.phone"', escape: false)
        ->assertSee('wire:model="data.email"', escape: false)
        ->assertSee('wire:model="data.accent"', escape: false)
        ->assertSee('wire:model="data.footer_text.uk"', escape: false)
        ->getContent();

    expect($html)->toMatch('/data-tab-panel="contacts"(?![^>]*display: none)[^>]*>/')
        ->and($html)->toMatch('/data-tab-panel="look"[^>]*style="display: none;"/');
})->with(['no tab' => null, 'an unknown tab' => 'nope', 'not a key' => '../x']);

it('opens the tab named in the address, drawing a tab whose icon Flux lacks without one', function () {
    $html = $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'tabbed', 'tab' => 'footer']))
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/data-tab-panel="footer"(?![^>]*display: none)[^>]*>/')
        ->and($html)->toMatch('/data-tab-panel="contacts"[^>]*style="display: none;"/')
        ->and($html)->not->toContain('no-such-icon-anywhere');
});

it('saves every tab with one Save', function () {
    $settings = app(ThemeSettings::class);
    $theme = app(ThemeRepository::class)->find('tabbed');
    $settings->put($theme, ['phone' => '123', 'footer_text' => ['uk' => 'Київ']]);
    $this->actingAs(themeSettingsManager());

    Livewire::withQueryParams(['tab' => 'look'])
        ->test('hata::admin.themes.settings', ['key' => 'tabbed'])
        ->assertSet('data.phone', '123')
        ->set('data.accent', '#1A2B3C')
        ->set('data.phone', '456')
        ->set('data.footer_text.en', 'Kyiv')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('record-saved')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'success');

    expect(Setting::query()->where('key', 'theme.tabbed')->sole()->value)
        ->toBe(['phone' => '456', 'footer_text' => ['uk' => 'Київ', 'en' => 'Kyiv'], 'accent' => '#1a2b3c']);
});

it('validates every tab\'s fields with one Save, marking the tab of the error', function () {
    File::put(config('hata.themes.path').'/tabbed/theme.php', str_replace("TextInput::make('email')", "TextInput::make('email')->required()", TABBED_SETTINGS_MANIFEST));
    $this->actingAs(themeSettingsManager());

    $html = Livewire::withQueryParams(['tab' => 'look'])
        ->test('hata::admin.themes.settings', ['key' => 'tabbed'])
        ->set('data.accent', '#000000')
        ->call('save')
        ->assertHasErrors(['data.email' => 'required'])
        ->assertDispatched('record-form-invalid')
        ->html();

    expect($html)->toMatch('/data-tab-panel="contacts"[^>]*data-tab-errors="1"/')
        ->and(Setting::query()->where('key', 'theme.tabbed')->exists())->toBeFalse();
});

it('keeps a field the manifest dropped out of the form, and saves the declared fields after a tab was added', function () {
    $theme = app(ThemeRepository::class)->find('tabbed');
    app(ThemeSettings::class)->put($theme, ['phone' => '123', 'accent' => '#000000']);
    Setting::query()->where('key', 'theme.tabbed')->update(['value' => json_encode(['phone' => '123', 'accent' => '#000000', 'old_field' => 'kept?'])]);
    app(SiteSettings::class)->forgetStored();

    // the theme's update removed `accent` and added a tab
    File::put(config('hata.themes.path').'/tabbed/theme.php', str_replace(
        "'look' => ['label' => 'Look', 'icon' => 'no-such-icon-anywhere', 'fields' => [ColorPicker::make('accent')]],",
        "'extra' => ['label' => 'Extra', 'fields' => [TextInput::make('slogan')]],",
        TABBED_SETTINGS_MANIFEST,
    ));
    app()->forgetInstance(ThemeRepository::class);
    $this->actingAs(themeSettingsManager());

    Livewire::test('hata::admin.themes.settings', ['key' => 'tabbed'])
        ->assertSet('data', ['phone' => '123', 'email' => null, 'slogan' => null, 'footer_text' => ['uk' => null, 'en' => null]])
        ->set('data.slogan', 'Fresh')
        ->call('save')
        ->assertHasNoErrors();

    // put() keeps only declared fields, as it always has: the undeclared values go on this save
    expect(Setting::query()->where('key', 'theme.tabbed')->sole()->value)->toBe(['phone' => '123', 'slogan' => 'Fresh']);
});

it('draws a theme whose settings are a list without a tab bar', function () {
    $this->actingAs(themeSettingsManager())
        ->get(route('admin.pages.themes.settings', ['key' => 'nyam']))
        ->assertOk()
        ->assertDontSee('data-test="form-tabs"', escape: false)
        ->assertSee('data-test="page-form-root"', escape: false);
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

it('refuses the browser the settings page\'s own helpers, and still saves and edits rows', function (string $method) {
    $this->actingAs(themeSettingsManager());

    expect(fn () => Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])->call($method))
        ->toThrow(MethodNotFoundException::class);

    Livewire::test('hata::admin.themes.settings', ['key' => 'nyam'])->call('save')->assertOk()->assertHasNoErrors();
})->with(['theme', 'formGroups', 'editorImages', 'readOnlyMedia', 'richTextNames', 'formLocale', 'fieldReadOnly', 'mountInteractsWithForm', 'boot']);
