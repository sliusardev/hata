<?php

use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function mergeEntryRedirectsMigration(): Migration
{
    return require glob(Hata::path('database/migrations/*_merge_entry_redirects_into_resource_redirects.php'))[0];
}

it('moves content\'s redirects into resource_redirects and drops entry_redirects, and back on down()', function () {
    $about = Entry::factory()->page()->published()->create(['slug' => 'about']);
    $team = Entry::factory()->page()->inLocale('uk')->create(['slug' => 'team']);
    ResourceRedirect::create(['resource' => 'catalog-sections', 'locale' => 'en', 'path' => 'old-catalog', 'record_key' => $about->id]);
    ResourceRedirect::create(['resource' => 'notices', 'locale' => null, 'path' => 'old-notice', 'record_key' => 7]);

    $migration = mergeEntryRedirectsMigration();
    $migration->down();

    // the resource rows that are not content's stay where they are
    expect(Schema::hasTable('entry_redirects'))->toBeTrue()
        ->and(ResourceRedirect::query()->orderBy('path')->pluck('path')->all())->toBe(['old-catalog', 'old-notice']);

    DB::table('entry_redirects')->insert([
        ['type' => 'pages', 'locale' => 'en', 'path' => 'company', 'entry_id' => $about->id, 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'pages', 'locale' => 'uk', 'path' => 'komanda', 'entry_id' => $team->id, 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'pages', 'locale' => 'en', 'path' => 'held', 'entry_id' => $team->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
    // already in resource_redirects at the same address: kept, the entry row skipped
    ResourceRedirect::create(['resource' => 'pages', 'locale' => 'en', 'path' => 'held', 'record_key' => $about->id]);

    $migration->up();

    expect(Schema::hasTable('entry_redirects'))->toBeFalse()
        ->and(ResourceRedirect::query()->where('resource', 'pages')->orderBy('path')->get(['locale', 'path', 'record_key'])->toArray())
        ->toBe([
            ['locale' => 'en', 'path' => 'company', 'record_key' => $about->id],
            ['locale' => 'en', 'path' => 'held', 'record_key' => $about->id],
            ['locale' => 'uk', 'path' => 'komanda', 'record_key' => $team->id],
        ]);

    $this->get('/company')->assertStatus(301);

    $migration->down();

    expect(DB::table('entry_redirects')->orderBy('path')->pluck('path')->all())->toBe(['company', 'held', 'komanda'])
        ->and(ResourceRedirect::query()->orderBy('path')->pluck('path')->all())->toBe(['old-catalog', 'old-notice']);

    $migration->up();
});
