<?php

use App\Models\User;
use Hata\Actions\Blocks\SaveBlockPlacement;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Enums\SystemRole;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;

/*
 * The block types' trash is pruned by the resources' prune, each type over its own rows, with the rules the block
 * types had from content's own prune (removed in roadmap item 7).
 */

beforeEach(function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    app(ContentTypes::class)->register(new TeasersBlockType);
    seedRolesAndPermissions();
});

function trashedBlock(string $type, int $daysAgo): Entry
{
    $block = Entry::factory()->create(['type' => $type]);
    $block->delete();
    Entry::withTrashed()->whereKey($block->id)->update(['deleted_at' => now()->subDays($daysAgo)]);

    return $block;
}

it('deletes for good the blocks trashed more than the trash days ago, and keeps the others', function () {
    $old = trashedBlock('banners', 31);
    $recent = trashedBlock('banners', 29);
    $live = Entry::factory()->create(['type' => 'banners']);

    expect(app(PruneRecordTrash::class)->handle())->toBe(1)
        ->and(Entry::withTrashed()->find($old->id))->toBeNull()
        ->and(Entry::withTrashed()->find($recent->id))->not->toBeNull()
        ->and(Entry::query()->find($live->id))->not->toBeNull();
});

it('prunes no block while the trash keeps records for less than a day', function (int $days) {
    $old = trashedBlock('banners', 400);
    config(['hata.content.trash_days' => $days]);

    expect(app(PruneRecordTrash::class)->handle())->toBe(0)
        ->and(app(PruneRecordTrash::class)->forResource(app(Resources::class)->get('banners')))->toBe(0)
        ->and(Entry::withTrashed()->find($old->id))->not->toBeNull();
})->with([0, -1]);

it('prunes the blocks of a switched-off type too', function () {
    $old = trashedBlock('teasers', 31);
    config(['hata.content.disabled_types' => ['teasers']]);

    expect(app(PruneRecordTrash::class)->handle())->toBe(1)
        ->and(Entry::withTrashed()->find($old->id))->toBeNull();
});

it('removes a pruned block\'s emptied group with its placement, and its media usages', function () {
    $old = trashedBlock('banners', 31);
    $kept = Entry::factory()->create(['type' => 'banners']);
    $actor = User::factory()->withPermissions(['admin.access', 'banners.edit'])->create();
    app(SaveBlockPlacement::class)->handle($actor, $old->group, ['position' => 'footer', 'visibility' => 'all']);
    app(SaveBlockPlacement::class)->handle($actor, $kept->group, ['position' => 'footer', 'visibility' => 'all']);
    MediaUsage::query()->create(['media_id' => Media::factory()->create()->id, 'usable_type' => $old->getMorphClass(), 'usable_id' => $old->id, 'field' => 'image']);

    app(PruneRecordTrash::class)->handle();

    expect(EntryGroup::query()->whereKey($old->entry_group_id)->exists())->toBeFalse()
        ->and(BlockPlacement::query()->pluck('entry_group_id')->all())->toBe([$kept->entry_group_id])
        ->and(MediaUsage::query()->where('usable_id', $old->id)->where('usable_type', $old->getMorphClass())->exists())->toBeFalse();
});

it('keeps a group that still holds a translation of the pruned block', function () {
    $english = trashedBlock('banners', 31);
    $ukrainian = Entry::factory()->translationOf($english, 'uk')->create();

    app(PruneRecordTrash::class)->handle();

    expect(Entry::withTrashed()->find($english->id))->toBeNull()
        ->and(EntryGroup::query()->whereKey($ukrainian->entry_group_id)->exists())->toBeTrue();
});

it('prunes a block type\'s own rows only, in chunks', function () {
    Entry::factory()->count(205)->create(['type' => 'banners', 'deleted_at' => now()->subDays(31)]);
    $teaser = trashedBlock('teasers', 31);

    expect(app(PruneRecordTrash::class)->forResource(app(Resources::class)->get('banners')))->toBe(205)
        ->and(Entry::withTrashed()->where('type', 'banners')->count())->toBe(0)
        ->and(Entry::withTrashed()->find($teaser->id))->not->toBeNull();
});

it('prunes the block types when the Blocks list opens, at most once an hour', function () {
    $this->withoutDefer();
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
    $banner = trashedBlock('banners', 31);
    $teaser = trashedBlock('teasers', 31);

    Livewire::test('hata::admin.resources.index', ['resource' => 'blocks'])->assertOk();

    expect(Entry::withTrashed()->whereKey([$banner->id, $teaser->id])->count())->toBe(0);

    $again = trashedBlock('banners', 31);
    Livewire::test('hata::admin.resources.index', ['resource' => 'blocks']);

    expect(Entry::withTrashed()->find($again->id))->not->toBeNull();
});
