<?php

use App\Models\User;
use Hata\Content\Types\PostsType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function listingIndexesMigration(): object
{
    return require __DIR__.'/../../../database/migrations/2026_12_23_000001_add_listing_indexes.php';
}

/**
 * The rows' query of a content list as the page runs it, with its bindings.
 *
 * @return array{string, array<mixed>}
 */
function listingQuery(): array
{
    app(ContentTypes::class)->register(new PostsType);
    seedRolesAndPermissions();
    Entry::factory()->published()->create(['type' => 'posts']);
    DB::enableQueryLog();
    Livewire::actingAs(User::factory()->withRole('admin')->create())->test('hata::admin.resources.index', ['resource' => 'posts'])->assertOk();
    $query = collect(DB::getQueryLog())->last(fn (array $query): bool => str_contains($query['query'], 'order by coalesce('));
    DB::disableQueryLog();

    return [$query['query'], $query['bindings']];
}

it('reads the default content list in the order of its index', function () {
    [$sql, $bindings] = listingQuery();

    $plan = collect(DB::select('explain query plan '.$sql, $bindings))->pluck('detail')->implode("\n");

    expect($plan)->toContain('entries_listing_index')->not->toContain('TEMP B-TREE');
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'the other databases choose by the number of rows');

it('indexes a foreign key once, whichever database indexes it itself', function (string $table, string $column) {
    $indexes = array_filter(Schema::getIndexes($table), fn (array $index): bool => $index['columns'] === [$column]);

    expect($indexes)->toHaveCount(1);
})->with([['entries', 'parent_id'], ['entries', 'author_id'], ['entries', 'image_id'], ['entries', 'updated_at'], ['media', 'uploaded_by']]);

it('goes back and comes again', function () {
    $names = fn (): array => collect([...Schema::getIndexListing('entries'), ...Schema::getIndexListing('media')])->sort()->values()->all();
    $before = $names();

    listingIndexesMigration()->down();

    expect($names())->not->toContain('entries_listing_index', 'entries_updated_at_index');

    listingIndexesMigration()->up();

    expect($names())->toBe($before);
});

it('keeps no time zone in the indexed dates on MySQL', function () {
    // a timestamp in the expression corrupts the index as soon as a connection in another time zone writes
    expect(Schema::getColumnType('entries', 'created_at'))->toBe('datetime');
})->skip(fn () => DB::getDriverName() !== 'mysql' || ! Schema::hasIndex('entries', 'entries_listing_index'), 'MySQL only');
