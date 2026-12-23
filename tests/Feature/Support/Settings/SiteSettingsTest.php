<?php

use Hata\Models\Setting;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('removing a setting brings back the value from the config file', function () {
    $original = config('app.name');
    $settings = app(SiteSettings::class);

    $settings->put(['site_name' => 'Hata']);
    expect(config('app.name'))->toBe('Hata');

    $settings->put(['site_name' => null]);
    expect(config('app.name'))->toBe($original)
        ->and($settings->has('site_name'))->toBeFalse();
});

test('it refuses keys that are not settings', function () {
    expect(fn () => app(SiteSettings::class)->put(['app_key' => 'x']))->toThrow(LogicException::class);

    expect(app(SiteSettings::class)->stored())->toBe([]);
});

test('without a stored row the media config keeps its default', function () {
    app(SiteSettings::class)->apply();

    expect(config('hata.media.optimize.quality'))->toBe(80);
});

test('stored media settings reach config as real bools and ints', function () {
    app(SiteSettings::class)->put(['media_strip_exif' => false, 'media_max_side' => 0, 'media_quality' => 65]);

    expect(config('hata.media.optimize.strip_exif'))->toBeFalse()
        ->and(config('hata.media.optimize.max_side'))->toBeNull()
        ->and(config('hata.media.optimize.quality'))->toBe(65);
});

test('a queued job sees settings changed after the worker booted, and removed ones revert', function () {
    $settings = app(SiteSettings::class);
    $settings->put(['media_keep_originals' => false, 'media_quality' => 65]);

    // Another process (the admin page) changes the settings; this "worker" booted with the old ones.
    Setting::query()->where('key', 'media_keep_originals')->delete();
    Setting::query()->updateOrCreate(['key' => 'media_quality'], ['value' => 70]);
    Cache::forget(SiteSettings::CACHE_KEY);

    expect(config('hata.media.optimize.quality'))->toBe(65);

    event(new JobProcessing('database', new SyncJob(app(), '{}', 'database', 'default')));

    expect(config('hata.media.optimize.quality'))->toBe(70)
        ->and(config('hata.media.optimize.keep_originals'))->toBeTrue();
});

test('a job on the sync connection keeps the settings of the request it runs in', function () {
    app(SiteSettings::class)->put(['media_quality' => 65, 'default_locale' => 'en']);
    app()->setLocale('uk');

    Setting::query()->updateOrCreate(['key' => 'media_quality'], ['value' => 70]);
    Cache::forget(SiteSettings::CACHE_KEY);

    dispatch(function () {
        Cache::put('seen', config('hata.media.optimize.quality'));
    })->onConnection('sync');

    expect(Cache::get('seen'))->toBe(65)
        ->and(app()->getLocale())->toBe('uk');
});

test('stored-only values never reach config and are removed when set to null', function () {
    $settings = app(SiteSettings::class);
    $config = config()->all();

    $settings->put(['media_direct_state' => 'ok', 'media_direct_url' => 'https://example.test/storage']);
    $settings->putStoredOnly(['media_direct_checked_at' => '2026-11-12T10:00:00+00:00', 'site_name' => 'Not stored here']);
    $settings->apply();

    expect(config()->all())->toBe($config)
        ->and($settings->value('media_direct_state'))->toBe('ok')
        ->and($settings->value('media_direct_checked_at'))->toBe('2026-11-12T10:00:00+00:00')
        ->and($settings->has('site_name'))->toBeFalse();

    $settings->put(['media_direct_state' => null]);
    $settings->putStoredOnly(['media_direct_checked_at' => null]);

    expect($settings->has('media_direct_state'))->toBeFalse()
        ->and($settings->has('media_direct_checked_at'))->toBeFalse()
        ->and(Setting::query()->whereIn('key', ['media_direct_state', 'media_direct_checked_at'])->exists())->toBeFalse()
        ->and($settings->value('media_direct_url'))->toBe('https://example.test/storage');
});

test('a save that commits while another request reads the rows for the cache is not lost', function (string $store) {
    config(['cache.default' => $store, 'cache.stores.file.path' => storage_path('framework/settings-race'), 'cache.stores.file.lock_path' => null]);
    app(SiteSettings::class)->put(['site_name' => 'Old']);
    Cache::forget(SiteSettings::CACHE_KEY);

    $saved = false;
    DB::listen(function (QueryExecuted $query) use (&$saved) {
        if (! $saved && str_starts_with($query->sql, 'select') && preg_match('/from .settings.$/', $query->sql) === 1) {
            $saved = true;
            app()->build(SiteSettings::class)->define('site_name', 'app.name')->put(['site_name' => 'New']);
        }
    });

    // the reader has the old rows and writes them to the cache after the save
    expect(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('Old')
        ->and($saved)->toBeTrue()
        ->and(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('New');
})->with(['array', 'file', 'database']);

test('the stored settings are read from the cache once they are there, with one cache read', function () {
    app(SiteSettings::class)->put(['site_name' => 'Hata']);
    app()->build(SiteSettings::class)->stored();
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    config(['cache.default' => 'database']);
    app()->build(SiteSettings::class)->stored();   // fills the database store
    $queries = 0;

    expect(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('Hata')
        ->and($queries)->toBe(1);
});

test('rows read inside a transaction that rolls back never reach the cache', function () {
    app(SiteSettings::class)->put(['site_name' => 'Kept']);
    Cache::forget(SiteSettings::CACHE_KEY);

    try {
        DB::transaction(function () {
            Setting::query()->where('key', 'site_name')->update(['value' => json_encode('Rolled back')]);
            expect(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('Rolled back');

            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('Kept');
});

test('a row written outside put() is read again after forgetStored(), once the transaction commits', function () {
    $settings = app(SiteSettings::class);
    $settings->put(['site_name' => 'Old']);

    DB::transaction(function () use ($settings) {
        Setting::query()->where('key', 'site_name')->update(['value' => json_encode('New')]);
        $settings->forgetStored();

        expect(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('Old');
    });

    expect($settings->stored()['site_name'])->toBe('New')
        ->and(app()->build(SiteSettings::class)->stored()['site_name'])->toBe('New');
});
