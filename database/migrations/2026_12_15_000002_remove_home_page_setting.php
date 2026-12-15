<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The home page is a content type of its own (`HomeType`, release 0.24): the page chosen in Site settings
 * (`home_page`) is gone, and so is its stored row. The page it named stays an ordinary page. Where a row went, the
 * sitemap's marker (`Sitemap::CHANGED_SETTING`) moves, as `SiteSettings::put()` moves it for a removed row, so `/sitemap.xml` answers
 * with a new Last-Modified, and the cached settings (`SiteSettings::CACHE_KEY`) are forgotten, so no process reads the
 * removed row from the cache. `down()` restores nothing: the setting no longer exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        // nothing moves on a site that never chose a home page (a new install)
        if (DB::table('settings')->where('key', 'home_page')->delete() === 0) {
            return;
        }

        $now = now();

        DB::table('settings')->updateOrInsert(
            ['key' => 'sitemap_changed_at'],
            ['value' => json_encode((string) $now->getTimestamp()), 'created_at' => $now, 'updated_at' => $now],
        );

        Cache::forget('site_settings');
    }

    public function down(): void
    {
        //
    }
};
