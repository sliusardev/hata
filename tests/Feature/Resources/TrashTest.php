<?php

use App\Models\User;
use Hata\Actions\Resources\EmptyRecordTrash;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Leaflet;
use Tests\Fixtures\Resources\LeafletResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new ProductResource);
    app(Resources::class)->register(new ProductCategoryResource);
    app(Resources::class)->register(new NoteResource);
    // Not the hourly prune of the list: each test decides what is in the trash.
    Cache::put('resources.prune_trash.products', true, now()->addHour());
    Cache::put('resources.prune_trash.notes', true, now()->addHour());
});

/**
 * @param  list<string>  $actions
 */
function actingAsTrashUser(array $actions = ['view', 'edit', 'delete'], string $key = 'products'): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$key}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function trashProduct(string $name, array $more = [], string $locale = 'en', ?string $group = null): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

function trashedProduct(string $name, string $when = '2026-12-01 10:00:00', string $locale = 'en', ?string $group = null): Product
{
    $product = trashProduct($name, [], $locale, $group);
    $product->forceFill(['deleted_at' => Carbon::parse($when)])->save();

    return $product;
}

function photoUsage(Product $product): MediaUsage
{
    $media = Media::factory()->image()->create();

    /** @var MediaUsage */
    return MediaUsage::query()->forceCreate(['media_id' => $media->id, 'usable_type' => $product->getMorphClass(), 'usable_id' => $product->id, 'field' => 'photo_id']);
}

/**
 * @param  array<string, mixed>  $query
 */
function trashList(array $query = ['tab' => 'trash'], string $resource = 'products'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource]);
}

it('moves a record to the trash and keeps its media usages', function () {
    actingAsTrashUser();
    $product = trashProduct('Drill');
    $usage = photoUsage($product);

    trashList([])
        ->mountAction('delete', record: $product->id)
        ->assertSee(trans_choice('hata::resources.trash.move_confirm', 30, ['title' => 'Drill']))
        ->callMountedAction()
        ->assertNotified(__('hata::resources.messages.trashed', ['title' => 'Drill']));

    expect(Product::withTrashed()->find($product->id)?->trashed())->toBeTrue()
        ->and(MediaUsage::query()->whereKey($usage->id)->exists())->toBeTrue();
});

it('lists the trash with the removal date', function () {
    actingAsTrashUser();
    Carbon::setTestNow('2026-12-10 10:00:00');
    trashProduct('Live saw');
    trashedProduct('Old drill', '2026-12-01 10:00:00');
    trashedProduct('New hammer', '2026-12-05 10:00:00');

    $list = trashList()
        ->assertSeeHtml('data-test="tab-trash"')
        ->assertSeeInOrder(['New hammer', 'Old drill'])
        ->assertDontSee('Live saw')
        ->assertSee(__('hata::resources.trash.removed_on', ['date' => 'January 4, 2027']))
        ->assertSee(__('hata::resources.trash.removed_on', ['date' => 'December 31, 2026']))
        ->assertSeeHtml('data-test="toolbar-action-emptyTrash"');

    expect($list->get('counts'))->toMatchArray(['all' => 1, 'trash' => 2]);

    trashList([])->assertSee('Live saw')->assertDontSee('Old drill');
});

it('restores', function () {
    actingAsTrashUser();
    $product = trashedProduct('Drill');

    trashList()
        ->mountAction('restore', record: $product->id)
        ->assertNotified(__('hata::resources.trash.restored', ['title' => 'Drill']));

    expect($product->fresh()?->trashed())->toBeFalse();

    $other = trashedProduct('Saw');

    trashList()
        ->set('selected', [(string) $other->id])
        ->mountAction('restore', placement: 'bulk')
        ->assertNotified(trans_choice('hata::resources.trash.restored_many', 1));

    expect($other->fresh()?->trashed())->toBeFalse();
});

it('refuses to restore into a taken language', function () {
    app(Resources::class)->register(new LeafletResource);
    $user = actingAsTrashUser(key: 'leaflets');
    $group = (string) Str::ulid();
    $trashed = Leaflet::query()->create(['title' => 'Old', 'locale' => 'en', 'translation_group' => $group]);
    $trashed->delete();
    Leaflet::query()->create(['title' => 'New', 'locale' => 'en', 'translation_group' => $group]);

    expect(fn () => app(RestoreRecord::class)->handle($user, app(Resources::class)->find('leaflets'), $trashed))
        ->toThrow(ProtectedActionException::class, __('hata::resources.trash.restore_taken'));

    expect($trashed->fresh()?->trashed())->toBeTrue();
});

it('deletes for good and frees the media', function () {
    actingAsTrashUser();
    $product = trashedProduct('Drill');
    $usage = photoUsage($product);
    $live = trashProduct('Saw');

    trashList()
        ->mountAction('forceDelete', record: $product->id)
        ->assertNotSet('mountedActions', [])
        // The dialog names the record.
        ->assertSee('“Drill” will be deleted for good. This cannot be undone.', false)
        ->callMountedAction()
        ->assertNotified(__('hata::resources.trash.deleted', ['title' => 'Drill']));

    expect(Product::withTrashed()->find($product->id))->toBeNull()
        ->and(MediaUsage::query()->whereKey($usage->id)->exists())->toBeFalse();

    // Only a record in the trash is deleted for good.
    expect(fn () => app(ForceDeleteRecord::class)->handle(User::query()->latest('id')->firstOrFail(), app(Resources::class)->find('products'), $live))
        ->toThrow(ProtectedActionException::class, __('hata::resources.trash.not_trashed'));
});

it('reports a record in use on delete for good', function () {
    actingAsTrashUser(key: 'notes');
    $note = Note::query()->create(['title' => 'Plan']);
    DB::table('fixture_note_links')->insert(['note_id' => $note->id]);
    $note->delete();

    trashList(resource: 'notes')
        ->callAction('forceDelete', record: $note->id)
        ->assertNotified(toastOf('danger', __('hata::resources.messages.in_use', ['title' => 'Plan'])));

    expect(Note::onlyTrashed()->find($note->id))->not->toBeNull();
});

it('empties the trash', function () {
    actingAsTrashUser();
    trashedProduct('One');
    trashedProduct('Two');
    $usage = photoUsage(trashedProduct('Three'));
    $live = trashProduct('Live');

    trashList()
        ->mountAction('emptyTrash', placement: 'toolbar')
        ->assertNotSet('mountedActions', [])
        ->assertSee(trans_choice('hata::resources.trash.empty_confirm', 3))
        ->callMountedAction()
        ->assertNotified(trans_choice('hata::resources.trash.deleted_many', 3));

    expect(Product::onlyTrashed()->count())->toBe(0)
        ->and(MediaUsage::query()->whereKey($usage->id)->exists())->toBeFalse()
        ->and($live->fresh())->not->toBeNull();

    // Without `delete`, there is nothing to empty.
    actingAsTrashUser(['view', 'edit']);
    trashedProduct('Four');

    trashList()->assertDontSeeHtml('data-test="toolbar-action-emptyTrash"')->mountAction('emptyTrash', placement: 'toolbar')->assertForbidden();
});

it('prunes after the trash days', function () {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $old = trashedProduct('Old', '2026-11-01 10:00:00');
    $usage = photoUsage($old);
    $recent = trashedProduct('Recent', '2026-12-05 10:00:00');
    $note = Note::query()->create(['title' => 'Old note']);
    $note->forceFill(['deleted_at' => Carbon::parse('2026-10-01')])->save();
    $live = trashProduct('Live');

    $this->artisan('hata:resources-prune-trash')
        ->expectsOutputToContain('Removed 2 trashed record(s).')
        ->assertSuccessful();

    expect(Product::withTrashed()->find($old->id))->toBeNull()
        ->and(MediaUsage::query()->whereKey($usage->id)->exists())->toBeFalse()
        ->and(Note::withTrashed()->find($note->id))->toBeNull()
        ->and($recent->fresh())->not->toBeNull()
        ->and($live->fresh())->not->toBeNull();

    $events = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

    expect($events->contains(fn (string $command): bool => str_contains($command, 'hata:resources-prune-trash')))->toBeTrue();
});

it('prunes its own resource when the list opens, at most once an hour', function () {
    $this->withoutDefer();
    actingAsTrashUser();
    Carbon::setTestNow('2026-12-10 10:00:00');
    $old = trashedProduct('Old', '2026-11-01 10:00:00');
    Cache::forget('resources.prune_trash.products');

    trashList([]);
    expect(Product::withTrashed()->find($old->id))->toBeNull();

    $again = trashedProduct('Again', '2026-11-01 10:00:00');
    trashList([]);
    expect(Product::withTrashed()->find($again->id))->not->toBeNull();
});

it('opens a trashed record read-only', function () {
    actingAsTrashUser(['view', 'create', 'edit', 'delete']);
    $group = (string) Str::ulid();
    $english = trashProduct('Drill', [], 'en', $group);
    $ukrainian = trashedProduct('Дриль', '2026-12-01 10:00:00', 'uk', $group);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id])
        ->assertOk()
        ->assertSeeHtml('data-test="trashed-callout"')
        ->assertSeeHtml('data-test="restore-record"')
        ->assertSeeHtml('data-test="force-delete-record"')
        ->assertDontSeeHtml('data-test="save-record"')
        ->assertDontSeeHtml('data-test="delete-record"')
        ->call('save')
        ->assertForbidden();

    // The trashed translation's chip opens it.
    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $english->id])
        ->assertSeeHtml('href="'.route('admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id]).'"');

    // A new translation into a language the group holds in the trash opens that record.
    Livewire::withQueryParams(['from' => (string) $english->id, 'locale' => 'uk'])
        ->test('hata::admin.resources.create', ['resource' => 'products'])
        ->assertRedirect(route('admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id]));

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id])
        ->callAction('restore')
        ->assertRedirect(route('admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id]));

    expect($ukrainian->fresh()?->trashed())->toBeFalse();

    $ukrainian->delete();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $ukrainian->id])
        ->mountAction('forceDelete')
        ->assertActionMounted('forceDelete')
        ->callMountedAction()
        ->assertRedirect(route('admin.resources.index', ['resource' => 'products', 'tab' => 'trash']));

    expect(Product::withTrashed()->find($ukrainian->id))->toBeNull();
});

it('runs row actions in the trash through onlyTrashed()', function () {
    actingAsTrashUser();
    $live = trashProduct('Live');
    $trashed = trashedProduct('Trashed');

    // A live record is not in the trash's query: the trash answers that it is gone.
    trashList()->callAction('restore', record: $live->id)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    trashList()->callAction('forceDelete', record: $live->id)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    // A trashed record is not in the other tabs' query, and Delete is refused in the trash.
    trashList([])->callAction('restore', record: $trashed->id)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    trashList()->mountAction('delete', record: $trashed->id)->assertForbidden();
    // A forged bulk selection drops what is not in the trash.
    trashList()->set('selected', [(string) $live->id])->callAction('forceDelete', placement: 'bulk');

    expect($live->fresh())->not->toBeNull()->and($live->fresh()?->trashed())->toBeFalse();

    // Without `delete`, no delete for good; without `edit`, no restore.
    actingAsTrashUser(['view', 'edit']);
    trashList()->callAction('forceDelete', record: $trashed->id)->assertForbidden();
    actingAsTrashUser(['view', 'delete']);
    trashList()->callAction('restore', record: $trashed->id)->assertForbidden();
});

it('deletes for good at once for a model without soft deletes', function () {
    $user = actingAsTrashUser(['view', 'delete'], 'machines');
    $machine = new Machine;
    $machine->forceFill(['name' => 'Press'])->save();

    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
        ->assertDontSeeHtml('data-test="tab-trash"')
        ->assertSet('activeTab', '')
        ->mountAction('delete', record: $machine->id)
        ->assertSee(__('hata::resources.actions.delete_confirm', ['title' => 'Press']))
        ->callMountedAction();

    $this->assertModelMissing($machine);

    expect(fn () => app(RestoreRecord::class)->handle($user, app(Resources::class)->find('machines'), $machine))
        ->toThrow(AuthorizationException::class);

    // no tab bar: the address's tab opens nothing but the records
    $list = Livewire::withQueryParams(['tab' => 'trash'])->test('hata::admin.resources.index', ['resource' => 'machines']);
    expect($list->instance()->openTabKey())->toBe('all')
        ->and($list->instance()->inTrashTab())->toBeFalse();
});

it('empties only what the Trash tab shows with its filters', function () {
    actingAsTrashUser();
    $english = trashedProduct('Drill');
    $ukrainian = trashedProduct('Дриль', locale: 'uk');
    $alsoUkrainian = trashedProduct('Пила', locale: 'uk');

    trashList(['tab' => 'trash', 'filter' => ['locale' => 'en']])
        ->mountAction('emptyTrash', placement: 'toolbar')
        ->assertSee(trans_choice('hata::resources.trash.empty_confirm', 1))
        ->callMountedAction()
        ->assertNotified(trans_choice('hata::resources.trash.deleted_many', 1));

    expect(Product::withTrashed()->find($english->id))->toBeNull()
        ->and(Product::onlyTrashed()->whereKey([$ukrainian->id, $alsoUkrainian->id])->count())->toBe(2);

    // While searching the button is hidden, and a forged call is refused.
    trashList(['tab' => 'trash', 'q' => 'пила'])
        ->assertDontSeeHtml('data-test="toolbar-action-emptyTrash"')
        ->callAction('emptyTrash', placement: 'toolbar')
        ->assertForbidden();

    expect(Product::onlyTrashed()->count())->toBe(2);
});

it('keeps a record restored and trashed again after the prune selected it', function () {
    Carbon::setTestNow('2026-12-10 10:00:00');
    $product = trashedProduct('Drill', '2026-11-01 10:00:00');
    // Selected by the prune as past the cutoff, then restored and trashed again just now.
    $product->forceFill(['deleted_at' => now()])->save();

    $removed = app(ForceDeleteRecord::class)->purge(new Product, [$product->id], now()->subDays(30));

    expect($removed)->toBe(0)->and(Product::onlyTrashed()->find($product->id))->not->toBeNull();
});

it('prunes nothing when the trash days are below one', function (int $days) {
    Carbon::setTestNow('2026-12-10 10:00:00');
    config(['hata.content.trash_days' => $days]);
    $product = trashedProduct('Drill', '2026-12-10 09:00:00');

    $this->artisan('hata:resources-prune-trash')->expectsOutputToContain('Removed 0 trashed record(s).')->assertSuccessful();

    expect(app(PruneRecordTrash::class)->forResource(app(Resources::class)->find('products')))->toBe(0)
        ->and(Product::onlyTrashed()->find($product->id))->not->toBeNull();
})->with([0, -5]);

it('says that a bulk Delete moves the records to the trash', function () {
    actingAsTrashUser();
    $drill = trashProduct('Drill');
    $saw = trashProduct('Saw');

    Livewire::test('hata::admin.resources.index', ['resource' => 'products'])
        ->set('selected', [(string) $drill->id, (string) $saw->id])
        ->mountAction('delete', placement: 'bulk')
        ->assertNotSet('mountedActions', [])
        ->assertSee('Move the records to the trash?')
        ->assertSee(trans_choice('hata::resources.trash.move_many_confirm', (int) config('hata.content.trash_days')))
        ->assertSee('Move to trash')
        ->callMountedAction();

    expect(Product::onlyTrashed()->count())->toBe(2);
});

it('refuses a delete for good with the resource\'s deletionDenial(), which Empty trash does not ask', function () {
    $actor = actingAsTrashUser();
    $product = trashedProduct('Drill');
    $resource = new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function deletionDenial(Model $record, HataUser $user): ?string
        {
            return 'Still on order';
        }
    };

    expect(fn () => app(ForceDeleteRecord::class)->handle($actor, $resource, $product))
        ->toThrow(ProtectedActionException::class, 'Still on order')
        ->and(Product::onlyTrashed()->find($product->id))->not->toBeNull()
        ->and(app(EmptyRecordTrash::class)->handle($actor, $resource))->toBe(1)
        ->and(Product::withTrashed()->find($product->id))->toBeNull();
});

it('keeps a record another request restored since it was read, alone and in a bulk delete for good', function () {
    $actor = actingAsTrashUser();
    $drill = trashedProduct('Drill');
    $saw = trashedProduct('Saw');
    $usage = photoUsage($drill);
    $loaded = Product::onlyTrashed()->orderBy('id')->get();
    Product::withTrashed()->find($drill->id)?->restore();

    expect(fn () => app(ForceDeleteRecord::class)->handle($actor, new ProductResource, $loaded->first()))
        ->toThrow(ProtectedActionException::class, __('hata::resources.trash.not_trashed'));

    $message = app(ForceDeleteRecord::class)($loaded, $actor, new ListContext('resources.products', null, resource: new ProductResource));

    expect($message)->toStartWith(trans_choice('hata::resources.trash.deleted_many', 1))
        ->and(Product::query()->find($drill->id))->not->toBeNull()
        ->and($usage->fresh())->not->toBeNull()
        ->and(Product::withTrashed()->find($saw->id))->toBeNull();
});
