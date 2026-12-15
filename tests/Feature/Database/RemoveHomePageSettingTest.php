<?php

use Hata\Hata;
use Hata\Models\Setting;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function removeHomePageSettingMigration(): Migration
{
    return require glob(Hata::path('database/migrations/*_remove_home_page_setting.php'))[0];
}

it('deletes the stored home page, moves the sitemap\'s Last-Modified and forgets the cached settings', function () {
    $this->freezeSecond();
    DB::table('settings')->insert(['key' => 'home_page', 'value' => json_encode(7), 'created_at' => now(), 'updated_at' => now()]);
    // settings read earlier in the test's boot (MySQL and PostgreSQL boot differently) are not the ones under test
    Cache::forget(SiteSettings::CACHE_KEY);
    app()->forgetInstance(SiteSettings::class);
    // the settings as a process read them before the migration, the removed row among them
    expect(app(SiteSettings::class)->stored())->toHaveKey('home_page')
        ->and(Cache::has(SiteSettings::CACHE_KEY))->toBeTrue();

    $this->travel(1)->hours();
    removeHomePageSettingMigration()->up();

    expect(DB::table('settings')->where('key', 'home_page')->exists())->toBeFalse()
        ->and(Cache::has(SiteSettings::CACHE_KEY))->toBeFalse()
        ->and(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value'))->toBe((string) now()->getTimestamp())
        ->and(app(Sitemap::class)->lastModified()?->getTimestamp())->toBe(now()->getTimestamp());

    // a stored marker moves again, still one row
    $marked = now()->getTimestamp();
    DB::table('settings')->insert(['key' => 'home_page', 'value' => json_encode(7), 'created_at' => now(), 'updated_at' => now()]);
    $this->travel(1)->hours();
    removeHomePageSettingMigration()->up();

    expect(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->count())->toBe(1)
        ->and(app(Sitemap::class)->lastModified()?->getTimestamp())->toBe(now()->getTimestamp());

    // with no home page stored (a new install), nothing moves
    $this->travel(1)->hours();
    removeHomePageSettingMigration()->up();

    expect(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value'))->toBe((string) ($marked + 3600));
});
