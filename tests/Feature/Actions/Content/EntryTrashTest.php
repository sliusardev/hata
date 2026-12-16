<?php

use App\Models\User;
use Hata\Actions\Media\DeleteMedia;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Enums\SystemRole;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\ResourceRedirect;
use Hata\Rules\ResourceSlug;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->editor = User::factory()->withRole(SystemRole::Editor->value)->create();
});

/**
 * A page at `$slug` with a child and a grandchild under it.
 *
 * @return array{Entry, Entry, Entry}
 */
function trashTree(string $slug = 'about', string $locale = 'en'): array
{
    $root = Entry::factory()->page()->inLocale($locale)->create(['slug' => $slug, 'path' => $slug]);
    $child = Entry::factory()->childOf($root)->create(['slug' => 'team', 'path' => $slug.'/team']);
    $grandchild = Entry::factory()->childOf($child)->create(['slug' => 'lead', 'path' => $slug.'/team/lead']);

    return [$root, $child, $grandchild];
}

function trashedEntry(int $id): ?Entry
{
    return Entry::withTrashed()->find($id);
}

/**
 * Moves a record to the trash through its content type (`DeleteRecord`): how many records went, it and those below it.
 */
function trashRecord(User $actor, Entry $entry): int
{
    return 1 + count(app(DeleteRecord::class)->handle($actor, app(ContentTypes::class)->get($entry->type), $entry));
}

function deleteRecordForGood(User $actor, Entry $entry): void
{
    app(ForceDeleteRecord::class)->handle($actor, app(ContentTypes::class)->get($entry->type), $entry);
}

function restoreRecord(User $actor, Entry $entry): Entry
{
    app(RestoreRecord::class)->handle($actor, app(ContentTypes::class)->get($entry->type), $entry);

    return $entry;
}

function slugIsFree(string $slug, string $locale = 'en'): bool
{
    $rule = new ResourceSlug(app(ContentTypes::class)->get('pages'), new Entry(['type' => 'pages', 'locale' => $locale]));

    return Validator::make(['slug' => $slug], ['slug' => [$rule]])->passes();
}

test('trashing a page trashes its descendants at one instant; they leave the public scope and keep their paths', function () {
    [$root, $child, $grandchild] = trashTree();
    $root->update(['status' => 'published', 'published_at' => now()->subDay()]);
    $neighbour = Entry::factory()->page()->published()->create(['slug' => 'about-us', 'path' => 'about-us']);
    $otherLanguage = Entry::factory()->page()->inLocale('uk')->create(['slug' => 'about', 'path' => 'about']);

    expect($root->descendantsCount())->toBe(2);

    $count = trashRecord($this->editor, $root);

    expect($count)->toBe(3)
        ->and($root->trashed())->toBeTrue()
        ->and(Entry::onlyTrashed()->pluck('id')->sort()->values()->all())->toBe([$root->id, $child->id, $grandchild->id])
        ->and(Entry::onlyTrashed()->distinct()->pluck('deleted_at')->all())->toHaveCount(1)
        ->and(Entry::query()->public()->pluck('id')->all())->toBe([$neighbour->id])
        ->and(trashedEntry($grandchild->id)->path)->toBe('about/team/lead')
        ->and($otherLanguage->fresh()->trashed())->toBeFalse()
        ->and(slugIsFree('about'))->toBeFalse()
        ->and($root->descendantsCount())->toBe(2);
});

test('trashing costs the same number of queries whatever the number of descendants', function () {
    $count = function (int $descendants): int {
        $root = Entry::factory()->page()->create(['slug' => 'root-'.$descendants, 'path' => 'root-'.$descendants]);
        $parents = [$root];

        for ($i = 0; $i < $descendants; $i++) {
            $parents[] = Entry::factory()->childOf($parents[intdiv($i, 2)])->create();
        }

        DB::enableQueryLog();
        $trashed = trashRecord($this->editor, $root);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        expect($trashed)->toBe($descendants + 1);

        return $queries;
    };

    // The first permission check loads the actor's permissions; measure after it.
    $this->editor->can('pages.delete');

    $small = $count(2);

    expect($small)->toBeLessThanOrEqual(3)
        ->and($count(30))->toBe($small);
});

test('restoring brings back the descendants trashed with the page, not a child trashed earlier on its own (the engine\'s tree trash)', function () {
    [$root, $child, $grandchild] = trashTree();
    $earlier = Entry::factory()->childOf($root)->create(['slug' => 'old', 'path' => 'about/old']);

    $this->travel(-1)->days();
    trashRecord($this->editor, $earlier);
    $this->travelBack();

    trashRecord($this->editor, $root);
    $restored = trashedEntry($root->id);
    app(RestoreRecord::class)->handle($this->editor, app(ContentTypes::class)->get('pages'), $restored);

    expect($restored->trashed())->toBeFalse()
        ->and($child->fresh()->trashed())->toBeFalse()
        ->and($grandchild->fresh()->path)->toBe('about/team/lead')
        ->and(trashedEntry($earlier->id)->trashed())->toBeTrue()
        ->and(trashedEntry($earlier->id)->deleted_at->lt(now()->subHours(12)))->toBeTrue()
        ->and($restored->fresh()->path)->toBe('about');
});

test('deleting for good removes every trashed record under the page, their redirects and usages, and a group left empty', function () {
    [$root, $child, $grandchild] = trashTree();
    $earlier = Entry::factory()->childOf($root)->create(['slug' => 'old', 'path' => 'about/old']);
    $translation = Entry::factory()->translationOf($child, 'uk')->create(['slug' => 'komanda', 'path' => 'komanda']);
    $media = Media::factory()->image()->create();

    ResourceRedirect::create(['resource' => 'pages', 'locale' => 'en', 'path' => 'old-about', 'record_key' => $root->id]);
    ResourceRedirect::create(['resource' => 'pages', 'locale' => 'en', 'path' => 'about/old-lead', 'record_key' => $grandchild->id]);
    MediaUsage::sync($root, 'image', [$media->id]);
    MediaUsage::sync($grandchild, 'body', [$media->id]);
    MediaUsage::sync($earlier, 'image', [$media->id]);
    MediaUsage::sync($root, 'shared.photos', [$media->id]);
    MediaUsage::sync($child, 'shared.photos', [$media->id]);
    MediaUsage::sync($translation, 'shared.photos', [$media->id]);
    MediaUsage::sync($translation, 'image', [$media->id]);

    $this->travel(-1)->days();
    trashRecord($this->editor, $earlier);
    $this->travelBack();
    trashRecord($this->editor, $root);
    $trashedRoot = trashedEntry($root->id);
    $before = Entry::withTrashed()->count();
    $announced = $trashedRoot->descendantsCount();

    deleteRecordForGood($this->editor, $trashedRoot);

    expect($announced)->toBe(3)
        ->and($before - Entry::withTrashed()->count())->toBe($announced + 1)
        ->and(Entry::withTrashed()->pluck('id')->all())->toBe([$translation->id])
        ->and(ResourceRedirect::query()->count())->toBe(0)
        ->and(EntryGroup::query()->pluck('id')->sort()->values()->all())->toBe([$child->entry_group_id])
        ->and(MediaUsage::query()->get()->map(fn (MediaUsage $usage): string => $usage->usable_type.':'.$usage->field)->sort()->values()->all())
        ->toBe(['entry:image', 'entry:shared.photos'])
        ->and(MediaUsage::query()->where('usable_id', $translation->id)->where('field', 'image')->exists())->toBeTrue();
});

test('no live record can sit under a trashed one, so deleting for good never reaches a live record', function () {
    [$root, $child] = trashTree();
    $elsewhere = Entry::factory()->page()->create(['slug' => 'about-us', 'path' => 'about-us']);

    trashRecord($this->editor, $root);

    expect(Entry::query()->where('path', 'like', 'about/%')->count())->toBe(0)
        ->and(fn () => saveEntry($this->editor, 'pages', 'en', [
            'title' => 'New', 'slug' => 'new', 'status' => 'draft', 'parent_id' => $root->id,
        ]))->toThrow(ValidationException::class);

    deleteRecordForGood($this->editor, trashedEntry($root->id));

    expect(Entry::withTrashed()->pluck('id')->all())->toBe([$elsewhere->id]);
});

test('after deleting a page for good its address and everything under it are free again', function () {
    [$root, $child] = trashTree();

    $this->travel(-1)->days();
    trashRecord($this->editor, $child);
    $this->travelBack();
    trashRecord($this->editor, $root);
    deleteRecordForGood($this->editor, trashedEntry($root->id));

    $pages = app(ContentTypes::class)->get('pages');
    $about = saveEntry($this->editor, $pages->key(), 'en', ['title' => 'About', 'slug' => 'about', 'status' => 'draft']);
    $team = saveEntry($this->editor, $pages->key(), 'en', ['title' => 'Team', 'slug' => 'team', 'status' => 'draft', 'parent_id' => $about->id]);

    expect($about->path)->toBe('about')
        ->and($team->path)->toBe('about/team')
        ->and($about->descendantsCount())->toBe(1)
        ->and(Entry::onlyTrashed()->count())->toBe(0);
});

test('only a record in the trash is deleted for good', function () {
    $page = Entry::factory()->page()->create();

    expect(fn () => deleteRecordForGood($this->editor, $page))
        ->toThrow(ProtectedActionException::class, __('hata::content.entry.not_trashed'))
        ->and($page->fresh())->not->toBeNull();
});

test('trashing and deleting need the type\'s delete, restoring its edit', function () {
    $page = Entry::factory()->page()->create();
    $withoutDelete = User::factory()->withPermissions(['pages.view', 'pages.edit'])->create();
    $withoutEdit = User::factory()->withPermissions(['pages.view', 'pages.delete'])->create();

    expect(fn () => trashRecord($withoutDelete, $page))->toThrow(AuthorizationException::class);

    trashRecord($withoutEdit, $page);

    expect(fn () => restoreRecord($withoutEdit, $page))->toThrow(AuthorizationException::class)
        ->and(fn () => deleteRecordForGood($withoutDelete, $page))->toThrow(AuthorizationException::class)
        ->and($page->fresh()->trashed())->toBeTrue();
});

test('pruning deletes what was trashed more than the configured days ago, with everything in the trash under it', function () {
    expect(config('hata.content.trash_days'))->toBe(30);

    [$old, $oldChild, $oldGrandchild] = trashTree('old');
    [$recent, $recentChild] = trashTree('recent');
    $live = Entry::factory()->page()->create(['slug' => 'live', 'path' => 'live']);

    $this->travel(-40)->days();
    trashRecord($this->editor, $oldChild);
    trashRecord($this->editor, $recentChild);
    $this->travelBack();

    $this->travel(-31)->days();
    trashRecord($this->editor, $old);
    $this->travelBack();

    $this->travel(-29)->days();
    trashRecord($this->editor, $recent);
    $this->travelBack();

    // Removed: old (31 days) with old/team and old/team/lead (40); recent/team and its child (40) on their own.
    expect(app(PruneRecordTrash::class)->handle())->toBe(5)
        ->and(Entry::withTrashed()->pluck('id')->sort()->values()->all())->toBe([$recent->id, $live->id])
        ->and(trashedEntry($recent->id)->trashed())->toBeTrue()
        ->and(EntryGroup::query()->whereKey($old->entry_group_id)->exists())->toBeFalse()
        ->and(trashedEntry($oldGrandchild->id))->toBeNull();
});

test('pruning a record also removes a record under it trashed after the cut-off', function () {
    // Not reachable through the actions (a child is never trashed after its parent); the rule holds anyway.
    [$root, $child, $grandchild] = trashTree();
    Entry::withTrashed()->whereKey($root->id)->update(['deleted_at' => now()->subDays(31)]);
    Entry::withTrashed()->whereKey([$child->id, $grandchild->id])->update(['deleted_at' => now()->subDays(5)]);

    expect(app(PruneRecordTrash::class)->handle())->toBe(3)
        ->and(Entry::withTrashed()->count())->toBe(0);
});

test('pruning removes nothing while the trash keeps records for less than a day', function (int $days) {
    [$root] = trashTree();
    Entry::withTrashed()->whereKey($root->id)->update(['deleted_at' => now()->subDays(400)]);
    config(['hata.content.trash_days' => $days]);

    expect(app(PruneRecordTrash::class)->handle())->toBe(0)
        ->and(trashedEntry($root->id)?->trashed())->toBeTrue();
})->with([0, -1]);

test('hata:resources-prune-trash prunes the content types and runs daily', function () {
    $page = Entry::factory()->page()->create();
    $this->travel(-31)->days();
    trashRecord($this->editor, $page);
    $this->travelBack();

    $this->artisan('hata:resources-prune-trash')->expectsOutputToContain('Removed 1 trashed record(s).')->assertSuccessful();

    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'hata:resources-prune-trash'));

    expect(trashedEntry($page->id))->toBeNull()
        ->and($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});

test('a file deleted while its page is in the trash is gone from the page once it is restored', function () {
    $image = Media::factory()->image()->create();
    $kept = Media::factory()->image()->create();

    $page = saveEntry($this->editor, 'pages', 'en', [
        'title' => 'About',
        'slug' => 'about',
        'status' => 'draft',
        'image_id' => $image->id,
        'body' => '<p>Text</p><img data-media-id="'.$image->id.'" alt="Gone"><img data-media-id="'.$kept->id.'" alt="Kept">',
    ]);

    trashRecord($this->editor, $page);
    $admin = User::factory()->withPermissions(['admin.access', 'media.view', 'media.delete'])->create();
    app(DeleteMedia::class)->handle($admin, $image);

    $restored = restoreRecord($this->editor, trashedEntry($page->id))->fresh();

    expect($restored->image_id)->toBeNull()
        ->and($restored->body)->not->toContain('data-media-id="'.$image->id.'"')
        ->and($restored->body)->toContain('<p>Text</p>', 'data-media-id="'.$kept->id.'"');
});

test('a record restored by another request between the purge\'s selection and its delete survives with its usages', function () {
    [$root, $child] = trashTree();
    $media = Media::factory()->image()->create();
    MediaUsage::sync($child, 'image', [$media->id]);

    trashRecord($this->editor, $root);

    $restored = false;

    // right after the purge has read the trashed records below the root (SQLite has no row locks to stop this)
    DB::listen(function (QueryExecuted $query) use (&$restored, $child): void {
        $sql = strtolower($query->sql);

        if (! $restored && str_starts_with($sql, 'select') && str_contains($sql, ' like ')) {
            $restored = true;
            Entry::withTrashed()->whereKey($child->id)->update(['deleted_at' => null, 'parent_id' => null, 'path' => 'team']);
        }
    });

    $pages = app(ContentTypes::class)->get('pages');
    $removed = app(ForceDeleteRecord::class)->purge($pages->newModel(), [$root->id], null, $pages);

    expect($restored)->toBeTrue()
        ->and($removed)->toBe(2) // the root and the record below the child, still in the trash
        ->and(trashedEntry($root->id))->toBeNull()
        ->and($child->fresh())->not->toBeNull()
        ->and(MediaUsage::query()->where('usable_id', $child->id)->where('field', 'image')->exists())->toBeTrue();
});

test('a child restored under its parent during the purge keeps its redirects and leaves the purged parent for the base', function () {
    [$root, $child, $grandchild] = trashTree();
    trashRecord($this->editor, $root);
    ResourceRedirect::query()->insert([
        'resource' => 'pages', 'locale' => 'en', 'path' => 'old-team', 'record_key' => $child->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $restored = false;

    // right after the purge has read the trashed records below the root: the child comes back where it was, under the
    // root (SQLite has no row locks to stop this)
    DB::listen(function (QueryExecuted $query) use (&$restored, $child, $grandchild): void {
        $sql = strtolower($query->sql);

        if (! $restored && str_starts_with($sql, 'select') && str_contains($sql, ' like ')) {
            $restored = true;
            Entry::withTrashed()->whereKey([$child->id, $grandchild->id])->update(['deleted_at' => null]);
        }
    });

    $pages = app(ContentTypes::class)->get('pages');
    $removed = app(ForceDeleteRecord::class)->purge($pages->newModel(), [$root->id], null, $pages);
    $child = Entry::query()->find($child->id);

    expect($restored)->toBeTrue()
        ->and($removed)->toBe(1)
        ->and(trashedEntry($root->id))->toBeNull()
        ->and($child)->not->toBeNull()
        ->and($child?->parent_id)->toBeNull()
        ->and($child?->path)->toBe('team')
        ->and(Entry::query()->find($grandchild->id)?->path)->toBe('team/lead')
        ->and(ResourceRedirect::query()->where('record_key', $child?->id)->where('path', 'old-team')->exists())->toBeTrue();
});
