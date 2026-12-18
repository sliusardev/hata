<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\EmptyRecordTrash;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Actions\Resources\PublishRecord;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Actions\Resources\SetRecordStatus;
use Hata\Actions\Resources\UnpublishRecord;
use Hata\Content\BlocksResource;
use Hata\Content\BlockType;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Resources\ResourceTranslations;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;
use Tests\Fixtures\Resources\Machine;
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
    return new ListContext(promoGroup()->target(), null, $tab, resource: promoGroup(), trash: $tab === 'trash');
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

it('refuses members of another model', function () {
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

        public function scopeToMembers(Builder $query, array $members): void {}

        public function table(): array
        {
            return [];
        }
    };

    expect(fn () => app(Resources::class)->register($mixed))->toThrow(InvalidArgumentException::class, 'is over');
    expect(app(Resources::class)->find('mixed-group'))->toBeNull();
});

it('checks a block type registered after All blocks as All blocks checks its members', function () {
    $foreign = new class extends BlockType
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'late-machines';
        }

        public function navigationIcon(): string
        {
            return 'cube';
        }
    };

    // All blocks is registered already; the type a module registers late is checked when it registers
    app(Resources::class);

    expect(fn () => app(ContentTypes::class)->register($foreign))
        ->toThrow(InvalidArgumentException::class, 'The resource group ['.BlocksResource::class.'] is over ['.Entry::class.']: its member')
        ->and(app(ContentTypes::class)->find('late-machines'))->toBeNull();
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

afterEach(function () {
    PromoBlocksResource::$types = ['banners', 'teasers'];
});

/**
 * Registers a block type of the key beside banners and teasers, with what the closure changes, and puts it in the
 * fixture group.
 *
 * @param  array<string, mixed>  $overrides  `readOnly`, `without`
 */
function promoMember(string $key, array $overrides = []): Resource
{
    $type = new class($key, $overrides) extends BannersBlockType
    {
        /**
         * @param  array<string, mixed>  $overrides
         */
        public function __construct(private string $typeKey, private array $overrides) {}

        public function key(): string
        {
            return $this->typeKey;
        }

        public function readOnly(): bool
        {
            return (bool) ($this->overrides['readOnly'] ?? false);
        }

        protected function without(): array
        {
            return [...parent::without(), ...($this->overrides['without'] ?? [])];
        }
    };

    app(ContentTypes::class)->register($type);
    PromoBlocksResource::$types = [...PromoBlocksResource::$types, $key];

    return app(Resources::class)->get($key);
}

it('lists only the records of the members the user may view, in its rows, counts and actions', function () {
    // no permission of the teasers at all (content's `view` also comes with `create` or `edit`)
    $user = promoEditor();
    $banner = Entry::factory()->create(['type' => 'banners', 'title' => 'Spring sale']);
    $teaser = Entry::factory()->create(['type' => 'teasers', 'title' => 'Secret teaser']);
    $trashedTeaser = Entry::factory()->create(['type' => 'teasers', 'title' => 'Old teaser']);
    $trashedTeaser->delete();

    $list = promoList()->assertOk()->assertSee('Spring sale')->assertDontSee('Secret teaser');

    expect($list->instance()->counts['all'])->toBe(1)
        ->and($list->instance()->counts['trash'])->toBe(0);

    // a forged id of a record outside the user's members is gone, never acted on
    promoList()->call('runRowAction', 'unpublish', $teaser->id)->assertDispatched('toast-show', recordGoneToast());
    promoList()->call('deleteRecord', $teaser->id)->assertDispatched('toast-show', recordGoneToast());
    promoList()->call('confirmRowAction', 'delete', $teaser->id)->assertDispatched('toast-show', recordGoneToast());
    promoList()->set('selected', [(string) $banner->id, (string) $teaser->id])->call('runBulkAction', 'delete');
    promoList(['tab' => 'trash'])->call('runRowAction', 'force-delete', $trashedTeaser->id)->assertDispatched('toast-show', recordGoneToast());

    expect($banner->fresh()->trashed())->toBeTrue()
        ->and($teaser->fresh()->trashed())->toBeFalse()
        ->and(Entry::withTrashed()->find($trashedTeaser->id))->not->toBeNull()
        ->and($user->can('teasers.view'))->toBeFalse();
});

it('treats a record whose member left the group as gone, from its dialog and in a bulk action', function () {
    promoEditor(['view', 'edit', 'delete']);
    $teaser = Entry::factory()->create(['type' => 'teasers']);
    $banner = Entry::factory()->create(['type' => 'banners']);
    $list = promoList();
    $bulk = promoList()->set('selected', [(string) $teaser->id, (string) $banner->id]);

    PromoBlocksResource::$types = ['banners'];

    $list->call('confirmRowAction', 'delete', $teaser->id)->assertSet('showDeleteModal', false)->assertDispatched('toast-show', recordGoneToast());
    $bulk->call('runBulkAction', 'delete');

    expect($teaser->fresh()->trashed())->toBeFalse()
        ->and($banner->fresh()->trashed())->toBeTrue();
});

it('offers Publish only for a record whose member sets the publication, and refuses it otherwise', function () {
    $quiet = promoMember('quiet', ['without' => ['publication']]);
    $user = promoEditor(['view']);
    $user->givePermissionTo(Permission::findOrCreate('quiet.view', 'web'), Permission::findOrCreate('quiet.edit', 'web'));
    $draft = Entry::factory()->create(['type' => 'quiet', 'status' => EntryStatus::Draft]);
    $banner = Entry::factory()->create(['type' => 'banners', 'status' => EntryStatus::Draft]);

    $list = promoList();
    $context = promoContext();
    $offers = fn (Model $record, string $key): bool => collect($list->instance()->listRowActions)
        ->contains(fn ($action) => $action->key === $key && $action->allows($user, $record, $context, $list->instance()));

    expect(promoGroup()->publishesInForm())->toBeTrue()
        ->and($quiet->publishesInForm())->toBeFalse()
        ->and($offers($banner, 'publish'))->toBeTrue()
        ->and($offers($draft, 'publish'))->toBeFalse();

    expect(fn () => app(SetRecordStatus::class)->handle($user, promoGroup(), $draft, EntryStatus::Published))->toThrow(AuthorizationException::class);
    expect(app(PublishRecord::class)(Entry::query()->whereKey([$draft->id, $banner->id])->get(), $user, $context))
        ->toBe(trans_choice('hata::resources.messages.published_many', 1).' '.trans_choice('hata::resources.messages.status_refused_many', 1))
        ->and($draft->fresh()->status)->toBe(EntryStatus::Draft);
});

it('shows a read-only member\'s rows with View, never Edit or Delete', function () {
    promoMember('notices', ['readOnly' => true]);
    $user = promoEditor();
    $user->givePermissionTo(Permission::findOrCreate('notices.view', 'web'));
    $notice = Entry::factory()->create(['type' => 'notices']);

    $list = promoList();
    $context = promoContext();
    $keys = collect($list->instance()->listRowActions)
        ->filter(fn ($action) => $action->allows($user, $notice, $context, $list->instance()))
        ->map(fn ($action) => $action->key)->values()->all();

    expect($keys)->toContain('show')->not->toContain('edit', 'delete', 'publish', 'unpublish');
});

it('draws the translation chips of each row with its member\'s links and titles', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    promoEditor(['view', 'create', 'edit']);
    $banner = Entry::factory()->create(['type' => 'banners', 'locale' => 'en', 'title' => 'Spring sale']);
    $ukrainian = Entry::factory()->translationOf($banner, 'uk')->create(['title' => 'Весняний розпродаж']);
    $teaser = Entry::factory()->create(['type' => 'teasers', 'locale' => 'en']);
    $teasers = app(Resources::class)->get('teasers');

    promoList()
        ->assertSeeHtml('data-test="translations-'.$banner->id.'"')
        ->assertSeeHtml('href="'.app(Resources::class)->get('banners')->getUrl('edit', ['record' => $ukrainian->id]).'"')
        ->assertSeeHtml('— Весняний розпродаж"')
        ->assertSeeHtml('href="'.e($teasers->getUrl('create', ['from' => $teaser->id, 'locale' => 'uk'])).'"');
});

it('refuses a group as a member, a member that disagrees on the trash, and a tree', function (Closure $member, string $message) {
    $group = new class($member) extends PromoBlocksResource
    {
        public function __construct(private Closure $member) {}

        public function key(): string
        {
            return 'odd-group';
        }

        public function members(): array
        {
            return [app(Resources::class)->get('banners'), ($this->member)()];
        }
    };

    expect(fn () => app(Resources::class)->register($group))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a group' => [fn () => promoGroup(), 'cannot hold the group'],
    'no trash' => [fn () => new class extends BannersBlockType
    {
        public function kind(): ResourceKind
        {
            return ResourceKind::Core;
        }
    }, 'must agree on publishing, trash and translation'],
    'a tree' => [fn () => app(Resources::class)->get('pages'), 'may not be a tree'],
]);

it('asks each member\'s access once per action and user in a request', function () {
    $user = promoEditor(['view']);
    $group = new class extends PromoBlocksResource
    {
        public int $asked = 0;

        public function key(): string
        {
            return 'counted-group';
        }

        public function members(): array
        {
            $this->asked++;

            return parent::members();
        }
    };

    $group->allowedMembers('view', $user);
    $group->allowedMembers('view', $user);
    $group->can('view', $user);
    $group->trashMembers($user);

    // `view` once, `delete` once
    expect($group->asked)->toBe(2);
});

it('prunes the switched-off members a group names through its list', function () {
    $old = Entry::factory()->create(['type' => 'teasers']);
    $old->delete();
    Entry::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(31)]);
    config(['hata.content.disabled_types' => ['teasers']]);

    $group = new class extends PromoBlocksResource
    {
        public function prunableMembers(): array
        {
            return [app(Resources::class)->get('banners'), app(Resources::class)->get('teasers')];
        }
    };

    expect(promoGroup()->members())->toHaveCount(1)
        ->and(app(PruneRecordTrash::class)->forResource($group))->toBe(1)
        ->and(Entry::withTrashed()->find($old->id))->toBeNull();
});

it('reads the group list in the same number of queries whatever its records and members', function () {
    promoEditor(['view', 'edit', 'delete']);
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        promoList()->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    PromoBlocksResource::$types = ['banners'];
    Entry::factory()->count(2)->create(['type' => 'banners']);
    // the first list of the test also reads what a request reads once (the user's permissions)
    $queries();
    $few = $queries();

    PromoBlocksResource::$types = ['banners', 'teasers'];
    Entry::factory()->count(5)->create(['type' => 'banners']);
    Entry::factory()->count(5)->create(['type' => 'teasers']);

    expect($queries())->toBe($few);
});

/**
 * The promo group telling its rows apart in memory by their `type` (`memberColumns()`).
 */
function promoGroupWithColumns(): PromoBlocksResource
{
    return new class extends PromoBlocksResource
    {
        public function memberColumns(): array
        {
            return ['type'];
        }
    };
}

/**
 * A banner in English with a row of its group in Ukrainian of the type given (written straight to the table, as an
 * import or a type changed by hand would leave it).
 */
function promoGroupRows(string $otherType): array
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    $banner = Entry::factory()->create(['type' => 'banners', 'locale' => 'en', 'title' => 'Spring sale']);
    $other = Entry::factory()->translationOf($banner, 'uk')->create(['title' => 'Інший']);
    Entry::withTrashed()->whereKey($other->id)->update(['type' => $otherType]);

    return [$banner, $other->fresh()];
}

it('hides, in memory, a translation row no member owns, and one of a member the user may not view', function (string $otherType, array $teasers) {
    [$banner, $other] = promoGroupRows($otherType);
    $user = promoEditor($teasers);
    // the user's permissions are read once a request, before the list asks
    promoGroup()->allowedMembers('view', $user);
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    ResourceTranslations::load(promoGroupWithColumns(), [$banner], $user);
    $group = $banner->getRelation(ResourceTranslations::RELATION);

    expect($queries)->toBe(1)
        ->and($group->hides($other))->toBeTrue()
        ->and($group->hides($banner))->toBeFalse();
})->with([
    'a type that is no member' => ['ghosts', ['view']],
    'a member the user may not view' => ['teasers', []],
]);

it('keeps the row of a member the user may view, and a group without memberColumns() asks its query', function () {
    [$banner, $other] = promoGroupRows('teasers');
    $user = promoEditor(['view']);

    ResourceTranslations::load(promoGroupWithColumns(), [$banner], $user);

    expect($banner->getRelation(ResourceTranslations::RELATION)->hides($other))->toBeFalse();

    // without memberColumns() the rows are checked by the members' query: one query more, the unviewable left out
    $viewer = promoEditor();
    promoGroup()->allowedMembers('view', $viewer);
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    ResourceTranslations::load(promoGroup(), [$banner], $viewer);

    expect($queries)->toBe(2)
        ->and($banner->getRelation(ResourceTranslations::RELATION)->hides($other))->toBeTrue();
});

it('names the members once in its query, and narrows only to its own members', function () {
    $group = promoGroup();
    $banners = app(Resources::class)->get('banners');
    $teasers = app(Resources::class)->get('teasers');
    $outsider = app(ContentTypes::class)->get('pages');

    $sql = $group->membersQuery([$banners, $teasers])->toSql();

    expect(preg_match_all('/type[`"]? in \(/', $sql))->toBe(1)
        ->and($group->membersQuery([$banners, $outsider])->getBindings())->toBe(['banners']);
});

it('drops its narrowing flag when the query it reads throws', function () {
    $group = new class extends PromoBlocksResource
    {
        public static bool $throws = true;

        public function getEloquentQuery(): Builder
        {
            if (self::$throws) {
                throw new RuntimeException('broken');
            }

            return parent::getEloquentQuery();
        }
    };

    expect(fn () => $group->membersQuery($group->members()))->toThrow(RuntimeException::class);

    $group::$throws = false;

    // the group's own query names its members again: the flag did not stay set
    expect(preg_match('/type[`"]? in \(/', $group->getEloquentQuery()->toSql()))->toBe(1);
});

it('empties no trash for a Type filter naming a member the user may not view', function () {
    promoEditor();
    $teaser = Entry::factory()->create(['type' => 'teasers', 'locale' => 'en']);
    $teaser->delete();
    $banner = Entry::factory()->create(['type' => 'banners', 'locale' => 'en']);
    $banner->delete();
    $user = auth()->user();

    // the promo group has no Type filter: its listed members are every viewable one, which a forged value cannot widen
    expect(array_map(fn (Resource $member): string => $member->key(), promoGroup()->emptiedMembers($user, ['type' => 'teasers'])))->toBe(['banners']);

    promoList(['tab' => 'trash', 'filter' => ['type' => 'teasers']])->call('emptyTrash');

    expect(Entry::withTrashed()->find($teaser->id))->not->toBeNull()
        ->and(Entry::withTrashed()->find($banner->id))->toBeNull();
});
