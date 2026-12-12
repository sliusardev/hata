<?php

use App\Models\User;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Models\Role;
use Hata\Support\Maintenance\ArtisanRunner;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

function themesManager(): User
{
    return User::factory()->withPermissions(['admin.access', 'themes.manage'])->create();
}

function storedTheme(): mixed
{
    return app(SiteSettings::class)->value('theme');
}

/**
 * Replace the Artisan runner, recording each call and answering with the exit code given.
 */
function fakeThemesArtisan(int $exitCode = 0): ArtisanRunner
{
    $fake = new class($exitCode) extends ArtisanRunner
    {
        /** @var list<string> */
        public array $calls = [];

        public function __construct(private int $exitCode) {}

        public function run(string $command, array $parameters = []): array
        {
            $this->calls[] = $command;

            return ['exit_code' => $this->exitCode, 'output' => ''];
        }
    };

    app()->instance(ArtisanRunner::class, $fake);

    return $fake;
}

/**
 * A theme folder in the current themes path, with a home view that prints a marker.
 */
function themeWithHome(string $key, string $extraManifest = ''): void
{
    $path = config('hata.themes.path')."/{$key}";
    File::ensureDirectoryExists($path);
    File::put("{$path}/theme.php", "<?php\n\nreturn ['name' => '".ucfirst($key)."'{$extraManifest}];\n");
    File::put("{$path}/home.blade.php", "<p>THEME {$key}: home</p>\n");
}

/**
 * The markup of one theme's card in the page's grid: from its card to the next one (or the end of the page).
 */
function themeCard(string $html, string $key): string
{
    $start = strpos($html, 'wire:key="card-'.$key.'"');

    expect($start)->not->toBeFalse("The card of [{$key}] is not drawn.");

    $next = strpos($html, 'wire:key="card-', (int) $start + 1);

    return substr($html, (int) $start, $next === false ? null : $next - (int) $start);
}

/**
 * Whether a theme's card carries the "Active" badge (the `active` column, drawn only for the stored theme).
 */
function themeCardIsActive(string $html, string $key): bool
{
    return str_contains(themeCard($html, $key), 'data-column="active"');
}

describe('access', function () {
    it('is forbidden without themes.manage, and the menu has no item', function () {
        $user = User::factory()->withPermissions(['admin.access', 'settings.edit'])->create();
        $this->actingAs($user);

        $this->get(route('admin.pages.themes'))->assertForbidden();
        Livewire::test(ThemesPage::class)->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('href="'.route('admin.pages.themes', absolute: false).'"', escape: false);
    });

    it('gives the permission to the admin role through "*", with the sidebar item', function () {
        $admin = User::factory()->withRole('admin')->create();

        expect(Role::findByName('admin')->hasPermissionTo('themes.manage'))->toBeTrue();

        $this->actingAs($admin)->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee(__('hata::themes.title'))
            ->assertSee('href="'.route('admin.pages.themes', absolute: false).'"', escape: false);
    });
});

describe('the list', function () {
    it('lists the built-in card first, then the themes with their manifest, broken ones with the reason', function () {
        $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSeeInOrder([
                'data-test="card-@builtin"',
                'data-test="card-boot-fails"',
                'data-test="card-broken"',
                'data-test="card-full"',
                'data-test="card-partial"',
                'data-test="card-with-code"',
            ], escape: false)
            ->assertSee(__('hata::themes.builtin.name'))
            ->assertSee('Every manifest entry.')
            ->assertSee('1.2.0')
            ->assertSee('Studio')
            ->assertSee(route('theme.asset', ['key' => 'full', 'path' => 'screenshot.png']), escape: false)
            ->assertSee(__('hata::themes.broken.heading'))
            ->assertSee('The broken theme fails on purpose.')
            ->assertDontSee('data-test="row-action-activate-broken"', escape: false)
            ->assertSee('data-test="row-action-activate-full"', escape: false)
            ->assertDontSee('data-test="row-action-activate-@builtin"', escape: false)
            ->assertDontSee('Not a key');

        $html = (string) $this->get(route('admin.pages.themes'))->getContent();

        expect(themeCard($html, 'partial'))->toContain('data-test="image-placeholder"')->toContain(__('hata::themes.no_screenshot'))
            ->and(themeCard($html, 'full'))->not->toContain('data-test="image-placeholder"')
            ->and(themeCard($html, '@builtin'))->toContain('data-test="image-placeholder"')->not->toContain(__('hata::themes.no_screenshot'));
    });

    it('draws the themes as cards of the shared table, the built-in one first, with the active one ringed', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);

        $html = (string) $this->actingAs(themesManager())->get(route('admin.pages.themes'))->assertOk()->getContent();

        expect($html)->toContain('data-test="list-grid"')
            ->and(strpos($html, 'data-test="card-'))->toBe(strpos($html, 'data-test="card-@builtin"'))
            ->and(themeCard($html, 'full'))->toContain('ring-accent')
            ->and(themeCard($html, '@builtin'))->not->toContain('ring-accent')
            ->and(themeCard($html, 'full'))->toContain('data-test="row-action-settings-full"')
            ->and(themeCard($html, 'partial'))->toContain('data-test="row-action-preview-partial"')->toContain('data-test="row-action-activate-partial"');
    });

    it('marks the active theme', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);

        $html = (string) $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertDontSee('data-test="row-action-activate-full"', escape: false)
            ->assertSee('data-test="row-action-activate-@builtin"', escape: false)
            ->getContent();

        expect(themeCardIsActive($html, 'full'))->toBeTrue()
            ->and(themeCardIsActive($html, '@builtin'))->toBeFalse()
            ->and(themeCardIsActive($html, 'partial'))->toBeFalse();
    });

    it('lists the kinds of page a theme leaves to the built-in views', function () {
        $page = $this->actingAs(themesManager())->get(route('admin.pages.themes'))->assertOk();

        foreach (['list', 'term', 'home', 'error'] as $kind) {
            $page->assertSee("data-test=\"theme-fallback-partial-{$kind}\"", escape: false);
        }

        $page->assertDontSee('data-test="theme-fallback-partial-entry"', escape: false)
            ->assertDontSee('data-test="theme-fallback-full-', escape: false)
            ->assertSee('data-test="theme-covers-all-full"', escape: false);
    });

    it('says why the chosen theme cannot be used when its manifest throws, without breaking the page', function () {
        app(SiteSettings::class)->put(['theme' => 'broken']);

        $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee('data-test="themes-active-unusable"', escape: false)
            ->assertSee('The broken theme fails on purpose.');
    });

    it('has every string in Ukrainian too', function () {
        $user = themesManager();
        $user->forceFill(['locale' => 'uk'])->save();

        $this->actingAs($user)->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee(__('hata::themes.title', [], 'uk'))
            ->assertDontSee('hata::themes.');
    });

    it('translates a theme:: name from the theme\'s strings without loading its code', function () {
        useThemesFolder([
            'local' => "<?php\n\nreturn ['name' => 'theme::meta.name', 'description' => 'theme::meta.missing'];\n",
        ]);
        $path = config('hata.themes.path').'/local';
        File::ensureDirectoryExists("{$path}/lang/en");
        File::put("{$path}/lang/en/meta.php", "<?php\n\nreturn ['name' => 'Local look'];\n");
        File::put("{$path}/functions.php", "<?php\n\nthrow new RuntimeException('functions.php must not load on the themes page');\n");

        $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee('Local look')
            ->assertSee('theme::meta.missing');
    });
});

it('shows a theme:: text as written when its lang file holds code', function () {
    useThemesFolder([
        'coded' => "<?php\n\nreturn ['name' => 'theme::meta.name'];\n",
    ]);
    $function = 'hata_themes_lang_'.bin2hex(random_bytes(6));
    $path = config('hata.themes.path').'/coded';
    File::ensureDirectoryExists("{$path}/lang/en");
    File::put("{$path}/lang/en/meta.php", "<?php\n\nfunction {$function}(): string { return 'Coded look'; }\n\nreturn ['name' => {$function}()];\n");

    $this->actingAs(themesManager())->get(route('admin.pages.themes'))
        ->assertOk()
        ->assertSee('theme::meta.name')
        ->assertDontSee('Coded look');

    expect(function_exists($function))->toBeFalse();
});

it('shows a theme:: text as written when its lang file exits or runs a shell command', function (string $code) {
    useThemesFolder(['coded' => "<?php\n\nreturn ['name' => 'theme::meta.name'];\n"]);
    $path = config('hata.themes.path').'/coded';
    File::ensureDirectoryExists("{$path}/lang/en");
    File::put("{$path}/lang/en/meta.php", "<?php\n\n{$code}\n\nreturn ['name' => 'Coded look'];\n");

    $this->actingAs(themesManager())->get(route('admin.pages.themes'))
        ->assertOk()
        ->assertSee('theme::meta.name')
        ->assertDontSee('Coded look');
})->with([
    'exit' => 'exit;',
    'die' => "die('x');",
    'a backtick' => '$out = `true`;',
]);

it('draws the activate confirmation with a primary button, and every other confirmation stays danger', function () {
    $activate = Blade::render('<x-hata::confirm-modal heading="H" confirm-label="Go" confirm-action="go" variant="primary">Body</x-hata::confirm-modal>');
    $default = Blade::render('<x-hata::confirm-modal heading="H" confirm-label="Go" confirm-action="go">Body</x-hata::confirm-modal>');

    expect($activate)->toContain('data-flux-button')->not->toContain('bg-red-500')
        ->and($default)->toContain('bg-red-500');
});

describe('activating', function () {
    it('stores the theme, and the public site uses it', function () {
        $this->actingAs(themesManager());

        $component = Livewire::test(ThemesPage::class)
            ->call('confirmRowAction', 'activate', 'full')
            ->assertSet('rowActionKey', 'activate')
            ->assertSet('rowActionId', 'full')
            ->assertSet('showRowActionModal', true)
            ->assertSee(__('hata::themes.confirm.heading'))
            ->assertSee(__('hata::themes.confirm.text', ['name' => 'Full']));

        expect(Str::between($component->html(), 'data-test="row-action-modal"', '</dialog>'))->not->toContain('bg-red-500');

        $component->call('runPendingRowAction')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.pages.themes'));

        expect(storedTheme())->toBe('full')
            ->and(session('toast'))->not->toBeNull();

        $this->get('/')->assertOk()->assertSee('THEME full: home');
    });

    it('refuses a theme that fails to boot, with its reason, and stores nothing', function () {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)
            ->call('runRowAction', 'activate', 'boot-fails')
            ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger')
            ->assertSee('The theme fails to boot on purpose.');

        expect(storedTheme())->toBe('partial');
    });

    it('refuses what is not a listed, unbroken theme', function (string $key) {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)
            ->call('runRowAction', 'activate', $key)
            ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger');

        expect(storedTheme())->toBe('partial');
    })->with(['not a key' => 'Not-A-Key', 'a missing folder' => 'missing', 'a path' => '../full']);

    it('refuses a broken theme, whose card draws no Activate, as a forged action', function () {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)->call('runRowAction', 'activate', 'broken')->assertForbidden();

        expect(storedTheme())->toBe('partial');
    });

    it('goes back to the built-in views from the built-in card', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)
            ->call('confirmRowAction', 'activate', '@builtin')
            ->assertSee(__('hata::themes.confirm.builtin_text'))
            ->call('runPendingRowAction')
            ->assertRedirect(route('admin.pages.themes'));

        expect(storedTheme())->toBeNull()
            ->and(app(SiteSettings::class)->has('theme'))->toBeFalse();
    });

    it('is refused in the action without the permission', function () {
        $this->actingAs(themesManager());
        $component = Livewire::test(ThemesPage::class);

        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
        $component->call('runRowAction', 'activate', 'full')->assertForbidden();

        expect(storedTheme())->toBeNull();
    });

    it('never loads the stored theme\'s code while activating another, whatever their functions are called', function () {
        $function = 'hata_themes_page_twin_'.bin2hex(random_bytes(6));
        $code = "<?php\n\nfunction {$function}(): string\n{\n    return 'twin';\n}\n";
        useThemesFolder([]);
        themeWithHome('alpha');
        themeWithHome('beta');
        File::put(config('hata.themes.path').'/alpha/functions.php', $code);
        File::put(config('hata.themes.path').'/beta/functions.php', $code);
        app(SiteSettings::class)->put(['theme' => 'alpha']);
        $this->actingAs(themesManager());

        $component = Livewire::test(ThemesPage::class);

        expect(themeCardIsActive($component->html(), 'alpha'))->toBeTrue();

        $component->call('runRowAction', 'activate', 'beta')
            ->assertRedirect(route('admin.pages.themes'));

        expect(storedTheme())->toBe('beta')->and(function_exists($function))->toBeTrue();
    });
});

describe('a stored theme that fails to boot', function () {
    it('shows the reason a public request recorded, without booting it, and lets the admin activate it again', function () {
        app(SiteSettings::class)->put(['theme' => 'boot-fails']);

        $this->get('/')->assertOk();

        $html = (string) $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee('data-test="themes-active-unusable"', escape: false)
            ->assertSee('The theme fails to boot on purpose.')
            ->assertSee('data-test="theme-broken-boot-fails"', escape: false)
            ->assertSee('data-test="row-action-activate-boot-fails"', escape: false)
            ->getContent();

        expect(themeCardIsActive($html, 'boot-fails'))->toBeTrue()
            ->and(themeCard($html, 'boot-fails'))->not->toContain('ring-accent');
    });

    it('clears the recorded failure once the theme is activated successfully', function () {
        useThemesFolder([]);
        themeWithHome('alpha');
        app(SiteSettings::class)->put(['theme' => 'alpha']);
        Cache::put(Themes::FAILURE_CACHE_PREFIX.'alpha', 'It failed yesterday.', 60);
        $this->actingAs(themesManager());

        $this->get(route('admin.pages.themes'))->assertSee('It failed yesterday.');

        Livewire::test(ThemesPage::class)->call('runRowAction', 'activate', 'alpha')->assertRedirect(route('admin.pages.themes'));

        expect(Cache::get(Themes::FAILURE_CACHE_PREFIX.'alpha'))->toBeNull();
        $this->get(route('admin.pages.themes'))->assertDontSee('It failed yesterday.')->assertDontSee('data-test="themes-active-unusable"', escape: false);
    });
});

describe('theme independence', function () {
    beforeEach(function () {
        useThemesFolder([]);
        themeWithHome('alpha');
        themeWithHome('beta');
        app(SiteSettings::class)->put(['theme' => 'alpha']);
    });

    it('keeps the active theme when an inactive one is deleted', function () {
        File::deleteDirectory(config('hata.themes.path').'/beta');

        $this->get('/')->assertOk()->assertSee('THEME alpha: home');

        $html = (string) $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertDontSee('data-test="card-beta"', escape: false)
            ->assertDontSee('data-test="themes-active-unusable"', escape: false)
            ->getContent();

        expect(themeCardIsActive($html, 'alpha'))->toBeTrue();
    });

    it('uses the built-in views when the active theme is deleted, and lets the admin pick another', function () {
        File::deleteDirectory(config('hata.themes.path').'/alpha');

        $this->get('/')->assertOk()->assertDontSee('THEME alpha')->assertDontSee('THEME beta');

        $this->actingAs(themesManager())->get(route('admin.pages.themes'))
            ->assertOk()
            ->assertSee('data-test="themes-active-missing"', escape: false)
            ->assertSee('data-test="card-beta"', escape: false)
            ->assertSee('data-test="row-action-activate-beta"', escape: false);

        Livewire::test(ThemesPage::class)->call('runRowAction', 'activate', 'beta')->assertRedirect(route('admin.pages.themes'));

        expect(storedTheme())->toBe('beta');
    });
});

describe('asset links', function () {
    it('runs hata:themes-link through the Artisan runner', function () {
        $fake = fakeThemesArtisan();
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)->call('linkAssets');

        expect($fake->calls)->toBe(['hata:themes-link']);
    });

    it('says calmly that the app serves the files when no link could be made', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);
        fakeThemesArtisan(exitCode: 1);
        $this->actingAs(themesManager());

        Livewire::test(ThemesPage::class)
            ->call('linkAssets')
            ->assertNotDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger')
            ->assertSee(__('hata::themes.links.served_by_app'));
    });
});

test('theme cards keep one fixed width and wrap onto the next row', function () {
    $this->actingAs(themesManager());

    expect(Livewire::test(ThemesPage::class)->html())
        ->toContain('data-test="list-grid"')
        ->toContain('grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 22rem))');
});
