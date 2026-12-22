<?php

use Hata\Actions\Resources\SaveRecord;
use Hata\Content\Types\HomeType;
use Hata\Contracts\HataUser;
use Hata\Database\Seeders\RoleSeeder;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\RowsField;
use Hata\Forms\RowsPath;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\NewTranslation;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Media\DirectServing;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Container\Container;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\BrowserTestCase;
use Tests\Fixtures\CustomAdminPathTestCase;
use Tests\Fixtures\PanelsTestCase;
use Tests\Fixtures\RecordingDisk;
use Tests\Fixtures\SeoRoutesOffTestCase;
use Tests\TestCase;

/*
 * A list's row action (`add`, `delete`, `clone`, `reorder`, `collapse`) as its buttons mount it: the runner's
 * `field` placement at the list's path in the page form. An int `$item` names the item at that index now (its key; a
 * relationship Repeater's rows are named by their index), a string its key.
 */
Testable::macro('rowAction', function (string $name, string $path, int|string|null $item = null, array $arguments = []): Testable {
    /** @var Testable $this */
    if ($item !== null) {
        $component = $this->instance();
        $list = RowsPath::resolve($component->form, $component->data, $path);
        $arguments['item'] = is_string($item) || $list === null
            ? $item
            : ($list->field->items(data_get($component->data, $list->statePath))[$item][RowsField::ROW_KEY] ?? 'no-item-'.$item);
    }

    return $this->call('mountAction', $name, $arguments, ['placement' => 'field', 'form' => 'data', 'path' => $path]);
});

require_once __DIR__.'/fixtures/RecordingDisk.php';
require_once __DIR__.'/fixtures/ProductsType.php';
require_once __DIR__.'/fixtures/BrandsType.php';
require_once __DIR__.'/fixtures/Content/LeanPostsType.php';
require_once __DIR__.'/fixtures/CustomAdminPathTestCase.php';
require_once __DIR__.'/fixtures/ShopSettingsPage.php';
require_once __DIR__.'/fixtures/SeoRoutesOffTestCase.php';
require_once __DIR__.'/fixtures/PanelsTestCase.php';
require_once __DIR__.'/fixtures/BrowserTestCase.php';
require_once __DIR__.'/fixtures/Registry/FakeEntry.php';
require_once __DIR__.'/fixtures/Registry/FakeRegistry.php';
require_once __DIR__.'/fixtures/Widgets/BrokenWidget.php';
require_once __DIR__.'/fixtures/Widgets/HelloWidget.php';
require_once __DIR__.'/fixtures/Lists/ArchiveHandler.php';
require_once __DIR__.'/fixtures/RelationManagers/helpers.php';

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// An application whose admin path is set before Hata's routes load: a test file cannot change the case it runs on.
pest()->extend(CustomAdminPathTestCase::class)
    ->use(RefreshDatabase::class)
    ->in('AdminPath');

// The sitemap and robots.txt routes are switched off in the config before the routes load, for the same reason.
pest()->extend(SeoRoutesOffTestCase::class)
    ->use(RefreshDatabase::class)
    ->in('SeoRoutesOff');

// A second panel (`partners`) listed in the config before Hata's routes load.
pest()->extend(PanelsTestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Panels');

// A real browser against the application served in this process (Pest's browser plugin, Playwright); a suite of its
// own, outside the default run: `vendor/bin/pest --testsuite=Browser`.
pest()->extend(BrowserTestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Browser');

// Install tests build the schema themselves (as a host's `migrate` would), so they run without RefreshDatabase.
pest()->extend(TestCase::class)
    ->in('Install');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Create the registered permissions and the system roles, as HataSeeder does.
 *
 * Over empty tables (nearly every test) the same rows are written in five queries instead of the command's and the
 * seeder's ~120 (about 60 ms a test, minutes a run); SeedRolesAndPermissionsTest holds the two paths equal. Over
 * tables that already hold rows the command and the seeder run themselves.
 */
function seedRolesAndPermissions(): void
{
    $tables = config('permission.table_names');

    if (DB::table($tables['permissions'])->exists() || DB::table($tables['roles'])->exists()) {
        seedRolesAndPermissionsThroughSeeder();

        return;
    }

    $registry = app(PermissionRegistry::class);
    $declared = $registry->all();
    $grantable = array_values(array_diff($declared, config('hata.permissions.reserved', [])));
    $now = now();
    $row = fn (string $name): array => ['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now];

    DB::table($tables['permissions'])->insert(array_map($row, $declared));
    DB::table($tables['roles'])->insert(array_map(
        fn (SystemRole $role): array => [...$row($role->value), 'is_system' => true],
        SystemRole::cases(),
    ));

    $permissionIds = DB::table($tables['permissions'])->pluck('id', 'name');
    $roleIds = DB::table($tables['roles'])->pluck('id', 'name');
    $grants = [];

    foreach (SystemRole::cases() as $role) {
        $defaults = config("hata.permissions.roles.{$role->value}", []);
        $permissions = in_array('*', $defaults, true) ? $grantable : array_intersect($defaults, $declared);

        foreach (array_unique($permissions) as $permission) {
            $grants[] = ['permission_id' => $permissionIds[$permission], 'role_id' => $roleIds[$role->value]];
        }
    }

    if ($grants !== []) {
        DB::table($tables['role_has_permissions'])->insert($grants);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/**
 * The way a site seeds them: `hata:permissions-sync`, then RoleSeeder.
 */
function seedRolesAndPermissionsThroughSeeder(): void
{
    test()->artisan('hata:permissions-sync');
    test()->seed(RoleSeeder::class);
}

/**
 * Bytes of a generated test image (GD). $format is one of jpg, png, webp, gif.
 */
function makeImage(string $format = 'jpg', int $width = 800, int $height = 600): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 60, 60));

    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        'gif' => imagegif($image),
        default => imagejpeg($image),
    };

    return (string) ob_get_clean();
}

/**
 * Insert a minimal EXIF (APP1) segment right after the SOI marker of a JPEG.
 */
function withExif(string $jpeg): string
{
    $payload = "Exif\0\0"."II*\0\x08\0\0\0\0\0";

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

/**
 * Bytes of a hand-built 2-frame animated GIF (two graphic control extension blocks).
 */
function animatedGif(): string
{
    $frame = "\x21\xF9\x04\x00\x0A\x00\x00\x00"
        ."\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00"
        ."\x02\x02\x44\x01\x00";

    return "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF"
        ."\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00"
        .$frame.$frame."\x3B";
}

/**
 * An uploaded file with the given name and content. Backed by a real temp file, so
 * getMimeType() sniffs the content (UploadedFile::fake() reports the MIME from the extension).
 */
function uploadedImage(string $name, string $bytes): UploadedFile
{
    static $registered = false;
    static $paths = [];

    if (! $registered) {
        register_shutdown_function(function () use (&$paths): void {
            array_map(fn (string $path) => @unlink($path), $paths);
        });
        $registered = true;
    }

    $path = tempnam(sys_get_temp_dir(), 'upl');
    $paths[] = $path;
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * A media row with its three files written to the faked disk.
 *
 * @param  array<string, mixed>  $attributes
 */
function mediaWithFiles(array $attributes = []): Media
{
    $media = Media::factory()->create($attributes + [
        'original_path' => 'media/originals/x'.uniqid().'.jpg',
        'thumb_path' => 'media/thumbs/x'.uniqid().'.webp',
    ]);

    foreach ([$media->path, $media->original_path, $media->thumb_path] as $path) {
        Storage::disk('local')->put($path, 'data');
    }

    return $media;
}

/**
 * Fake a cloud disk: the disk keeps a non-local driver in the config (so MediaDisks::isCloud() is true) and its
 * objects live in a faked local folder that records the options each object was written with.
 */
function fakeCloudDisk(string $disk = 's3'): RecordingDisk
{
    config(["filesystems.disks.{$disk}.driver" => 's3']);

    /** @var FilesystemAdapter $fake */
    $fake = Storage::fake($disk);
    $recording = new RecordingDisk($fake->getDriver(), $fake->getAdapter(), $fake->getConfig());
    Storage::set($disk, $recording);

    return $recording;
}

/**
 * Make the site's media disk the public one: raster images go to the faked `public` disk, originals, SVG and
 * documents to the faked `local` one.
 */
function usePublicMediaDisk(bool $direct = false): void
{
    Storage::fake('public');
    Storage::fake('local');
    config(['hata.media.disk' => 'public']);

    if ($direct) {
        DirectServing::fake();
    }
}

/**
 * A themes folder of its own for a test that needs manifests the shared fixtures do not have.
 *
 * @param  array<string, string>  $manifests  key => the PHP source of its theme.php
 */
function useThemesFolder(array $manifests): void
{
    $path = sys_get_temp_dir().'/hata-themes-'.getmypid().'-'.bin2hex(random_bytes(4));

    foreach ($manifests as $key => $source) {
        File::ensureDirectoryExists("{$path}/{$key}");
        File::put("{$path}/{$key}/theme.php", $source);
    }

    config(['hata.themes.path' => $path]);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
}

/**
 * The array with the keys of every map in it sorted, for comparing stored JSON: MySQL's JSON column keeps
 * its own key order. Lists keep their order, so a comparison stays strict on the order of rows and items.
 *
 * @param  array<array-key, mixed>  $value
 * @return array<array-key, mixed>
 */
function keysSorted(array $value): array
{
    if (! array_is_list($value)) {
        ksort($value);
    }

    return array_map(fn (mixed $item): mixed => is_array($item) ? keysSorted($item) : $item, $value);
}

/**
 * For `assertNotified()` / `assertNotNotified()`: a toast with this status and, when given, this title (the toast's one
 * line, what Hata's own toasts carry).
 *
 * @return Closure(array<string, mixed>): bool
 */
function toastOf(string $status, ?string $title = null): Closure
{
    return fn (array $notification): bool => ($notification['status'] ?? null) === $status
        && ($title === null || ($notification['title'] ?? null) === $title);
}

/**
 * Tells a second application that the test's transaction is open on the connection it was given, as `RefreshDatabase`
 * told the first: a transaction of the code is then a savepoint, and what waits for its commit runs after it.
 */
function joinTestTransaction(Application $app, int $level): void
{
    if ($level === 0) {
        return;
    }

    $connection = $app->make('db')->connection();
    $manager = new DatabaseTransactionsManager([$connection->getName()]);
    $app->instance('db.transactions', $manager);
    $connection->setTransactionManager($manager);
    $manager->begin($connection->getName(), $level);

    (function () use ($level): void {
        $this->transactions = $level;
    })->call($connection);
}

/**
 * Runs the test against a second application booted with the module providers after Hata's (so their pages get their
 * routes), over this test's database, and puts the first one back after.
 *
 * @param  list<class-string>  $providers
 */
function withClusterModules(TestCase $case, array $providers, Closure $test): void
{
    (function () use ($providers, $test): void {
        $original = $this->app;
        $pdo = DB::connection()->getPdo();
        $level = DB::connection()->transactionLevel();

        TestCase::$moduleProviders = $providers;

        try {
            $this->app = $this->createApplication();
            $this->app['db']->connection()->setPdo($pdo);
            joinTestTransaction($this->app, $level);
            // The second application read the site settings at boot through a connection of its own, outside this
            // test's transaction: none on MySQL and PostgreSQL (a fresh SQLite memory database has no table, so
            // nothing was kept there). Read them again over the test's connection.
            $this->app['cache']->forget(SiteSettings::CACHE_KEY);
            $this->app->make(SiteSettings::class)->apply();
            $this->app['router']->getRoutes()->refreshNameLookups();

            $test();
        } finally {
            $this->app = $original;
            TestCase::$moduleProviders = [];
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($original);
            Container::setInstance($original);
        }
    })->call($case);
}

/**
 * Runs the test against a second application whose config holds `$config` before its providers boot (a class named
 * in the config that the registries read at boot), over this test's database, and puts the first one back after.
 *
 * @param  array<string, mixed>  $config
 * @param  list<class-string>  $providers  module providers booted after Hata's
 */
function withBootConfig(TestCase $case, array $config, Closure $test, array $providers = []): void
{
    TestCase::$bootConfig = $config;

    try {
        withClusterModules($case, $providers, $test);
    } finally {
        TestCase::$bootConfig = [];
    }
}

/**
 * Saves an entry through the resource engine (`SaveRecord`) from the flat shape content's old save actions took:
 * `slug` goes to the Address card, `status`, `published_at` and `author_id` to the Publication card, a field the type
 * declares `shared()` from `fields` to `shared`, `terms` (ids of any taxonomy) to each taxonomy's Terms field. With
 * `$record` it updates that record (`$locale` other than its own moves it); else it creates one in `$locale`,
 * a translation of `$source` when given.
 *
 * @param  array<string, mixed>  $data
 */
function saveEntry(HataUser $actor, string $type, string $locale, array $data, ?Entry $source = null, ?Entry $record = null): Entry
{
    $contentType = app(ContentTypes::class)->get($type);
    $form = Arr::except($data, ['slug', 'status', 'published_at', 'author_id', 'fields', 'terms', 'locale', 'type']);
    $form['fields'] = [];
    $form['shared'] = [];

    foreach ((array) ($data['fields'] ?? []) as $name => $value) {
        $form[$contentType->field($name)?->isShared === true ? 'shared' : 'fields'][$name] = $value;
    }

    if (array_key_exists('terms', $data)) {
        $ids = array_map('intval', (array) $data['terms']);
        $types = Entry::query()->whereKey($ids)->pluck('type', 'id');

        foreach (app(ContentTypes::class)->taxonomiesOf($type) as $taxonomy) {
            $form['terms_'.$taxonomy->key()] = ['ids' => array_values(array_map('strval', array_keys(array_filter($types->all(), fn (string $of): bool => $of === $taxonomy->key())))), 'new' => []];
        }
    }

    $publication = array_intersect_key($data, array_flip(['status', 'published_at', 'author_id']));
    $publication = $publication !== [] ? ['status' => 'draft', ...$publication] : [];

    /** @var Entry */
    return app(SaveRecord::class)->handle(
        $actor,
        $contentType,
        $record,
        $form,
        translation: $record === null || $record->locale !== $locale ? new NewTranslation($locale, $source) : null,
        publication: $publication !== [] && $contentType->publishesInForm() ? $publication : null,
        address: array_key_exists('slug', $data) ? ['slug' => $data['slug']] : null,
    );
}

/**
 * A home page record (`HomeType`) in the language, published unless `$attributes` says otherwise, joined to the group
 * of the homes when one exists (the type is switched on with `$this->useHomeType()`). Written by the factory, as the
 * save would store it: slug and path `home`.
 *
 * @param  array<string, mixed>  $attributes
 */
function homeRecord(string $locale, array $attributes = []): Entry
{
    $group = Entry::query()->ofType(HomeType::KEY)->value('entry_group_id');

    return Entry::factory()->published()->inLocale($locale)->create([
        'type' => HomeType::KEY,
        'slug' => HomeType::KEY,
        'path' => HomeType::KEY,
        ...($group === null ? [] : ['entry_group_id' => $group]),
        ...$attributes,
    ]);
}
