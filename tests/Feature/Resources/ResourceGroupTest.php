<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\EmptyRecordTrash;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Actions\Resources\UnpublishRecord;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;
use Tests\Fixtures\Resources\PromoBlocksResource;

beforeEach(function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    app(ContentTypes::class)->register(new TeasersBlockType);
    seedRolesAndPermissions();
    app(Resources::class)->register(new PromoBlocksResource);
    // not the hourly prune of the list: each test decides what is in the trash
    Cache::put('resources.prune_trash.promo-blocks', true, now()->addHour());
});

function promoGroup(): PromoBlocksResource
{
    $group = app(Resources::class)->get('promo-blocks');
    assert($group instanceof PromoBlocksResource);

    return $group;
}

/**
 * A user who may do everything with banners, and with teasers only what is given.
 *
 * @param  list<string>  $teasers
 */
function promoEditor(array $teasers = []): User
{
    $user = User::factory()->withPermissions([
        'admin.access',
        'banners.view', 'banners.create', 'banners.edit', 'banners.delete',
        ...array_map(fn (string $action): string => "teasers.{$action}", $teasers),
    ])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, string>  $query
 */
function promoList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'promo-blocks']);
}

function promoContext(string $tab = 'all'): ListContext
{
    return new ListContext(promoGroup()->target(), null, $tab, resource: promoGroup());
}

it('is the resource of a plain resource\'s records, and a group\'s member of a group\'s', function () {
    $machines = app(Resources::class)->get('machines');
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);

    expect($machines->isGroup())->toBeFalse()
        ->and($machines->recordResource($banner))->toBe($machines)
        ->and(promoGroup()->isGroup())->toBeTrue()
        ->and(promoGroup()->recordResource($banner)->key())->toBe('banners')
        ->and(promoGroup()->recordResource($teaser)->key())->toBe('teasers')
        ->and(promoGroup()->getRecordTitle($banner))->toBe($banner->title);

    expect(fn () => promoGroup()->recordResource(Entry::factory()->create()))->toThrow(AuthorizationException::class);
});

it('decides access through the record\'s member, and without a record through any member', function () {
    $user = promoEditor(['view']);
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);

    expect(promoGroup()->allows('delete', $user, $banner))->toBeTrue()
        ->and(promoGroup()->allows('delete', $user, $teaser))->toBeFalse()
        ->and(promoGroup()->allows('view', $user, $teaser))->toBeTrue()
        ->and(promoGroup()->allows('delete', $user))->toBeTrue()
        ->and(promoGroup()->readOnly())->toBeFalse()
        ->and(array_map(fn (Resource $member): string => $member->key(), promoGroup()->allowedMembers('delete', $user)))->toBe(['banners'])
        ->and(array_map(fn (Resource $member): string => $member->key(), promoGroup()->allowedMembers('view', $user)))->toBe(['banners', 'teasers']);

    $stranger = User::factory()->withPermissions(['admin.access'])->create();

    expect(promoGroup()->allows('view', $stranger))->toBeFalse()
        ->and(promoGroup()->allows('view', $stranger, $banner))->toBeFalse();
});

it('owns nothing: no permissions, no form, no menu item, not the resource of its model, no reindex', function () {
    expect(array_key_exists('promo-blocks', app(PermissionRegistry::class)->groups()))->toBeFalse()
        ->and(promoGroup()->hasPage('create'))->toBeFalse()
        ->and(promoGroup()->hasPage('edit'))->toBeFalse()
        ->and(promoGroup()->publicAddress())->toBeNull()
        ->and(app(Resources::class)->forModel(Entry::class))->toBeNull()
        ->and(app(Resources::class)->searchable())->not->toHaveKey('promo-blocks');

    $this->actingAs($admin = User::factory()->withRole('super-admin')->create());

    expect(json_encode(app(AdminMenu::class)->for($admin)))->not->toContain('promo-blocks')->toContain('machines');

    Livewire::test('hata::admin.resources.create', ['resource' => 'promo-blocks'])->assertNotFound();

    $this->artisan('hata:resources-reindex-search')->doesntExpectOutputToContain('promo-blocks')->assertSuccessful();
});

it('refuses members of another model, or a group as a member', function () {
    $mixed = new class extends ResourceGroup
    {
        public static string $model = Entry::class;

        public function key(): string
        {
            return 'mixed-group';
        }

        public function members(): array
        {
            return [app(Resources::class)->get('banners'), app(Resources::class)->get('machines')];
        }

        public function memberFor(Model $record): ?Resource
        {
            return null;
        }

        public function getEloquentQuery(): Builder
        {
            return $this->newModel()->newQuery();
        }

        public function table(): array
        {
            return [];
        }
    };

    expect(fn () => app(Resources::class)->register($mixed))->toThrow(InvalidArgumentException::class, 'is over');
    expect(app(Resources::class)->find('mixed-group'))->toBeNull();
});

it('lists every member\'s records, each row linked to and authorized by its own member', function () {
    promoEditor(['view']);
    $banner = Entry::factory()->create(['type' => 'banners', 'title' => 'Spring sale']);
    $teaser = Entry::factory()->create(['type' => 'teasers', 'title' => 'Read more']);
    Entry::factory()->create(['type' => 'pages', 'title' => 'About us']);

    $list = promoList()->assertOk()
        ->assertSee('Spring sale')
        ->assertSee('Read more')
        ->assertDontSee('About us')
        ->assertSeeHtml('href="'.app(Resources::class)->get('banners')->getUrl('edit', ['record' => $banner->id]).'"')
        ->assertSeeHtml('href="'.app(Resources::class)->get('teasers')->getUrl('edit', ['record' => $teaser->id]).'"');

    $records = $list->instance()->records->getCollection();
    $context = promoContext();
    $user = auth()->user();
    $rowActions = fn (Model $record): array => collect($list->instance()->listRowActions)
        ->filter(fn ($action) => $action->allows($user, $record, $context, $list->instance()))
        ->map(fn ($action) => $action->key)->values()->all();

    expect($records)->toHaveCount(2)
        ->and($rowActions($records->firstWhere('id', $banner->id)))->toContain('edit', 'delete')
        ->and($rowActions($records->firstWhere('id', $teaser->id)))->toContain('show')->not->toContain('edit', 'delete', 'publish', 'unpublish');

    promoList()->call('runRowAction', 'unpublish', $teaser->id)->assertForbidden();
    promoList()->call('confirmRowAction', 'delete', $teaser->id)->assertForbidden();
    promoList()->call('confirmRowAction', 'delete', $banner->id)->assertSet('showDeleteModal', true)
        ->call('deleteRecord', $banner->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === __('hata::resources.messages.trashed', ['title' => 'Spring sale']));

    expect($banner->fresh()->trashed())->toBeTrue();
});

it('treats a record whose member left the group as gone', function () {
    promoEditor(['view', 'edit', 'delete']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $list = promoList();

    PromoBlocksResource::$types = ['banners'];

    try {
        $list->call('deleteRecord', $teaser->id)
            ->assertOk()
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger');
    } finally {
        PromoBlocksResource::$types = ['banners', 'teasers'];
    }

    expect($teaser->fresh()->trashed())->toBeFalse();
});

it('runs bulk actions per record through its member, counting the refused ones', function () {
    $user = promoEditor(['view']);
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $picked = fn (): Collection => Entry::withTrashed()->whereKey([$banner->id, $teaser->id])->get();

    expect(app(UnpublishRecord::class)($picked(), $user, promoContext()))
        ->toBe(trans_choice('hata::resources.messages.unpublished_many', 1).' '.trans_choice('hata::resources.messages.status_refused_many', 1));

    expect(app(DeleteRecord::class)($picked(), $user, promoContext()))
        ->toBe(trans_choice('hata::resources.messages.trashed_many', 1).' '.trans_choice('hata::resources.messages.refused_many', 1))
        ->and($banner->fresh()->trashed())->toBeTrue()
        ->and($teaser->fresh()->trashed())->toBeFalse();

    $teaser->delete();

    expect(app(RestoreRecord::class)($picked(), $user, promoContext('trash')))
        ->toBe(trans_choice('hata::resources.trash.restored_many', 1).' '.trans_choice('hata::resources.trash.restore_refused_many', 1));

    expect(fn () => app(ForceDeleteRecord::class)(Entry::onlyTrashed()->whereKey($teaser->id)->get(), $user, promoContext('trash')))
        ->toThrow(ProtectedActionException::class, trans_choice('hata::resources.messages.refused_many', 1));

    $banner->delete();

    expect(app(ForceDeleteRecord::class)($picked(), $user, promoContext('trash')))
        ->toBe(trans_choice('hata::resources.trash.deleted_many', 1).' '.trans_choice('hata::resources.messages.refused_many', 1))
        ->and(Entry::withTrashed()->find($banner->id))->toBeNull()
        ->and(Entry::withTrashed()->find($teaser->id))->not->toBeNull();
});

it('words the bulk refusal through the group', function () {
    $user = promoEditor(['view']);
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);

    $group = new class extends PromoBlocksResource
    {
        public function refusedMessage(int $count, string $line = 'hata::resources.messages.refused_many'): string
        {
            return "{$count} kept: not your types.";
        }
    };
    $context = new ListContext($group->target(), null, resource: $group);

    expect(app(DeleteRecord::class)(Entry::query()->whereKey([$banner->id, $teaser->id])->get(), $user, $context))
        ->toBe(trans_choice('hata::resources.messages.trashed_many', 1).' 1 kept: not your types.');
});

it('empties the trash of each member the user may delete from, with the list\'s narrowing', function () {
    $user = promoEditor(['view']);
    $english = Entry::factory()->create(['type' => 'banners', 'locale' => 'en']);
    $other = Entry::factory()->create(['type' => 'banners', 'locale' => 'en']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $page = Entry::factory()->create(['type' => 'pages']);
    collect([$english, $other, $teaser, $page])->each->delete();

    $removed = app(EmptyRecordTrash::class)->handle($user, promoGroup(), fn (Builder $query) => $query->whereKeyNot($other->id));

    expect($removed)->toBe(1)
        ->and(Entry::withTrashed()->find($english->id))->toBeNull()
        ->and(Entry::withTrashed()->find($other->id))->not->toBeNull()
        ->and(Entry::withTrashed()->find($teaser->id))->not->toBeNull()
        ->and(Entry::withTrashed()->find($page->id))->not->toBeNull();

    expect(promoGroup()->emptyTrashScope(promoContext('trash')))->toBeNull();
});

it('empties the group\'s trash from its list', function () {
    promoEditor(['view', 'edit', 'delete']);
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $banner->delete();
    $teaser->delete();

    promoList(['tab' => 'trash'])->call('confirmEmptyTrash')->call('emptyTrash')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.trash.deleted_many', 2));

    expect(Entry::withTrashed()->whereKey([$banner->id, $teaser->id])->count())->toBe(0);
});

it('prunes each member once: through the group\'s list, and as themselves in the daily prune', function () {
    $banner = Entry::factory()->create(['type' => 'banners']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $banner->delete();
    $teaser->delete();
    Entry::withTrashed()->whereKey([$banner->id, $teaser->id])->update(['deleted_at' => now()->subDays(31)]);

    expect(app(PruneRecordTrash::class)->forResource(promoGroup()))->toBe(2);

    $again = Entry::factory()->create(['type' => 'banners']);
    $again->delete();
    Entry::withTrashed()->whereKey($again->id)->update(['deleted_at' => now()->subDays(31)]);

    // the group is skipped, so the banner is counted once
    expect(app(PruneRecordTrash::class)->handle())->toBe(1);
});
