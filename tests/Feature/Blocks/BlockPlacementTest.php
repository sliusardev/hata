<?php

use App\Models\User;
use Hata\Actions\Blocks\SaveBlockPlacement;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Content\Types\PostsType;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Content\BannersBlockType;

beforeEach(function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true],
        ],
        'content_default_locale' => 'en',
    ]);
});

function placementEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'banners.edit'])->create();
}

/**
 * @param  array<string, mixed>  $data
 */
function placementErrors(EntryGroup $group, array $data): array
{
    try {
        app(SaveBlockPlacement::class)->handle(placementEditor(), $group, $data);
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

it('stores a placement for a block group, then updates the same row', function () {
    $banner = Entry::factory()->create(['type' => 'banners']);
    $page = Entry::factory()->create(['type' => 'pages']);

    $placement = app(SaveBlockPlacement::class)->handle(placementEditor(), $banner->group, [
        'position' => 'footer',
        'order' => 3,
        'visibility' => 'only',
        'targets' => ['home', ['group' => $page->entry_group_id, 'children' => true]],
        'fallback' => true,
    ]);

    expect($placement->entry_group_id)->toBe($banner->entry_group_id)
        ->and($placement->position)->toBe('footer')
        ->and($placement->order)->toBe(3)
        ->and($placement->visibility)->toBe('only')
        ->and($placement->targets)->toBe(['home', ['group' => $page->entry_group_id, 'children' => true]])
        ->and($placement->fallback)->toBeTrue()
        ->and($banner->group->placement->is($placement))->toBeTrue();

    app(SaveBlockPlacement::class)->handle(placementEditor(), $banner->group, [
        'position' => null,
        'visibility' => 'types',
        'targets' => ['pages'],
    ]);

    $stored = BlockPlacement::query()->sole();

    expect($stored->id)->toBe($placement->id)
        ->and($stored->position)->toBeNull()
        ->and($stored->order)->toBe(0)
        ->and($stored->visibility)->toBe('types')
        ->and($stored->targets)->toBe(['pages'])
        ->and($stored->fallback)->toBeFalse();

    app(SaveBlockPlacement::class)->handle(placementEditor(), $banner->group, ['position' => 'header', 'visibility' => 'all']);

    expect(BlockPlacement::query()->sole()->targets)->toBeNull();
});

it('needs the edit permission of the block type', function () {
    $banner = Entry::factory()->create(['type' => 'banners']);
    $actor = User::factory()->withPermissions(['admin.access', 'banners.view', 'pages.edit'])->create();

    expect(fn () => app(SaveBlockPlacement::class)->handle($actor, $banner->group, ['position' => 'footer', 'visibility' => 'all']))
        ->toThrow(AuthorizationException::class);

    expect(BlockPlacement::query()->count())->toBe(0);
});

it('refuses a group that is not a block', function () {
    $page = Entry::factory()->create(['type' => 'pages']);
    $actor = User::factory()->withPermissions(['admin.access', 'pages.edit'])->create();

    expect(fn () => app(SaveBlockPlacement::class)->handle($actor, $page->group, ['position' => 'footer', 'visibility' => 'all']))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.placement.not_a_block'));

    expect(BlockPlacement::query()->count())->toBe(0);
});

it('rejects invalid placements', function (array $data, string $field) {
    $banner = Entry::factory()->create(['type' => 'banners']);

    expect(placementErrors($banner->group, $data))->toContain($field)
        ->and(BlockPlacement::query()->count())->toBe(0);
})->with([
    'a position with capitals' => [['position' => 'Footer', 'visibility' => 'all'], 'position'],
    'a position with a trailing hyphen' => [['position' => 'footer-', 'visibility' => 'all'], 'position'],
    'a position too long' => [['position' => str_repeat('a', 65), 'visibility' => 'all'], 'position'],
    'an unknown visibility' => [['position' => 'footer', 'visibility' => 'some'], 'visibility'],
    'no visibility' => [['position' => 'footer'], 'visibility'],
    'a negative order' => [['position' => 'footer', 'visibility' => 'all', 'order' => -1], 'order'],
    'only without targets' => [['position' => 'footer', 'visibility' => 'only', 'targets' => []], 'targets'],
    'a target that is a string' => [['position' => 'footer', 'visibility' => 'except', 'targets' => ['about']], 'targets.0'],
    'a target without a group' => [['position' => 'footer', 'visibility' => 'only', 'targets' => [['children' => true]]], 'targets.0.group'],
    'a missing group' => [['position' => 'footer', 'visibility' => 'only', 'targets' => [['group' => 999999]]], 'targets.0.group'],
    'children that are not a flag' => [['position' => 'footer', 'visibility' => 'only', 'targets' => [['group' => 1, 'children' => 'yes']]], 'targets.0.children'],
    'an unknown type' => [['position' => 'footer', 'visibility' => 'types', 'targets' => ['news']], 'targets.0'],
    'types without targets' => [['position' => 'footer', 'visibility' => 'types'], 'targets'],
]);

it('accepts only groups and types that have public addresses as targets', function () {
    $banner = Entry::factory()->create(['type' => 'banners']);
    $other = Entry::factory()->create(['type' => 'banners']);

    expect(placementErrors($banner->group, ['visibility' => 'only', 'targets' => [['group' => $other->entry_group_id]]]))->toBe(['targets.0.group'])
        ->and(placementErrors($banner->group, ['visibility' => 'types', 'targets' => ['banners']]))->toBe(['targets.0']);

    app(ContentTypes::class)->register(new PostsType);
    $category = Entry::factory()->create(['type' => 'posts']);

    expect(placementErrors($banner->group, ['visibility' => 'types', 'targets' => ['posts']]))->toBe([])
        ->and(placementErrors($banner->group, ['visibility' => 'except', 'targets' => [['group' => $category->entry_group_id]]]))->toBe([]);

    // A routable type that is switched off keeps its place in a rule, and so do its records: switching it back on
    // restores everything (the public side leaves them out meanwhile).
    app(SiteSettings::class)->put(['content_disabled_types' => ['posts']]);

    expect(placementErrors($banner->group, ['visibility' => 'types', 'targets' => ['posts']]))->toBe([])
        ->and(placementErrors($banner->group, ['visibility' => 'except', 'targets' => [['group' => $category->entry_group_id]]]))->toBe([]);
});

it('removes the placement when the block is deleted for good', function () {
    $banner = Entry::factory()->create(['type' => 'banners', 'deleted_at' => now()]);
    $kept = Entry::factory()->create(['type' => 'banners']);
    $actor = User::factory()->withPermissions(['admin.access', 'banners.edit', 'banners.delete'])->create();

    app(SaveBlockPlacement::class)->handle($actor, $banner->group, ['position' => 'footer', 'visibility' => 'all']);
    app(SaveBlockPlacement::class)->handle($actor, $kept->group, ['position' => 'footer', 'visibility' => 'all']);

    app(ForceDeleteRecord::class)->handle($actor, $banner->type(), $banner);

    expect(BlockPlacement::query()->pluck('entry_group_id')->all())->toBe([$kept->entry_group_id])
        ->and(EntryGroup::query()->whereKey($banner->entry_group_id)->exists())->toBeFalse();
});

it('keeps the placement with the original group when a translation is unlinked', function () {
    $english = Entry::factory()->create(['type' => 'banners']);
    $ukrainian = Entry::factory()->translationOf($english, 'uk')->create();
    $actor = placementEditor();
    $groupId = $english->entry_group_id;

    app(SaveBlockPlacement::class)->handle($actor, $english->group, ['position' => 'footer', 'visibility' => 'all']);

    app(UnlinkTranslation::class)->handle($actor, $ukrainian->type(), $ukrainian);

    expect($ukrainian->entry_group_id)->not->toBe($groupId)
        ->and(EntryGroup::query()->find($groupId)->placement?->position)->toBe('footer')
        ->and(EntryGroup::query()->find($ukrainian->entry_group_id)->placement)->toBeNull();
});
