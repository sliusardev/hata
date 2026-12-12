<?php

use App\Models\User;
use Hata\Actions\Media\CreateStorageLink;
use Hata\Actions\Settings\TestStorageConnection;
use Hata\Exceptions\StorageLinkException;
use Hata\Livewire\Admin\Settings\MediaSettingsPage;
use Hata\Models\Media;
use Hata\Models\Setting;
use Hata\Support\Media\DirectServing;
use Hata\Support\Media\MediaDisks;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create());
});

/**
 * Replace the connection test with one that records the config it got and returns the given result.
 *
 * @param  array<string, mixed>  $result
 */
function fakeMediaPageConnectionTest(array $result = ['ok' => true]): object
{
    $fake = new class($result) extends TestStorageConnection
    {
        /** @var list<array<string, mixed>> */
        public array $calls = [];

        /** @param array<string, mixed> $result */
        public function __construct(private array $result) {}

        public function handle(array $config): array
        {
            $this->calls[] = $config;

            return $this->result;
        }
    };

    app()->instance(TestStorageConnection::class, $fake);

    return $fake;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function s3PageInput(array $overrides = []): array
{
    return [
        'data.media_storage' => 's3',
        'data.media_s3_endpoint' => 'http://127.0.0.1:9000',
        'data.media_s3_region' => 'us-east-1',
        'data.media_s3_bucket' => 'media-bucket',
        'data.media_s3_key' => 'access-key',
        'data.media_s3_secret' => 'topsecret',
        'data.media_s3_path_style' => true,
        'data.media_s3_public_url' => 'https://cdn.example.com/',
        'data.media_s3_prefix' => '/prod/',
        ...$overrides,
    ];
}

function mediaStoragePage(): Testable
{
    return Livewire::test(MediaSettingsPage::class);
}

it('maps the storage settings onto config and rebuilds the s3 disk', function () {
    config(['filesystems.disks.s3.bucket' => 'old-bucket']);
    expect(Storage::disk('s3')->getConfig()['bucket'])->toBe('old-bucket');

    app(SiteSettings::class)->put([
        'media_storage' => 's3',
        'media_s3_endpoint' => 'http://minio.test:9000',
        'media_s3_region' => 'eu-west-1',
        'media_s3_bucket' => 'new-bucket',
        'media_s3_key' => 'k',
        'media_s3_secret' => 's',
        'media_s3_path_style' => true,
        'media_s3_public_url' => 'https://cdn.test',
        'media_s3_prefix' => 'prod',
    ]);

    expect(config('hata.media.disk'))->toBe('s3')
        ->and(config('filesystems.disks.s3.endpoint'))->toBe('http://minio.test:9000')
        ->and(config('filesystems.disks.s3.region'))->toBe('eu-west-1')
        ->and(config('filesystems.disks.s3.key'))->toBe('k')
        ->and(config('filesystems.disks.s3.secret'))->toBe('s')
        ->and(config('filesystems.disks.s3.use_path_style_endpoint'))->toBeTrue()
        ->and(config('filesystems.disks.s3.url'))->toBe('https://cdn.test')
        ->and(config('filesystems.disks.s3.root'))->toBe('prod')
        ->and(Storage::disk('s3')->getConfig()['bucket'])->toBe('new-bucket');
});

it('stores the s3 settings from the media tab, encrypts the secret and never renders it', function () {
    $test = fakeMediaPageConnectionTest();

    mediaStoragePage()
        ->set(s3PageInput())
        ->call('save')
        ->assertHasNoErrors();

    $stored = Setting::query()->where('key', 'media_s3_secret')->value('value');

    expect($stored)->not->toBe('topsecret')
        ->and(Crypt::decryptString($stored))->toBe('topsecret')
        ->and(config('hata.media.disk'))->toBe('s3')
        ->and(config('filesystems.disks.s3.bucket'))->toBe('media-bucket')
        ->and(config('filesystems.disks.s3.url'))->toBe('https://cdn.example.com')
        ->and(config('filesystems.disks.s3.root'))->toBe('prod')
        ->and($test->calls)->toHaveCount(1)
        ->and($test->calls[0]['secret'])->toBe('topsecret');

    mediaStoragePage()
        ->assertSet('data.media_s3_secret', '')
        ->assertSet('data.media_s3_bucket', 'media-bucket')
        ->assertDontSee('topsecret')
        ->assertDontSeeHtml('topsecret');
});

it('keeps the stored secret when the field is left empty and tests with it', function () {
    app(SiteSettings::class)->put(['media_s3_secret' => 'stored-secret', 'media_s3_bucket' => 'b', 'media_s3_key' => 'k']);
    $test = fakeMediaPageConnectionTest();

    mediaStoragePage()
        ->set(s3PageInput(['data.media_s3_secret' => '', 'data.media_s3_bucket' => 'other']))
        ->call('save')
        ->assertHasNoErrors();

    expect(Crypt::decryptString(Setting::query()->where('key', 'media_s3_secret')->value('value')))->toBe('stored-secret')
        ->and($test->calls[0]['secret'])->toBe('stored-secret');
});

it('refuses to save s3 as the storage when the connection test fails, and keeps the old settings', function () {
    fakeMediaPageConnectionTest(['ok' => false, 'step' => 'bucket', 'message' => 'The bucket was not found.']);

    mediaStoragePage()
        ->set(s3PageInput())
        ->call('save')
        ->assertHasErrors('data.media_storage')
        ->assertSee('The bucket was not found.');

    expect(Setting::query()->where('key', 'like', 'media_s3_%')->exists())->toBeFalse()
        ->and(Setting::query()->where('key', 'media_storage')->exists())->toBeFalse()
        ->and(config('hata.media.disk'))->toBe('local');
});

it('saves the connection fields without a test while the storage stays local', function () {
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'endpoint', 'message' => 'x']);

    mediaStoragePage()
        ->set(s3PageInput(['data.media_storage' => 'public']))
        ->call('save')
        ->assertHasNoErrors();

    expect($test->calls)->toBe([])
        ->and(config('filesystems.disks.s3.bucket'))->toBe('media-bucket')
        ->and(config('hata.media.disk'))->toBe('public');
});

it('requires a bucket, key and secret for s3', function () {
    fakeMediaPageConnectionTest();
    config(['filesystems.disks.s3.secret' => null]);

    mediaStoragePage()
        ->set(s3PageInput(['data.media_s3_bucket' => '', 'data.media_s3_key' => '', 'data.media_s3_secret' => '']))
        ->call('save')
        ->assertHasErrors(['data.media_s3_bucket', 'data.media_s3_key', 'data.media_s3_secret']);
});

it('tests the connection with the unsaved form and shows the result', function () {
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'credentials', 'message' => 'The keys were refused.']);

    mediaStoragePage()
        ->set(s3PageInput())
        ->call('testStorageConnection')
        ->assertSee('The keys were refused.')
        ->assertDontSee('topsecret');

    expect($test->calls[0]['bucket'])->toBe('media-bucket')
        ->and(Setting::query()->where('key', 'like', 'media_s3_%')->exists())->toBeFalse();

    fakeMediaPageConnectionTest();

    mediaStoragePage()
        ->set(s3PageInput())
        ->call('testStorageConnection')
        ->assertSee(__('hata::site_settings.media.storage.test_ok'));
});

it('warns before changing the bucket, endpoint, prefix or public url while files are on s3', function (string $field, string $value) {
    fakeMediaPageConnectionTest();
    app(SiteSettings::class)->put([
        'media_storage' => 's3', 'media_s3_endpoint' => 'http://127.0.0.1:9000', 'media_s3_region' => 'us-east-1',
        'media_s3_bucket' => 'media-bucket', 'media_s3_key' => 'access-key', 'media_s3_secret' => 'topsecret',
        'media_s3_path_style' => true, 'media_s3_public_url' => 'https://cdn.example.com', 'media_s3_prefix' => 'prod',
    ]);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->set(s3PageInput([$field => $value, 'data.media_s3_secret' => '']))
        ->call('save')
        ->assertSet('showS3ChangeModal', true)
        ->assertSee(__('hata::site_settings.media.storage.change_heading'));

    expect(config('filesystems.disks.s3.bucket'))->toBe('media-bucket');

    mediaStoragePage()
        ->set(s3PageInput([$field => $value, 'data.media_s3_secret' => '']))
        ->call('save')
        ->call('confirmS3Change')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'media_s3_bucket')->value('value'))
        ->toBe($field === 'data.media_s3_bucket' ? $value : 'media-bucket');
})->with([
    'bucket' => ['data.media_s3_bucket', 'another-bucket'],
    'endpoint' => ['data.media_s3_endpoint', 'http://other:9000'],
    'prefix' => ['data.media_s3_prefix', 'staging'],
    'public url' => ['data.media_s3_public_url', 'https://other.example.com'],
]);

it('does not warn when no file is on s3', function () {
    fakeMediaPageConnectionTest();
    app(SiteSettings::class)->put(['media_s3_bucket' => 'media-bucket']);

    mediaStoragePage()
        ->set(s3PageInput(['data.media_s3_bucket' => 'another']))
        ->call('save')
        ->assertSet('showS3ChangeModal', false);

    expect(config('filesystems.disks.s3.bucket'))->toBe('another');
});

it('refuses to clear the connection while files are on s3', function () {
    fakeMediaPageConnectionTest();
    app(SiteSettings::class)->put(['media_s3_bucket' => 'media-bucket', 'media_s3_key' => 'k', 'media_s3_secret' => 's']);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->set(s3PageInput(['data.media_storage' => 'public', 'data.media_s3_bucket' => '', 'data.media_s3_key' => '']))
        ->call('save')
        ->assertHasErrors('data.media_s3_bucket');

    expect(config('filesystems.disks.s3.bucket'))->toBe('media-bucket');
});

it('says how many files are on the other disk', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->count(2)->create(['disk' => 's3']);

    mediaStoragePage()->assertSee(trans_choice('hata::site_settings.media.storage.other_disk', 2, ['count' => 2]));
});

it('does not count files that belong on the private disk as being on the other disk', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->document()->create(['disk' => 'local']);
    Media::factory()->create(['disk' => 'local', 'mime' => 'image/svg+xml']);
    Media::factory()->create(['disk' => 'public']);

    mediaStoragePage()->assertDontSee('data-test="files-on-other-disk"', escape: false);
});

it('counts rasters on the private disk and anything on s3 as being on the other disk', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->create(['disk' => 'local']);
    Media::factory()->document()->create(['disk' => 's3']);

    mediaStoragePage()->assertSee(trans_choice('hata::site_settings.media.storage.other_disk', 2, ['count' => 2]));
});

it('links the files on the other disk to the move page for users who may move them', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->assertSee(route('admin.media.move'), escape: false)
        ->assertSee(__('hata::site_settings.media.storage.move_link', ['storage' => __('hata::site_settings.media.storage.public')]));

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    mediaStoragePage()->assertDontSee(route('admin.media.move'), escape: false);
});

it('advertises no move while the private local mode from .env is in effect', function () {
    config(['hata.media.disk' => 'local']);
    Media::factory()->count(2)->create(['disk' => 's3']);
    Media::factory()->create(['disk' => 'public']);

    mediaStoragePage()
        ->assertDontSeeHtml('data-test="files-on-other-disk"')
        ->assertDontSee(route('admin.media.move'), escape: false);
});

it('counts the files on the other disk once, not on every update of the tab', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->count(2)->create(['disk' => 's3']);
    $component = mediaStoragePage()->assertSee(trans_choice('hata::site_settings.media.storage.other_disk', 2, ['count' => 2]));

    $counts = 0;
    DB::listen(function ($query) use (&$counts) {
        // The candidates count (MoveMediaToDisk::candidates()->count()); the optimization card has its own query.
        $counts += str_contains($query->sql, 'count(*) as') && str_contains($query->sql, 'aggregate') ? 1 : 0;
    });

    $component->set('data.media_quality', 70)->set('data.media_max_image_mb', 12)
        ->assertSee(trans_choice('hata::site_settings.media.storage.other_disk', 2, ['count' => 2]));

    expect($counts)->toBe(0);
});

it('treats any non-local driver as a cloud disk', function () {
    config(['filesystems.disks.custom' => ['driver' => 'sftp']]);

    expect(MediaDisks::isCloud('custom'))->toBeTrue();
});

it('knows which disks are cloud disks and their public url', function () {
    config(['filesystems.disks.s3.url' => 'https://cdn.example.com/']);

    expect(MediaDisks::isCloud('s3'))->toBeTrue()
        ->and(MediaDisks::isCloud('local'))->toBeFalse()
        ->and(MediaDisks::isCloud('missing'))->toBeFalse()
        ->and(MediaDisks::publicUrl('s3'))->toBe('https://cdn.example.com')
        ->and(MediaDisks::publicUrl('local'))->toBeNull();

    config(['filesystems.disks.s3.url' => '']);

    expect(MediaDisks::publicUrl('s3'))->toBeNull();
});

it('stores no s3 setting the admin did not change, so .env keeps working', function () {
    config([
        'hata.media.disk' => 'public',
        'filesystems.disks.s3.bucket' => 'env-bucket',
        'filesystems.disks.s3.key' => 'env-key',
        'filesystems.disks.s3.secret' => 'env-secret',
        'filesystems.disks.s3.region' => 'us-east-1',
    ]);
    $test = fakeMediaPageConnectionTest();

    mediaStoragePage()
        ->set('data.media_quality', '60')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'like', 'media_s3_%')->exists())->toBeFalse()
        ->and(Setting::query()->where('key', 'media_storage')->exists())->toBeFalse()
        ->and((string) Setting::query()->where('key', 'media_quality')->value('value'))->toBe('60')
        ->and($test->calls)->toBe([]);
});

it('stores only the s3 fields the admin changed', function () {
    config(['filesystems.disks.s3.bucket' => 'env-bucket', 'filesystems.disks.s3.key' => 'env-key']);
    fakeMediaPageConnectionTest();

    mediaStoragePage()
        ->set('data.media_s3_prefix', 'prod')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'like', 'media_s3_%')->pluck('key')->all())->toBe(['media_s3_prefix']);
});

it('never tests the connection on a save that changes no storage field, even with files on s3', function () {
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'credentials', 'message' => 'refused']);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->set('data.media_quality', '60')
        ->call('save')
        ->assertHasNoErrors();

    expect($test->calls)->toBe([]);
});

it('tests a changed connection field while files are on s3 even if the storage is local', function () {
    config(['filesystems.disks.s3.bucket' => 'b', 'filesystems.disks.s3.key' => 'k', 'filesystems.disks.s3.secret' => 's', 'filesystems.disks.s3.region' => 'r']);
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'credentials', 'message' => 'The keys were refused.']);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->set('data.media_s3_key', 'broken')
        ->call('save')
        ->assertHasErrors('data.media_storage')
        ->assertSee('The keys were refused.');

    expect($test->calls)->toHaveCount(1)
        ->and($test->calls[0]['key'])->toBe('broken')
        ->and($test->calls[0]['bucket'])->toBe('b')
        ->and($test->calls[0]['secret'])->toBe('s')
        ->and(Setting::query()->where('key', 'media_s3_key')->exists())->toBeFalse();
});

it('does not test a changed connection while the storage is local and no file is on s3', function () {
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'bucket', 'message' => 'x']);

    mediaStoragePage()->set('data.media_s3_bucket', 'new')->call('save')->assertHasNoErrors();

    expect($test->calls)->toBe([]);
});

it('limits how often the connection can be tested', function () {
    fakeMediaPageConnectionTest();
    $page = mediaStoragePage()->set(s3PageInput());

    foreach (range(1, 10) as $ignored) {
        $page->call('testStorageConnection');
    }

    $page->assertSee(__('hata::site_settings.media.storage.test_ok'))->call('testStorageConnection');

    expect($page->get('storageTest')['ok'])->toBeFalse()
        ->and($page->get('storageTest')['message'])->not->toBe(__('hata::site_settings.media.storage.test_ok'))
        ->and($page->get('storageTest')['message'])->toStartWith(Str::before(__('hata::site_settings.media.storage.errors.rate_limited'), ':seconds'));
});

it('says whether the stored secret or only the server configuration provides the key', function () {
    config(['filesystems.disks.s3.secret' => 'from-env']);
    mediaStoragePage()->set('data.media_storage', 's3')
        ->assertDontSee(__('hata::site_settings.media.storage.secret_keep'))
        ->assertSee(__('hata::site_settings.media.storage.secret_env'));

    app(SiteSettings::class)->put(['media_s3_secret' => 'stored']);
    mediaStoragePage()->set('data.media_storage', 's3')->assertSee(__('hata::site_settings.media.storage.secret_keep'));
});

it('shows the connection card in the browser only for s3, and always while files are on s3', function () {
    $card = 'data-test="form-section-s3-compatible-storage"';
    $forS3 = $card.' x-show="'.e("((\$get) => (\$get('media_storage') === 's3'))");
    $html = fn (): string => (string) preg_replace('/\s+/', ' ', mediaStoragePage()->html());

    expect($html())->toContain($forS3);

    Media::factory()->create(['disk' => 's3']);

    expect($html())->toContain($card)->not->toContain($forS3);
});

it('offers the storages as radio buttons, each with what it means', function () {
    mediaStoragePage()
        ->assertSeeHtml('data-test="radio-option-media_storage-public"')
        ->assertSeeHtml('data-test="radio-option-media_storage-s3"')
        ->assertSee(__('hata::site_settings.media.storage.public_description'))
        ->assertSee(__('hata::site_settings.media.storage.s3_description'));
});

it('lets the storage go back to local while files are on s3, without testing the connection', function () {
    config(['hata.media.disk' => 's3']);
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'credentials', 'message' => 'refused']);
    Media::factory()->create(['disk' => 's3']);

    mediaStoragePage()
        ->set('data.media_storage', 'public')
        ->call('save')
        ->assertHasNoErrors();

    expect($test->calls)->toBe([])
        ->and(Setting::query()->where('key', 'media_storage')->value('value'))->toBe('public');
});

it('accepts public and s3 as the storage and rejects local', function () {
    mediaStoragePage()->set('data.media_storage', 'local')->call('save')->assertHasErrors('data.media_storage');

    mediaStoragePage()->set('data.media_storage', 'public')->call('save')->assertHasNoErrors();
});

it('loads the storage as public unless the disk is s3', function () {
    config(['hata.media.disk' => 'local']);
    mediaStoragePage()->assertSet('data.media_storage', 'public');

    config(['hata.media.disk' => 'public']);
    mediaStoragePage()->assertSet('data.media_storage', 'public');

    config(['hata.media.disk' => 's3']);
    mediaStoragePage()->assertSet('data.media_storage', 's3');
});

describe('direct serving status', function () {
    beforeEach(fn () => config(['hata.media.disk' => 'public']));

    it('shows the status line and the right button for each state', function (string $state, bool $linked, bool $confirmed, bool $create, bool $check) {
        DirectServing::fake(linked: $linked, confirmed: $confirmed, state: $state);

        $component = mediaStoragePage()->assertSeeHtml('data-test="direct-status-'.$state.'"');

        $create ? $component->assertSeeHtml('data-test="create-storage-link"') : $component->assertDontSeeHtml('data-test="create-storage-link"');
        $check ? $component->assertSeeHtml('data-test="check-direct"') : $component->assertDontSeeHtml('data-test="check-direct"');
    })->with([
        'direct' => ['direct', true, true, false, false],
        'unchecked' => ['unchecked', true, false, false, true],
        'link missing' => ['link_missing', false, false, true, false],
        'unreachable' => ['unreachable', true, false, false, true],
    ]);

    it('names the probed address when the files are unreachable', function () {
        DirectServing::fake(state: 'unreachable');

        mediaStoragePage()->assertSee(__('hata::site_settings.media.storage.direct.unreachable', ['url' => app(DirectServing::class)->probeUrl()]));
    });

    it('hides the status while the saved storage is not this server', function () {
        config(['hata.media.disk' => 's3']);
        DirectServing::fake(state: 'link_missing');

        mediaStoragePage()->assertDontSeeHtml('data-test="direct-status-link_missing"');
    });

    it('creates the storage link and toasts', function () {
        DirectServing::fake(state: 'link_missing');
        $this->mock(CreateStorageLink::class)->shouldReceive('handle')->once();

        mediaStoragePage()->call('createStorageLink')->assertHasNoErrors()->assertDispatched('toast-show')->assertJs('window.checkMediaDirect?.(true)');
    });

    it('refreshes the status line when a probe result is recorded and forces the check again', function () {
        DirectServing::fake(state: 'unreachable');

        mediaStoragePage()
            ->assertSeeHtml('x-on:media-direct-checked.window="$wire.$refresh()"')
            ->assertSeeHtml('window.checkMediaDirect?.(true)');
    });

    it('forbids creating the storage link to a user who lost settings.edit', function () {
        DirectServing::fake(state: 'link_missing');
        $component = mediaStoragePage();

        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        $component->call('createStorageLink')->assertForbidden();
    });

    it('toasts the failure message when the link cannot be created', function () {
        DirectServing::fake(state: 'link_missing');
        $this->mock(CreateStorageLink::class)->shouldReceive('handle')->once()->andThrow(new StorageLinkException('No link for you.'));

        mediaStoragePage()->call('createStorageLink')->assertDispatched('toast-show', fn ($event, $params) => str_contains(json_encode($params), 'No link for you.'));
    });

    it('renders the probe config on the Media tab even when no check is due, and not on another tab', function () {
        DirectServing::fake(state: 'direct');

        $this->get(route('admin.pages.media-settings'))
            ->assertOk()
            ->assertSee('window.mediaDirectProbe', false);

        $this->get(route('admin.pages.mail-settings'))
            ->assertOk()
            ->assertDontSee('window.mediaDirectProbe', false);
    });

    it('keeps the Media tab working when the probe file cannot be written, and reports it at most once an hour', function () {
        DirectServing::fake(state: 'unreachable');
        Exceptions::fake();
        Storage::shouldReceive('disk')->andThrow(new RuntimeException('read-only'));

        $this->get(route('admin.pages.media-settings'))->assertOk()->assertDontSee('mediaDirectProbe', false);
        $this->get(route('admin.pages.media-settings'))->assertOk()->assertDontSee('mediaDirectProbe', false);
        Exceptions::assertReportedCount(1);

        $this->travel(61)->minutes();
        $this->get(route('admin.pages.media-settings'))->assertOk();
        Exceptions::assertReportedCount(2);
    });
});

it('ends the private local mode when the page is saved with the untouched This server choice (decision 52)', function () {
    $test = fakeMediaPageConnectionTest(['ok' => false, 'step' => 'endpoint', 'message' => 'x']);
    config(['hata.media.disk' => 'local']);

    mediaStoragePage()
        ->assertSet('data.media_storage', 'public')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'media_storage')->value('value'))->toBe('public')
        ->and(config('hata.media.disk'))->toBe('public')
        ->and($test->calls)->toBe([]);
});

it('does not store the storage choice when the disk is already public and untouched', function () {
    config(['hata.media.disk' => 'public']);

    mediaStoragePage()->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'media_storage')->exists())->toBeFalse();
});

it('runs the s3-rows exists query at most once per Media save', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->create(['disk' => 's3']);
    fakeMediaPageConnectionTest();

    $page = mediaStoragePage()
        ->set(s3PageInput(['data.media_s3_bucket' => 'other-bucket']))
        ->set('data.media_s3_bucket', 'other-bucket');

    DB::enableQueryLog();
    $page->call('save')->assertSet('showS3ChangeModal', true);
    $page->call('confirmS3Change');
    $queries = collect(DB::getQueryLog())->filter(fn (array $q): bool => preg_match('/from [`"]media[`"]/', $q['query']) === 1 && preg_match('/[`"]disk[`"]/', $q['query']) === 1);
    DB::disableQueryLog();

    // one per request: the save that opens the dialog, and the confirmation
    expect($queries)->toHaveCount(2);
});

it('validates the form once per Media save request, also when confirming the s3 change', function () {
    config(['hata.media.disk' => 'public']);
    Media::factory()->create(['disk' => 's3']);
    fakeMediaPageConnectionTest();

    $page = mediaStoragePage()->set(s3PageInput(['data.media_s3_bucket' => 'other-bucket']));

    $made = 0;
    Validator::resolver(function ($translator, $data, $rules, $messages, $attributes) use (&$made) {
        if (isset($data['data'])) {
            $made++;
        }

        return new Illuminate\Validation\Validator($translator, $data, $rules, $messages, $attributes);
    });

    $page->call('save');
    expect($made)->toBe(1);

    $made = 0;
    $page->call('confirmS3Change');
    expect($made)->toBe(1);
});

it('does not count a public url or prefix from .env with slashes at its ends as a change', function () {
    config(['filesystems.disks.s3.url' => 'https://cdn.example.com/', 'filesystems.disks.s3.root' => 'prod/']);
    $test = fakeMediaPageConnectionTest();

    Livewire::test(MediaSettingsPage::class)
        ->assertSet('data.media_s3_public_url', 'https://cdn.example.com')
        ->set('data.media_quality', 70)
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'like', 'media_s3_%')->exists())->toBeFalse()
        ->and($test->calls)->toBe([]);
});
