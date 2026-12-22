<?php

use App\Models\User;
use Hata\Actions\Media\DeleteMedia;
use Hata\Content\ContentType;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\TextInput;
use Hata\Livewire\Admin\Media\MediaLibraryPage;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ActiveTheme;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery\MockInterface;

const NYAM_MANIFEST = <<<'PHP'
<?php

use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Textarea;

return [
    'name' => 'Nyam',
    'settings' => [
        TextInput::make('phone'),
        Textarea::make('footer_text')->translatable()->required(),
        MediaFile::make('hero_image')->accept('image')->label('Hero image'),
        ColorPicker::make('accent'),
    ],
];
PHP;

const OTHER_MANIFEST = <<<'PHP'
<?php

use Hata\Forms\Components\TextInput;

return ['name' => 'Other', 'settings' => [TextInput::make('phone')]];
PHP;

beforeEach(function () {
    seedRolesAndPermissions();
    Storage::fake('local');

    useThemesFolder(['nyam' => NYAM_MANIFEST, 'other' => OTHER_MANIFEST]);
    File::put(config('hata.themes.path').'/nyam/entry.blade.php', '<p>phone: {{ theme(\'phone\', \'none\') }}</p><p>footer: {{ theme(\'footer_text\') }}</p>');
    File::put(config('hata.themes.path').'/other/entry.blade.php', '<p>other phone: {{ theme(\'phone\', \'none\') }}</p><p>hero: {{ theme(\'hero_image\', \'none\') }}</p>');

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
});

function nyam(): ThemeManifest
{
    return app(ThemeRepository::class)->find('nyam');
}

function themeSettings(): ThemeSettings
{
    return app(ThemeSettings::class);
}

/**
 * A published Ukrainian page `about` with its English translation `about-us`.
 */
function themedPages(): void
{
    $about = Entry::factory()->page()->published()->inLocale('uk')->create(['title' => 'Про нас', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->page()->published()->translationOf($about, 'en')->create(['title' => 'About us', 'slug' => 'about-us', 'path' => 'about-us']);
}

function themeMedia(): Media
{
    $media = Media::factory()->image()->create(['name' => 'hero.webp']);
    Storage::disk($media->disk)->put($media->path, 'file');

    return $media;
}

it('answers a stored setting on a public page with no query of its own', function () {
    themedPages();
    themeSettings()->put(nyam(), ['phone' => ' +380 44 000 ']);
    app(SiteSettings::class)->put(['theme' => 'nyam']);

    // the first request reads the settings into the cache
    $this->get('/about')->assertOk()->assertSee('phone: +380 44 000');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/about')->assertOk()->assertSee('phone: +380 44 000');
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'settings')))->toBe([]);
});

it('answers a translatable setting in the page language, else the default language', function () {
    themedPages();
    app(SiteSettings::class)->put(['theme' => 'nyam']);
    themeSettings()->put(nyam(), ['footer_text' => ['uk' => 'Київ', 'en' => 'Kyiv']]);

    $this->get('/about')->assertOk()->assertSee('footer: Київ');
    $this->get('/en/about-us')->assertOk()->assertSee('footer: Kyiv');

    themeSettings()->put(nyam(), ['footer_text' => ['en' => '']]);

    $this->get('/en/about-us')->assertOk()->assertSee('footer: Київ');
    expect(themeSettings()->get(nyam(), 'footer_text', 'en'))->toBe('Київ')
        ->and(themeSettings()->all(nyam())['footer_text'])->toBe(['uk' => 'Київ']);
});

it('stores only the declared fields and drops a field that left the manifest on the next save', function () {
    themeSettings()->put(nyam(), ['phone' => '123', 'bogus' => 'x', 'footer_text' => ['uk' => 'Текст', 'xx' => 'no language']]);

    $row = Setting::query()->where('key', 'theme.nyam')->sole();
    expect($row->value)->toBe(['phone' => '123', 'footer_text' => ['uk' => 'Текст']]);

    File::put(config('hata.themes.path').'/nyam/theme.php', str_replace("TextInput::make('phone'),", '', NYAM_MANIFEST));
    app()->forgetInstance(ThemeRepository::class);

    expect(themeSettings()->get(nyam(), 'phone'))->toBeNull()
        ->and(themeSettings()->all(nyam()))->toBe(['footer_text' => ['uk' => 'Текст']]);

    themeSettings()->put(nyam(), ['accent' => '#000000']);

    expect($row->fresh()->value)->toBe(['footer_text' => ['uk' => 'Текст'], 'accent' => '#000000']);
});

it('keeps the values of a theme that is not active, and never mixes two themes', function () {
    themedPages();
    $other = app(ThemeRepository::class)->find('other');

    app(SiteSettings::class)->put(['theme' => 'nyam']);
    themeSettings()->put(nyam(), ['phone' => 'nyam phone', 'hero_image' => themeMedia()->id]);
    app(SiteSettings::class)->put(['theme' => 'other']);
    themeSettings()->put($other, ['phone' => 'other phone']);

    expect(themeSettings()->get(nyam(), 'phone'))->toBe('nyam phone')
        ->and(themeSettings()->all($other))->toBe(['phone' => 'other phone']);

    $this->get('/about')->assertOk()->assertSee('other phone: other phone')->assertSee('hero: none');
});

it('records a file setting in the library and empties it when the file is deleted', function () {
    $media = themeMedia();
    themeSettings()->put(nyam(), ['phone' => '1', 'hero_image' => $media->id]);

    $usage = MediaUsage::query()->where('media_id', $media->id)->sole();
    expect($usage->field)->toBe('theme.nyam.hero_image')
        ->and($usage->label())->toBe('Theme setting: Hero image');

    $admin = User::factory()->withRole('admin')->create();
    $this->actingAs($admin);
    Livewire::test(MediaLibraryPage::class)->call('select', $media->id)->assertSee('Theme setting: Hero image');

    app(DeleteMedia::class)->handle($admin, $media);

    expect(themeSettings()->all(nyam()))->toBe(['phone' => '1'])
        ->and(app(SiteSettings::class)->stored()['theme.nyam'])->toBe(['phone' => '1']);

    themeSettings()->put(nyam(), ['hero_image' => null]);
    expect(MediaUsage::query()->count())->toBe(0);
});

it('labels a file setting in the library with the theme\'s translated label, else its raw name', function () {
    $root = config('hata.themes.path');
    File::put("{$root}/nyam/theme.php", str_replace("->label('Hero image')", "->label('theme::settings.hero')", NYAM_MANIFEST));
    File::ensureDirectoryExists("{$root}/nyam/lang/en");
    File::put("{$root}/nyam/lang/en/settings.php", "<?php\n\nreturn ['hero' => 'Big picture'];\n");
    app()->forgetInstance(ThemeRepository::class);

    $media = themeMedia();
    themeSettings()->put(nyam(), ['hero_image' => $media->id]);
    $usage = MediaUsage::query()->where('media_id', $media->id)->sole();

    expect($usage->label())->toBe('Theme setting: Big picture');

    File::delete("{$root}/nyam/lang/en/settings.php");

    expect(MediaUsage::query()->where('media_id', $media->id)->sole()->label())->toBe('Theme setting: nyam.hero_image');
});

it('keeps the usages of a deleted theme working: the raw name as the label, and the delete still empties it', function () {
    $media = themeMedia();
    themeSettings()->put(nyam(), ['phone' => '1', 'hero_image' => $media->id]);

    File::deleteDirectory(config('hata.themes.path').'/nyam');
    app()->forgetInstance(ThemeRepository::class);

    $admin = User::factory()->withRole('admin')->create();
    $this->actingAs($admin);
    Livewire::test(MediaLibraryPage::class)->call('select', $media->id)->assertOk()->assertSee('Theme setting: nyam.hero_image');

    app(DeleteMedia::class)->handle($admin, $media);

    expect(Setting::query()->where('key', 'theme.nyam')->sole()->value)->toBe(['phone' => '1']);
});

it('validates a colour as #rrggbb and stores it lowercase', function () {
    $rules = themeSettings()->form(nyam())->rules();
    $valid = fn (mixed $value): bool => Validator::make(['data' => ['accent' => $value]], ['data.accent' => $rules['data.accent']])->passes();

    expect($valid('#1A2b3c'))->toBeTrue()
        ->and($valid('red'))->toBeFalse()
        ->and($valid('#12345'))->toBeFalse()
        ->and($rules)->toHaveKeys(['data.phone', 'data.footer_text.uk', 'data.footer_text.en', 'data.hero_image'])
        ->and($rules)->not->toHaveKey('data.footer_text')
        ->and($rules['data.footer_text.uk'][0])->toBe('required')
        ->and($rules['data.footer_text.en'][0])->toBe('nullable');

    themeSettings()->put(nyam(), ['accent' => '#1A2b3c']);

    expect(themeSettings()->get(nyam(), 'accent'))->toBe('#1a2b3c')
        ->and(ColorPicker::make('accent')->view())->toBe('color');

    $html = view('hata::partials.admin.content.fields.color', ['field' => ColorPicker::make('accent'), 'model' => 'data.accent', 'readOnly' => false, 'errors' => new ViewErrorBag])->render();

    // The hex input is bound with wire:model; the picker through Alpine to the same property, so it never holds "".
    expect(substr_count($html, 'wire:model="data.accent"'))->toBe(1)
        ->and($html)->toContain("\$wire.\$set('data.accent', \$event.target.value, false)")
        ->and($html)->toMatch('/type="color"\s+value="#ffffff"/');
});

it('does not move the sitemap marker', function () {
    $before = Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value');

    $this->travel(5)->minutes();
    themeSettings()->put(nyam(), ['phone' => '1']);

    expect(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value'))->toBe($before);
});

it('refuses a translatable field on a content type', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'menus';
        }

        public function navigationIcon(): string
        {
            return 'bars-3';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'menus';
        }

        public function fields(): array
        {
            return [TextInput::make('caption')->translatable()];
        }
    };

    expect(fn () => app(ContentTypes::class)->register($type))->toThrow(InvalidArgumentException::class, 'caption');
});

it('treats a value whose shape no longer fits its field as not stored, and drops it on the next save', function () {
    themedPages();
    app(SiteSettings::class)->put(['theme' => 'nyam']);
    themeSettings()->put(nyam(), ['phone' => '1']);

    // a theme update made `phone` translatable-shaped data, `footer_text` plain, `hero_image` text
    Setting::query()->where('key', 'theme.nyam')->update(['value' => json_encode([
        'phone' => ['uk' => 'array where text is printed'],
        'footer_text' => 'a plain value of a translatable field',
        'hero_image' => 'not an id',
        'accent' => '#112233',
    ])]);
    app(SiteSettings::class)->forgetStored();

    expect(themeSettings()->get(nyam(), 'phone'))->toBeNull()
        ->and(themeSettings()->get(nyam(), 'footer_text'))->toBeNull()
        ->and(themeSettings()->get(nyam(), 'hero_image'))->toBeNull()
        ->and(themeSettings()->all(nyam()))->toBe(['accent' => '#112233']);

    $this->get('/about')->assertOk()->assertSee('phone: none');

    themeSettings()->put(nyam(), ['accent' => '#445566']);

    expect(Setting::query()->where('key', 'theme.nyam')->sole()->value)->toBe(['accent' => '#445566']);
});

it('never hands out text stored under another kind raw as rich text, nor a colour that is not #rrggbb', function () {
    themeSettings()->put(nyam(), ['phone' => '<script>alert(1)</script><p>Call us</p>']);
    Setting::query()->where('key', 'theme.nyam')->update(['value' => json_encode([
        'phone' => '<script>alert(1)</script><p>Call us</p>',
        'accent' => 'red;}</style><script>',
    ])]);
    app(SiteSettings::class)->forgetStored();

    // a theme update turned `phone` from a Text into a RichText
    File::put(config('hata.themes.path').'/nyam/theme.php', str_replace("TextInput::make('phone')", "Hata\\Forms\\Components\\RichEditor::make('phone')", NYAM_MANIFEST));
    app()->forgetInstance(ThemeRepository::class);

    expect(themeSettings()->get(nyam(), 'phone'))->toBe('<p>Call us</p>')
        ->and(themeSettings()->get(nyam(), 'accent'))->toBeNull();
});

it('hands a rich text setting to the page rendered: images resolved and videos as players', function () {
    themedPages();
    $media = themeMedia();
    File::put(config('hata.themes.path').'/nyam/theme.php', str_replace("TextInput::make('phone')", "Hata\\Forms\\Components\\RichEditor::make('phone')", NYAM_MANIFEST));
    app()->forgetInstance(ThemeRepository::class);
    themeSettings()->put(nyam(), ['phone' => '<figure data-align="end"><img data-media-id="'.$media->id.'" alt="Hero"></figure>'
        .'<figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>']);
    app(SiteSettings::class)->put(['theme' => 'nyam']);

    $this->get('/about')->assertOk()
        ->assertSee('<figure data-align="end"><img alt="Hero" src="'.e($media->url()).'"', false)
        ->assertSee('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false)
        ->assertDontSee('data-media-id', false);

    expect(themeSettings()->get(nyam(), 'phone'))->toContain('data-media-id="'.$media->id.'"');
});

it('renders a rich text setting once per request, however often a theme reads it', function () {
    File::put(config('hata.themes.path').'/nyam/theme.php', str_replace("TextInput::make('phone')", "Hata\\Forms\\Components\\RichEditor::make('phone')", NYAM_MANIFEST));
    app()->forgetInstance(ThemeRepository::class);
    themeSettings()->put(nyam(), ['phone' => '<p>Call us</p>']);
    $this->mock(BodyRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->once()->andReturn(new HtmlString('<p>Call us</p>')));

    $theme = new ActiveTheme(nyam());

    expect($theme->setting('phone'))->toBe($theme->setting('phone'))
        ->and((string) $theme->setting('phone'))->toBe('<p>Call us</p>');
});

it('refuses a row larger than the column holds, storing nothing', function () {
    themeSettings()->put(nyam(), ['phone' => '1']);

    expect(fn () => themeSettings()->put(nyam(), ['footer_text' => ['uk' => str_repeat('я', 31000)]]))
        ->toThrow(ValidationException::class, __('hata::themes.settings.too_large'));

    expect(Setting::query()->where('key', 'theme.nyam')->sole()->value)->toBe(['phone' => '1']);
});

it('merges a save into the row as stored, not as the settings cache last saw it', function () {
    themeSettings()->put(nyam(), ['phone' => '1']);
    app(SiteSettings::class)->stored();

    // another server saved meanwhile; this process's cache still holds the old row
    Setting::query()->where('key', 'theme.nyam')->update(['value' => json_encode(['phone' => '1', 'accent' => '#abcdef'])]);

    themeSettings()->put(nyam(), ['phone' => '2']);

    expect(Setting::query()->where('key', 'theme.nyam')->sole()->value)->toBe(['phone' => '2', 'accent' => '#abcdef']);
});

it('stores one tab\'s fields and keeps the stored values of the others, file usages included', function () {
    $media = themeMedia();
    themeSettings()->put(nyam(), ['phone' => '1', 'footer_text' => ['uk' => 'Текст'], 'hero_image' => $media->id]);

    themeSettings()->put(nyam(), ['accent' => '#ABCDEF']);

    expect(Setting::query()->where('key', 'theme.nyam')->sole()->value)
        ->toBe(['phone' => '1', 'footer_text' => ['uk' => 'Текст'], 'hero_image' => $media->id, 'accent' => '#abcdef'])
        ->and(MediaUsage::query()->where('media_id', $media->id)->count())->toBe(1);
});

it('gives the form the rules of every field, in every tab', function () {
    expect(array_keys(themeSettings()->form(nyam())->rules()))
        ->toBe(['data.phone', 'data.footer_text.uk', 'data.footer_text.en', 'data.hero_image', 'data.accent']);

    useThemesFolder(['tabbed' => <<<'PHP'
        <?php

        use Hata\Forms\Components\TextInput;

        return ['name' => 'Tabbed', 'settings' => [
            'one' => ['label' => 'One', 'fields' => [TextInput::make('a')]],
            'two' => ['label' => 'Two', 'fields' => [TextInput::make('b')->required()]],
        ]];
        PHP]);

    expect(themeSettings()->form(app(ThemeRepository::class)->find('tabbed'))->rules())
        ->toBe(['data.a' => ['nullable', 'string', 'max:255'], 'data.b' => ['required', 'string', 'max:255']]);
});

const DEFAULTS_MANIFEST = <<<'PHP'
<?php

use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;

return [
    'name' => 'Defaults',
    'settings' => [
        TextInput::make('phone'),
        ColorPicker::make('accent')->default('#2563eb'),
        Toggle::make('show_prices')->default(true),
        Textarea::make('tagline')->translatable()->default('Fresh bread daily'),
    ],
];
PHP;

it('labels a setting from the site\'s hata_content line', function () {
    useThemesFolder(['defaults' => DEFAULTS_MANIFEST]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'themes.manage'])->create());

    $this->get(route('admin.pages.themes.settings', ['key' => 'defaults']))
        ->assertOk()
        ->assertSee('Phone for callers');
});

it('returns a setting\'s default while nothing is stored, then the stored value', function () {
    useThemesFolder(['defaults' => DEFAULTS_MANIFEST]);
    app(SiteSettings::class)->put(['theme' => 'defaults']);
    $theme = app(ThemeRepository::class)->find('defaults');

    expect(theme('accent'))->toBe('#2563eb')
        ->and(theme('accent', '#000000'))->toBe('#2563eb')
        ->and(theme('show_prices'))->toBeTrue()
        ->and(theme('tagline'))->toBe('Fresh bread daily')
        ->and(theme('phone', 'none'))->toBe('none');

    themeSettings()->put($theme, ['accent' => '#ABCDEF', 'show_prices' => false, 'tagline' => ['uk' => 'Хліб щодня']]);
    app(ContentLocales::class)->setCurrent('en');

    expect(theme('accent'))->toBe('#abcdef')
        ->and(theme('show_prices'))->toBeFalse()
        ->and(theme('tagline'))->toBe('Хліб щодня');
});

it('shows a setting\'s default in the form while nothing is stored', function () {
    useThemesFolder(['defaults' => DEFAULTS_MANIFEST]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'themes.manage'])->create());

    Livewire::test('hata::admin.themes.settings', ['key' => 'defaults'])
        ->assertSet('data.accent', '#2563eb')
        ->assertSet('data.show_prices', true)
        ->assertSet('data.tagline.uk', 'Fresh bread daily')
        ->assertSet('data.tagline.en', '')
        ->assertSet('data.phone', '');

    themeSettings()->put(app(ThemeRepository::class)->find('defaults'), ['accent' => '#111111']);

    Livewire::test('hata::admin.themes.settings', ['key' => 'defaults'])
        ->assertSet('data.accent', '#111111');
});

it('leaves a content language added after the values were stored empty in the form, so Save never stores the default as its value', function () {
    useThemesFolder(['defaults' => DEFAULTS_MANIFEST]);
    $theme = app(ThemeRepository::class)->find('defaults');
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'uk', 'active' => true]], 'content_default_locale' => 'uk']);
    themeSettings()->put($theme, ['tagline' => ['uk' => 'Хліб щодня']]);
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]]]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'themes.manage'])->create());

    Livewire::test('hata::admin.themes.settings', ['key' => 'defaults'])
        ->assertSet('data.tagline.uk', 'Хліб щодня')
        ->assertSet('data.tagline.en', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(themeSettings()->all($theme)['tagline'])->toBe(['uk' => 'Хліб щодня'])
        ->and(themeSettings()->get($theme, 'tagline', 'en'))->toBe('Хліб щодня');
});

it('gives a template the options ticked in a checkbox list', function () {
    useThemesFolder(['nyam' => "<?php return ['name' => 'Nyam', 'settings' => [Hata\\Forms\\Components\\CheckboxList::make('days')->options(['mon' => 'Mon', 'tue' => 'Tue'])]];"]);

    app(ThemeSettings::class)->put(nyam(), ['days' => ['mon', 'tue']]);

    expect(app(ThemeSettings::class)->all(nyam()))->toBe(['days' => ['mon', 'tue']]);
});
