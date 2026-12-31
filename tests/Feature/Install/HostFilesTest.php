<?php

use Hata\Support\Install\HostFiles;
use Hata\Support\Install\HostFileStatus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * A temporary copy of a file of Laravel 13's skeleton (tests/fixtures/host), optionally rewritten first.
 */
function hostFile(string $relative, ?Closure $rewrite = null): string
{
    $path = test()->hostDirectory.'/'.basename($relative);
    $source = File::get(dirname(__DIR__, 2).'/fixtures/host/'.$relative);
    File::put($path, $rewrite ? $rewrite($source) : $source);

    return $path;
}

beforeEach(function () {
    $this->hostDirectory = sys_get_temp_dir().'/hata-host-files-'.Str::random(8);
    File::ensureDirectoryExists($this->hostDirectory);
});

afterEach(function () {
    File::deleteDirectory($this->hostDirectory);
});

/**
 * Runs an edit twice: the first run changes the file into `$expected`, the second leaves it byte-identical.
 */
function expectEditedOnceInto(string $path, Closure $edit, string $expected): void
{
    expect($edit($path)->status)->toBe(HostFileStatus::Changed)
        ->and(File::get($path))->toBe($expected);

    expect($edit($path)->status)->toBe(HostFileStatus::AlreadyDone)
        ->and(File::get($path))->toBe($expected);
}

/**
 * An edit that does not recognize the file leaves it untouched and returns the lines to add by hand.
 */
function expectLeftUntouched(string $path, Closure $edit, string $line): void
{
    $before = File::get($path);
    $result = $edit($path);

    expect($result->status)->toBe(HostFileStatus::Unrecognized)
        ->and($result->lines)->toContain($line)
        ->and(File::get($path))->toBe($before);
}

describe('addUserTrait', function () {
    it('makes the skeleton user an admin user', function () {
        $path = hostFile('app/Models/User.php');
        $skeleton = File::get($path);

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->addUserTrait($file), str_replace(
            [
                "use Database\\Factories\\UserFactory;\n",
                "class User extends Authenticatable\n",
                'use HasFactory, Notifiable;',
            ],
            [
                "use Database\\Factories\\UserFactory;\nuse Hata\\Contracts\\HataUser;\nuse Hata\\Models\\Concerns\\IsHataUser;\n",
                "class User extends Authenticatable implements HataUser\n",
                'use HasFactory, IsHataUser, Notifiable;',
            ],
            $skeleton,
        ));
    });

    it('keeps the interfaces the user already implements', function () {
        $path = hostFile('app/Models/User.php', fn (string $source) => str_replace(
            ["// use Illuminate\\Contracts\\Auth\\MustVerifyEmail;\n", "class User extends Authenticatable\n"],
            ['', "class User extends Authenticatable implements MustVerifyEmail\n"],
            $source,
        ));

        app(HostFiles::class)->addUserTrait($path);

        expect(File::get($path))->toContain("class User extends Authenticatable implements MustVerifyEmail, HataUser\n");
    });

    it('leaves a user that extends another class alone', function () {
        $path = hostFile('app/Models/User.php', fn (string $source) => str_replace(
            'class User extends Authenticatable',
            'class User extends BaseUser',
            $source,
        ));

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->addUserTrait($file), 'use Hata\Models\Concerns\IsHataUser;');
    });
});

describe('removeWelcomeRoute', function () {
    it('removes the skeleton\'s welcome route', function () {
        $path = hostFile('routes/web.php');

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->removeWelcomeRoute($file), "<?php\n");
    });

    it('keeps the site\'s other routes and their import', function () {
        $path = hostFile('routes/web.php', fn (string $source) => $source."\nRoute::get('/contact', fn () => 'contact');\n");

        app(HostFiles::class)->removeWelcomeRoute($path);

        expect(File::get($path))->toBe("<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/contact', fn () => 'contact');\n");
    });

    it('leaves a changed welcome route alone', function () {
        $path = hostFile('routes/web.php', fn (string $source) => str_replace("view('welcome')", "view('welcome', ['year' => 2026])", $source));

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->removeWelcomeRoute($file), "return view('welcome');");
    });
});

describe('removeStockRobots', function () {
    it('deletes the stock file, whatever its line endings and trailing newline', function (string $contents) {
        $path = hostFile('public/robots.txt', fn () => $contents);

        expect(app(HostFiles::class)->removeStockRobots($path)->status)->toBe(HostFileStatus::Changed)
            ->and(File::exists($path))->toBeFalse();
    })->with([
        'unix' => "User-agent: *\nDisallow:\n",
        'crlf' => "User-agent: *\r\nDisallow:\r\n",
        'no newline' => "User-agent: *\nDisallow:",
        'extra blank lines' => "User-agent: *\nDisallow:\n\n\n",
    ]);

    it('keeps a changed file and prints the line to add', function () {
        $path = hostFile('public/robots.txt', fn () => "User-agent: *\nDisallow: /private\n");

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->removeStockRobots($file), 'Sitemap: '.url('sitemap.xml'));
    });

    it('has nothing to do without the file', function () {
        $path = $this->hostDirectory.'/robots.txt';

        expect(app(HostFiles::class)->removeStockRobots($path)->status)->toBe(HostFileStatus::AlreadyDone);
    });
});

describe('addHostDefaults', function () {
    it('adds the starter kit\'s defaults to the skeleton provider', function () {
        $path = hostFile('app/Providers/AppServiceProvider.php');

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->addHostDefaults($file), <<<'PHP'
            <?php

            namespace App\Providers;

            use Carbon\CarbonImmutable;
            use Illuminate\Support\Facades\Date;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Support\ServiceProvider;
            use Illuminate\Validation\Rules\Password;

            class AppServiceProvider extends ServiceProvider
            {
                /**
                 * Register any application services.
                 */
                public function register(): void
                {
                    //
                }

                /**
                 * Bootstrap any application services.
                 */
                public function boot(): void
                {
                    $this->configureDefaults();
                }

                /**
                 * Configure default behaviors for production-ready applications.
                 */
                protected function configureDefaults(): void
                {
                    Date::use(CarbonImmutable::class);

                    DB::prohibitDestructiveCommands(
                        app()->isProduction(),
                    );

                    Password::defaults(fn (): ?Password => app()->isProduction()
                        ? Password::min(12)
                            ->mixedCase()
                            ->letters()
                            ->numbers()
                            ->symbols()
                            ->uncompromised()
                        : null,
                    );
                }
            }

            PHP);
    });

    it('calls the defaults before the provider\'s own boot code', function () {
        $path = hostFile('app/Providers/AppServiceProvider.php', fn (string $source) => preg_replace(
            '/(public function boot\(\): void\n    \{\n)        \/\/\n/',
            "$1        Model::preventLazyLoading();\n",
            $source,
        ));

        app(HostFiles::class)->addHostDefaults($path);

        expect(File::get($path))->toContain("    {\n        \$this->configureDefaults();\n        Model::preventLazyLoading();\n    }\n");
    });

    it('leaves a provider without the skeleton\'s boot method alone', function () {
        $path = hostFile('app/Providers/AppServiceProvider.php', fn (string $source) => str_replace('public function boot(): void', 'public function boot()', $source));

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->addHostDefaults($file), 'Date::use(CarbonImmutable::class);');
    });
});

describe('addSeederCall', function () {
    it('replaces the skeleton\'s test user with Hata\'s seeding', function () {
        $path = hostFile('database/seeders/DatabaseSeeder.php');

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->addSeederCall($file), <<<'PHP'
            <?php

            namespace Database\Seeders;

            use Hata\Database\Seeders\HataSeeder;
            use Illuminate\Database\Seeder;

            class DatabaseSeeder extends Seeder
            {
                /**
                 * Seed the application's database.
                 */
                public function run(): void
                {
                    $this->call(HataSeeder::class);
                }
            }

            PHP);
    });

    it('calls Hata\'s seeding before the site\'s own', function () {
        $path = hostFile('database/seeders/DatabaseSeeder.php', fn (string $source) => str_replace(
            ["use Illuminate\\Database\\Console\\Seeds\\WithoutModelEvents;\n", "    use WithoutModelEvents;\n\n", "'Test User'"],
            ['', '', "'Site Owner'"],
            $source,
        ));

        app(HostFiles::class)->addSeederCall($path);

        expect(File::get($path))->toContain("    {\n        \$this->call(HataSeeder::class);\n        // User::factory(10)->create();\n");
    });

    it('leaves a changed seeder that runs without model events alone', function () {
        $path = hostFile('database/seeders/DatabaseSeeder.php', fn (string $source) => str_replace("'Test User'", "'Site Owner'", $source));

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->addSeederCall($file), '$this->call(HataSeeder::class);');
    });
});

describe('ensureAssetsPublishScript', function () {
    it('adds Hata\'s publish after package:discover and view:clear after the skeleton\'s asset publish, keeping the rest of the file', function () {
        $path = hostFile('composer.json');
        $skeleton = File::get($path);

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->ensureAssetsPublishScript($file), str_replace(
            [
                "            \"@php artisan package:discover --ansi\"\n",
                "            \"@php artisan vendor:publish --tag=laravel-assets --ansi --force\"\n",
            ],
            [
                "            \"@php artisan package:discover --ansi\",\n            \"@php artisan vendor:publish --tag=hata-assets --force --ansi\"\n",
                "            \"@php artisan vendor:publish --tag=laravel-assets --ansi --force\",\n            \"@php artisan view:clear --ansi\"\n",
            ],
            $skeleton,
        ));
    });

    it('puts Hata\'s publish right after package:discover when other commands follow it', function () {
        $path = hostFile('composer.json', fn (string $source) => str_replace(
            "            \"@php artisan package:discover --ansi\"\n",
            "            \"@php artisan package:discover --ansi\",\n            \"@php artisan filament:upgrade\"\n",
            $source,
        ));

        expect(app(HostFiles::class)->ensureAssetsPublishScript($path)->status)->toBe(HostFileStatus::Changed)
            ->and(json_decode(File::get($path), true)['scripts']['post-autoload-dump'])->toBe([
                'Illuminate\\Foundation\\ComposerScripts::postAutoloadDump',
                '@php artisan package:discover --ansi',
                '@php artisan vendor:publish --tag=hata-assets --force --ansi',
                '@php artisan filament:upgrade',
            ]);
    });

    it('accepts scripts written as a single string', function () {
        $path = hostFile('composer.json', function (string $source) {
            $data = json_decode($source, true);
            $data['scripts']['post-autoload-dump'] = '@php artisan package:discover --ansi';
            $data['scripts']['post-update-cmd'] = '@php artisan view:clear --ansi';

            return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        });

        expect(app(HostFiles::class)->ensureAssetsPublishScript($path)->status)->toBe(HostFileStatus::Changed);

        $scripts = json_decode(File::get($path), true)['scripts'];

        expect($scripts['post-autoload-dump'])->toBe([
            '@php artisan package:discover --ansi',
            '@php artisan vendor:publish --tag=hata-assets --force --ansi',
        ])
            ->and($scripts['post-update-cmd'])->toBe([
                '@php artisan view:clear --ansi',
                '@php artisan vendor:publish --tag=laravel-assets --ansi --force',
            ])
            ->and(app(HostFiles::class)->ensureAssetsPublishScript($path)->status)->toBe(HostFileStatus::AlreadyDone);
    });

    it('adds the commands to a composer.json without post-update-cmd or post-autoload-dump', function () {
        $path = hostFile('composer.json', function (string $source) {
            $data = json_decode($source, true);
            unset($data['scripts']['post-update-cmd'], $data['scripts']['post-autoload-dump']);

            return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        });

        expect(app(HostFiles::class)->ensureAssetsPublishScript($path)->status)->toBe(HostFileStatus::Changed);

        $data = json_decode(File::get($path), true);

        expect($data['scripts']['post-update-cmd'])->toBe([
            '@php artisan vendor:publish --tag=laravel-assets --ansi --force',
            '@php artisan view:clear --ansi',
        ])
            ->and($data['scripts']['post-autoload-dump'])->toBe(['@php artisan vendor:publish --tag=hata-assets --force --ansi'])
            ->and($data['scripts']['setup'])->toHaveCount(6);
    });

    it('leaves a composer.json it cannot read alone', function () {
        $path = hostFile('composer.json', fn (string $source) => str_replace('"scripts": {', '"scripts": {,', $source));

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->ensureAssetsPublishScript($file), '"@php artisan vendor:publish --tag=hata-assets --force --ansi"');
    });

    it('leaves a composer.json whose post-autoload-dump is not a list of commands alone', function () {
        $path = hostFile('composer.json', fn (string $source) => str_replace(
            "\"post-autoload-dump\": [\n            \"Illuminate\\\\Foundation\\\\ComposerScripts::postAutoloadDump\",\n            \"@php artisan package:discover --ansi\"\n        ]",
            '"post-autoload-dump": {"discover": "@php artisan package:discover --ansi"}',
            $source,
        ));

        expect(File::get($path))->toContain('"post-autoload-dump": {');

        expectLeftUntouched($path, fn (string $file) => app(HostFiles::class)->ensureAssetsPublishScript($file), '"@php artisan view:clear --ansi"');
    });
});

describe('addHataProvider', function () {
    it('writes the admin provider and lists it', function () {
        $providers = hostFile('bootstrap/providers.php');
        $provider = $this->hostDirectory.'/HataProvider.php';

        $result = app(HostFiles::class)->addHataProvider($provider, $providers);

        expect($result->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($provider))->toContain('class HataProvider extends ServiceProvider', 'php artisan hata:admin', 'docs/specs/admin-extensions.md')
            ->and(File::get($providers))->toBe("<?php\n\nuse App\\Providers\\AppServiceProvider;\nuse App\\Providers\\HataProvider;\n\nreturn [\n    AppServiceProvider::class,\n    HataProvider::class,\n];\n")
            ->and(substr_count(File::get($providers), 'HataProvider::class'))->toBe(1);

        exec('php -l '.escapeshellarg($provider).' 2>&1', $output, $code);
        expect($code)->toBe(0, implode("\n", $output));

        foreach (['Hata\\Hata', 'Hata\\Support\\Admin\\AdminMenuItem', 'Hata\\Support\\Admin\\TopbarItem', 'Hata\\Widgets\\WidgetEntry', 'Hata\\Support\\Admin\\Forms\\FormCard', 'Hata\\Actions\\Action', 'Hata\\Actions\\BulkAction', 'Hata\\Support\\Admin\\Lists\\TableColumn', 'Hata\\Support\\Admin\\Lists\\TableFilter'] as $imported) {
            expect(File::get($provider))->toContain("use {$imported};")
                ->and(class_exists($imported))->toBeTrue();
        }

        $uncommented = preg_replace('/^(\s*)\/\/ (?=Hata::|    |\)\);|\]\);)/m', '$1', File::get($provider));
        expect($uncommented)->toContain('Hata::columns(', 'Hata::filters(', 'Hata::recordActions(', 'Hata::bulkActions(', 'Hata::formCards(', 'Hata::globalFields()')
            ->not->toContain('// Hata::columns(');
        $copy = $this->hostDirectory.'/Uncommented.php';
        File::put($copy, $uncommented);
        exec('php -l '.escapeshellarg($copy).' 2>&1', $lintOutput, $lintCode);
        expect($lintCode)->toBe(0, implode("\n", $lintOutput));

        $again = app(HostFiles::class)->addHataProvider($provider, $providers);
        expect($again->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(substr_count(File::get($providers), 'HataProvider::class'))->toBe(1);
    });

    it('leaves an existing provider untouched', function () {
        $providers = hostFile('bootstrap/providers.php');
        $provider = $this->hostDirectory.'/HataProvider.php';
        File::put($provider, "<?php\n// the site's own\n");

        app(HostFiles::class)->addHataProvider($provider, $providers);

        expect(File::get($provider))->toBe("<?php\n// the site's own\n")
            ->and(File::get($providers))->toContain('HataProvider::class');
    });

    it('prints a by-hand line for an unrecognized providers file', function () {
        $providers = hostFile('bootstrap/providers.php', fn (string $source) => str_replace('];', "    // custom\n];", $source));
        $provider = $this->hostDirectory.'/HataProvider.php';
        $before = File::get($providers);

        $result = app(HostFiles::class)->addHataProvider($provider, $providers);

        expect($result->status)->toBe(HostFileStatus::Unrecognized)
            ->and($result->lines)->toContain('use App\\Providers\\HataProvider;', 'HataProvider::class,')
            ->and(File::get($providers))->toBe($before);
    });

    it('recognizes the fully qualified shape', function () {
        $providers = $this->hostDirectory.'/providers.php';
        File::put($providers, "<?php\n\nreturn [\n    App\\Providers\\AppServiceProvider::class,\n];\n");
        $provider = $this->hostDirectory.'/HataProvider.php';

        $result = app(HostFiles::class)->addHataProvider($provider, $providers);

        expect($result->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($providers))->toBe("<?php\n\nreturn [\n    App\\Providers\\AppServiceProvider::class,\n    App\\Providers\\HataProvider::class,\n];\n");

        $after = File::get($providers);
        expect(app(HostFiles::class)->addHataProvider($provider, $providers)->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(File::get($providers))->toBe($after);
    });

    it('leaves the import shape byte-identical on a second run', function () {
        $providers = hostFile('bootstrap/providers.php');
        $provider = $this->hostDirectory.'/HataProvider.php';

        app(HostFiles::class)->addHataProvider($provider, $providers);
        $after = File::get($providers);

        expect(app(HostFiles::class)->addHataProvider($provider, $providers)->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(File::get($providers))->toBe($after);
    });

    it('does not guess at a short entry that is not imported', function () {
        $providers = hostFile('bootstrap/providers.php', fn (string $source) => str_replace('];', "    HataProvider::class,\n];", $source));
        $before = File::get($providers);

        $result = app(HostFiles::class)->addHataProvider($this->hostDirectory.'/HataProvider.php', $providers);

        expect($result->status)->toBe(HostFileStatus::Unrecognized)
            ->and(File::get($providers))->toBe($before);
    });

    it('does not list a provider it could not write', function () {
        $providers = hostFile('bootstrap/providers.php');
        $before = File::get($providers);
        File::put($this->hostDirectory.'/blocker', 'x');

        $result = app(HostFiles::class)->addHataProvider($this->hostDirectory.'/blocker/HataProvider.php', $providers);

        expect($result->status)->toBe(HostFileStatus::Unrecognized)
            ->and(File::get($providers))->toBe($before);
    });
});

describe('addAdminCss', function () {
    it('writes the stub once and never over a file of the site\'s own', function () {
        $path = test()->hostDirectory.'/resources/css/admin.css';

        expect(app(HostFiles::class)->addAdminCss($path)->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($path))->toBe(File::get(Hata\Hata::path('stubs/admin-css.stub')));

        File::put($path, '/* mine */');

        expect(app(HostFiles::class)->addAdminCss($path)->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(File::get($path))->toBe('/* mine */');
    });
});

describe('addDeployScript', function () {
    it('writes an executable script once and never over a file of the site\'s own', function () {
        $path = test()->hostDirectory.'/deploy.sh';

        expect(app(HostFiles::class)->addDeployScript($path)->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($path))->toBe(File::get(Hata\Hata::path('stubs/deploy.sh')))
            ->and(is_executable($path))->toBeTrue();

        File::put($path, '# mine');

        expect(app(HostFiles::class)->addDeployScript($path)->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(File::get($path))->toBe('# mine');
    });
});

describe('addPanelCss', function () {
    it('writes the panel stub once and never over a file of the site\'s own', function () {
        $path = test()->hostDirectory.'/resources/css/panels/partners.css';

        expect(app(HostFiles::class)->addPanelCss($path)->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($path))->toBe(File::get(Hata\Hata::path('stubs/panel-css.stub')));

        File::put($path, '/* mine */');

        expect(app(HostFiles::class)->addPanelCss($path)->status)->toBe(HostFileStatus::AlreadyDone)
            ->and(File::get($path))->toBe('/* mine */');
    });

    it('reaches from resources/css/panels the same files the admin stub reaches from resources/css', function () {
        $resolve = function (string $stub, string $folder): array {
            preg_match_all("~@(?:import|source) '(\\.\\.[^']+)'~", File::get(Hata\Hata::path("stubs/{$stub}")), $matches);

            return array_map(function (string $relative) use ($folder): string {
                $parts = explode('/', $folder);

                foreach (explode('/', $relative) as $segment) {
                    $segment === '..' ? array_pop($parts) : $parts[] = $segment;
                }

                return implode('/', $parts);
            }, $matches[1]);
        };

        $admin = $resolve('admin-css.stub', 'resources/css');

        expect($admin)->toContain('vendor/sliusardev/hata/resources/theme-tokens.css', 'app/Hata', 'resources/views/hata', 'resources/views/vendor/hata')
            ->and($resolve('panel-css.stub', 'resources/css/panels'))->toBe($admin);
    });
});

it('references Hata\'s theme tokens from a file the package archive ships', function () {
    preg_match("~@import '\\.\\./\\.\\./vendor/sliusardev/hata/([^']+)' theme\\(reference\\);~", File::get(Hata\Hata::path('stubs/admin-css.stub')), $import);
    $file = $import[1] ?? '';

    exec('git -C '.escapeshellarg(Hata\Hata::path()).' check-attr export-ignore -- '.escapeshellarg($file), $attributes);

    expect($file)->toBe('resources/theme-tokens.css')
        ->and(Hata\Hata::path($file))->toBeFile()
        ->and(File::get(Hata\Hata::path($file)))->toContain('@theme {', '--color-accent:', '--color-sidebar:')->not->toContain('@layer')
        ->and(implode("\n", $attributes))->toEndWith('export-ignore: unspecified');
});

describe('addViteInput', function () {
    it('adds any entry, a panel\'s CSS beside the admin\'s, once', function () {
        $path = hostFile('vite.config.js');
        $skeleton = File::get($path);
        app(HostFiles::class)->addViteInput($path, HostFiles::ADMIN_CSS);

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->addViteInput($file, 'resources/css/panels/partners.css'), str_replace(
            "input: ['resources/css/app.css', 'resources/js/app.js'],",
            "input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/css/panels/partners.css'],",
            $skeleton,
        ));

        $missing = app(HostFiles::class)->addViteInput(test()->hostDirectory.'/none.js', 'resources/css/panels/partners.css');

        expect($missing->status)->toBe(HostFileStatus::Unrecognized)->and($missing->lines)->toContain("'resources/css/panels/partners.css',");
    });

    it('adds the entry to the input list of the skeleton, in its quotes and layout', function (string $input, string $expected) {
        $path = hostFile('vite.config.js', fn (string $source) => str_replace("input: ['resources/css/app.css', 'resources/js/app.js'],", $input, $source));
        $skeleton = File::get($path);

        expectEditedOnceInto($path, fn (string $file) => app(HostFiles::class)->addViteInput($file, HostFiles::ADMIN_CSS), str_replace($input, $expected, $skeleton));
    })->with([
        'one line' => [
            "input: ['resources/css/app.css', 'resources/js/app.js'],",
            "input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css'],",
        ],
        'double quotes' => [
            'input: ["resources/css/app.css", "resources/js/app.js"],',
            'input: ["resources/css/app.css", "resources/js/app.js", "resources/css/admin.css"],',
        ],
        'one per line' => [
            "input: [\n                'resources/css/app.css',\n                'resources/js/app.js',\n            ],",
            "input: [\n                'resources/css/app.css',\n                'resources/js/app.js',\n                'resources/css/admin.css',\n            ],",
        ],
        'one per line, no trailing comma' => [
            "input: [\n                'resources/css/app.css',\n                'resources/js/app.js'\n            ],",
            "input: [\n                'resources/css/app.css',\n                'resources/js/app.js',\n                'resources/css/admin.css'\n            ],",
        ],
    ]);

    it('leaves a config it cannot read for certain untouched, with the line to add', function (Closure $rewrite) {
        expectLeftUntouched(hostFile('vite.config.js', $rewrite), fn (string $file) => app(HostFiles::class)->addViteInput($file, HostFiles::ADMIN_CSS), "'resources/css/admin.css'");
    })->with([
        'input from a variable' => [fn (string $source) => str_replace("input: ['resources/css/app.css', 'resources/js/app.js'],", 'input: entries,', $source)],
        'a single string' => [fn (string $source) => str_replace("input: ['resources/css/app.css', 'resources/js/app.js'],", "input: 'resources/js/app.js',", $source)],
        'two laravel() calls' => [fn (string $source) => $source."\nlaravel({ input: ['resources/js/other.js'] });\n"],
        'a computed entry' => [fn (string $source) => str_replace("'resources/js/app.js']", '...pages]', $source)],
    ]);

    it('reports a missing config with the line to add', function () {
        $result = app(HostFiles::class)->addViteInput(test()->hostDirectory.'/vite.config.js', HostFiles::ADMIN_CSS);

        expect($result->status)->toBe(HostFileStatus::Unrecognized)->and($result->lines)->toContain("'resources/css/admin.css'");
    });

    it('does not take the path inside a comment for the entry, and adds the entry', function (string $comment) {
        $path = hostFile('vite.config.js', fn (string $source) => $comment."\n".$source);

        expect(app(HostFiles::class)->addViteInput($path, HostFiles::ADMIN_CSS)->status)->toBe(HostFileStatus::Changed)
            ->and(File::get($path))->toStartWith($comment."\n")
            ->toContain("input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css'],");
    })->with([
        'a line comment' => ["// input: ['resources/css/admin.css'] comes later"],
        'a block comment' => ["/*\n * 'resources/css/admin.css' is added by hata:install\n */"],
    ]);
});

describe('registerAdminCss', function () {
    it('finds the registration in the written provider and asks for it in a provider of the site\'s own, never editing it', function () {
        $path = test()->hostDirectory.'/HataProvider.php';
        File::put($path, File::get(Hata\Hata::path('stubs/hata-provider.stub')));

        expect(app(HostFiles::class)->registerAdminCss($path)->status)->toBe(HostFileStatus::AlreadyDone);

        foreach ([
            "Hata::assets()->add('build', ['resources/js/admin.js', 'resources/css/admin.css']);",
            "Hata::assets()\n    ->add(\n        'public-build',\n        [\"resources/css/admin.css\"],\n    );",
            "#[\\Override]\nHata::assets()->add('build', ['resources/css/admin.css']);",
        ] as $line) {
            File::put($path, "<?php\n\nclass HataProvider { public function boot(): void { {$line} } }\n");
            expect(app(HostFiles::class)->registerAdminCss($path)->status)->toBe(HostFileStatus::AlreadyDone);
        }

        // commented out, or the path elsewhere, is not a registration
        foreach (["# Hata::assets()->add('build', ['resources/css/admin.css']);", "// Hata::assets()->add('build', ['resources/css/admin.css']);", "/* Hata::assets()->add('build', ['resources/css/admin.css']); */", "\$css = 'resources/css/admin.css';"] as $line) {
            File::put($path, "<?php\n\nclass HataProvider { public function boot(): void { {$line} } }\n");
            expect(app(HostFiles::class)->registerAdminCss($path)->status)->toBe(HostFileStatus::Unrecognized);
        }

        $own = "<?php\n\nclass HataProvider {}\n";
        File::put($path, $own);
        $result = app(HostFiles::class)->registerAdminCss($path);

        expect($result->status)->toBe(HostFileStatus::Unrecognized)
            ->and($result->lines)->toContain("Hata::assets()->add('build', ['resources/css/admin.css']);")
            ->and(File::get($path))->toBe($own);
    });
});
