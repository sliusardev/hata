<?php

use Hata\Hata;
use Hata\Models\Media;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function entriesContractMigration(): Migration
{
    return require glob(Hata::path('database/migrations/*_entries_on_resource_contract.php'))[0];
}

/**
 * A raw entry row of the group (the schema before the migration, so no model).
 */
function entriesContractRow(int $group, string $locale, string $slug, ?string $deletedAt = null): int
{
    return DB::table('entries')->insertGetId([
        'entry_group_id' => $group,
        'type' => 'pages',
        'locale' => $locale,
        'title' => ucfirst($slug),
        'slug' => $slug,
        'path' => $slug,
        'status' => 'draft',
        'deleted_at' => $deletedAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('moves each group\'s shared values to its entries and its media usages to them, and back on down()', function () {
    $migration = entriesContractMigration();
    $migration->down();

    expect(Schema::hasColumn('entry_groups', 'shared'))->toBeTrue()
        ->and(Schema::hasColumn('entries', 'shared'))->toBeFalse();

    $media = Media::factory()->create();
    $withValues = DB::table('entry_groups')->insertGetId(['type' => 'pages', 'shared' => json_encode(['price' => 10, 'gallery' => [$media->id]]), 'created_at' => now(), 'updated_at' => now()]);
    $empty = DB::table('entry_groups')->insertGetId(['type' => 'pages', 'shared' => null, 'created_at' => now(), 'updated_at' => now()]);
    $en = entriesContractRow($withValues, 'en', 'about');
    $uk = entriesContractRow($withValues, 'uk', 'pro-nas');
    $trashed = entriesContractRow($withValues, 'de', 'uber', now()->toDateTimeString());
    $alone = entriesContractRow($empty, 'en', 'contacts');
    DB::table('media_usages')->insert([
        ['media_id' => $media->id, 'usable_type' => 'entry_group', 'usable_id' => $withValues, 'field' => 'shared.gallery', 'created_at' => now(), 'updated_at' => now()],
        ['media_id' => $media->id, 'usable_type' => 'entry', 'usable_id' => $alone, 'field' => 'image', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $migration->up();

    $shared = fn (int $id): mixed => json_decode((string) DB::table('entries')->where('id', $id)->value('shared'), true);

    expect(Schema::hasColumn('entry_groups', 'shared'))->toBeFalse()
        ->and(Schema::hasColumn('entries', 'shared'))->toBeTrue()
        ->and($shared($en))->toBe(['price' => 10, 'gallery' => [$media->id]])
        ->and($shared($uk))->toBe(['price' => 10, 'gallery' => [$media->id]])
        ->and($shared($trashed))->toBe(['price' => 10, 'gallery' => [$media->id]])
        ->and(DB::table('entries')->where('id', $alone)->value('shared'))->toBeNull()
        ->and(DB::table('media_usages')->where('usable_type', 'entry_group')->count())->toBe(0)
        ->and(DB::table('media_usages')->where('usable_type', 'entry')->where('field', 'shared.gallery')->orderBy('usable_id')->pluck('usable_id')->map(fn ($id): int => (int) $id)->all())
        ->toBe([$en, $uk, $trashed])
        ->and(DB::table('media_usages')->where('usable_type', 'entry')->where('field', 'image')->value('usable_id'))->toEqual($alone);

    $migration->down();

    expect(Schema::hasColumn('entry_groups', 'shared'))->toBeTrue()
        ->and(Schema::hasColumn('entries', 'shared'))->toBeFalse()
        ->and(json_decode((string) DB::table('entry_groups')->where('id', $withValues)->value('shared'), true))->toBe(['price' => 10, 'gallery' => [$media->id]])
        ->and(DB::table('entry_groups')->where('id', $empty)->value('shared'))->toBeNull()
        ->and(DB::table('media_usages')->where('usable_type', 'entry_group')->where('usable_id', $withValues)->where('field', 'shared.gallery')->count())->toBe(1)
        ->and(DB::table('media_usages')->where('usable_type', 'entry')->where('field', 'shared.gallery')->count())->toBe(0);

    $migration->up();
});
