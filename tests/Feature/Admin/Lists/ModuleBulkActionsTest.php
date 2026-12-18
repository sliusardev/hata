<?php

use App\Models\User;
use Hata\Actions\BulkAction;
use Hata\Exceptions\ProtectedActionException;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Lists\ArchiveBulkHandler;
use Tests\Fixtures\Pages\ArrayReportPage;

beforeEach(function () {
    seedRolesAndPermissions();
    ArchiveBulkHandler::$calls = [];
    ArchiveBulkHandler::$message = 'Archived <b>all</b>';
    ArchiveBulkHandler::$throw = null;
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief']));
});

/**
 * The bulk action a module adds in these tests: it runs ArchiveBulkHandler on the selected records.
 */
function archiveBulk(string $name = 'archive'): BulkAction
{
    return BulkAction::make($name)->label('Archive them')->icon('archive-box')
        ->action(fn (Collection $records): ?string => app(ArchiveBulkHandler::class)($records, auth()->user()));
}

function bulkPage(string $title): Entry
{
    return Entry::factory()->published()->create(['type' => 'pages', 'title' => $title, 'slug' => str($title)->slug()->toString(), 'path' => str($title)->slug()->toString()]);
}

test('a bulk action gets exactly the selected records of the view and toasts its message', function () {
    Hata::bulkActions('content.pages')->add(archiveBulk());
    $one = bulkPage('One');
    $two = bulkPage('Two');
    bulkPage('Three');
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Elsewhere', 'slug' => 'elsewhere', 'path' => 'elsewhere']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->set('selected', [(string) $one->id, (string) $two->id, (string) $post->id, 'junk'])
        ->callAction('archive', placement: 'bulk')
        ->assertSet('selected', [])
        ->assertNotified('Archived <b>all</b>');

    expect(ArchiveBulkHandler::$calls)->toHaveCount(1);
    expect(collect(ArchiveBulkHandler::$calls[0])->sort()->values()->all())->toBe([$one->id, $two->id]);
});

test('an empty selection calls no handler', function () {
    Hata::bulkActions('content.pages')->add(archiveBulk());

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->callAction('archive', placement: 'bulk');

    expect(ArchiveBulkHandler::$calls)->toBe([]);
});

test('an action with a confirmation asks first and runs on submit; one without runs at once', function () {
    Hata::bulkActions('content.pages')
        ->add(archiveBulk()->color('danger')->requiresConfirmation())
        ->add(archiveBulk('plain')->modalDescription('Sure?'))
        ->add(archiveBulk('quick'));
    $entry = bulkPage('One');

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->callAction('archive', records: [$entry->id]);

    expect(ArchiveBulkHandler::$calls)->toHaveCount(1);

    $component->mountAction('plain', records: [$entry->id])->assertActionMounted('plain')->assertSee('Sure?')
        ->call('unmountAction')->assertActionNotMounted();
    expect(ArchiveBulkHandler::$calls)->toHaveCount(1);

    $component->mountAction('quick', records: [$entry->id])->assertActionNotMounted();
    expect(ArchiveBulkHandler::$calls)->toHaveCount(2);
});

test('an action hides where its visible() says, and an authorize() the user fails hides it', function () {
    Hata::bulkActions('content.pages')
        ->add(archiveBulk()->visible(fn (ListContext $context): bool => ! $context->isTrash()))
        ->add(archiveBulk('locked')->authorize('nobody.can'))
        ->add(archiveBulk('trashy')->visible(fn (ListContext $context): bool => $context->isTrash()));
    bulkPage('Live');
    $entry = bulkPage('One');
    $entry->delete();

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('activeTab', 'trash')->html();

    // only Hata's trash actions are in the trash: a module's never, whatever its visible() says
    expect($html)->toContain('bulk-action-restore')->not->toContain('bulk-action-trashy')->not->toContain('bulk-action-archive')->not->toContain('bulk-action-locked');

    $live = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->html();
    expect($live)->toContain('bulk-action-archive')->not->toContain('bulk-action-locked')->not->toContain('bulk-action-trashy');
});

test('an action that is not shown cannot be run', function () {
    Hata::bulkActions('content.pages')->add(archiveBulk()->authorize('nobody.can'));
    $entry = bulkPage('One');

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->callAction('archive', records: [$entry->id])
        ->assertForbidden();

    expect(ArchiveBulkHandler::$calls)->toBe([]);
});

test('the users list has checkboxes and the bar only with a visible bulk action', function () {
    // Hata's own bulk Delete of every resource's list, removed here
    Hata::bulkActions('resources.users')->remove('delete');
    $without = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($without)->not->toContain('data-test="bulk-bar"')->not->toContain('type="checkbox"')->not->toContain('data-row-check');

    Hata::bulkActions('resources.users')->add(archiveBulk());
    $with = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($with)->toContain('data-test="bulk-bar"')->toContain('data-row-check')->toContain('data-test="select-all"')->toContain('bulk-action-archive');
});

test('a bulk action on users gets the selected users and the selection clears on search', function () {
    Hata::bulkActions('resources.users')->add(archiveBulk());
    $other = User::factory()->create();
    $actor = auth()->user();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        ->set('selected', [(string) $other->id, (string) $actor->id])
        ->set('search', 'x')
        ->assertSet('selected', [])
        ->set('selected', [(string) $other->id])
        ->callAction('archive', placement: 'bulk');

    expect(ArchiveBulkHandler::$calls)->toBe([[$other->id]]);
});

test('a bulk handler refuses with a ProtectedActionException or a ValidationException, shown as a danger toast', function (string $case) {
    ArchiveBulkHandler::$throw = $case === 'refusal'
        ? new ProtectedActionException('Not these')
        : ValidationException::withMessages(['reason' => 'Not these']);
    Hata::bulkActions('content.pages')->add(archiveBulk());
    $one = bulkPage('One');

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->set('selected', [(string) $one->id])
        ->callAction('archive', placement: 'bulk')
        ->assertOk()
        ->assertNotified(toastOf('danger', 'Not these'));
})->with(['refusal', 'validation']);

test('a user who lost the list\'s permission cannot run a bulk action', function () {
    Hata::bulkActions('content.pages')->add(archiveBulk());
    $user = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();
    $this->actingAs($user);
    $one = bulkPage('One');

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('selected', [(string) $one->id]);

    $user->revokePermissionTo('pages.view');

    $component->callAction('archive', placement: 'bulk')->assertForbidden();

    expect(ArchiveBulkHandler::$calls)->toBe([]);
});

test('the users list clears its selection on a page change', function () {
    Hata::bulkActions('resources.users')->add(archiveBulk());
    User::factory()->count(30)->create();

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        ->set('selected', ['1', '2'])
        ->call('gotoPage', 2)
        ->assertSet('selected', []);
});

test('a Hata page\'s table takes no bulk action: pages targets are a registration mistake', function (string $target) {
    expect(fn () => Hata::bulkActions($target)->add(archiveBulk()))
        ->toThrow(LogicException::class, "The bulk action target [{$target}] is not valid");
})->with(['pages.*', 'pages.reports']);

test('a forged bulk call on a Hata page is a 404, never an error', function () {
    ArrayReportPage::$rows = ArrayReportPage::defaultRows();
    Hata::pages()->add(ArrayReportPage::class);

    Livewire::test(ArrayReportPage::class)->set('selected', ['a'])->call('mountAction', 'archive', [], ['placement' => 'bulk', 'table' => 'main'])->assertNotFound();
    Livewire::test(ArrayReportPage::class)->call('callMountedAction')->assertNotFound();
});

test('chunkSelectedRecords() calls the action once per chunk of that size, the hooks once', function () {
    $calls = [];
    $hooks = [];
    Hata::bulkActions('content.pages')->add(BulkAction::make('tally')
        ->chunkSelectedRecords(2)
        ->before(function () use (&$hooks): void {
            $hooks[] = 'before';
        })
        ->after(function () use (&$hooks): void {
            $hooks[] = 'after';
        })
        ->action(function (Collection $records) use (&$calls): string {
            $calls[] = $records->pluck('title')->sort()->values()->all();

            return 'Tallied '.count($calls);
        }));
    $entries = collect(['A', 'B', 'C', 'D', 'E'])->map(fn (string $title): Entry => bulkPage($title));

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->callAction('tally', records: $entries->pluck('id')->all())
        ->assertNotified('Tallied 3');

    expect($calls)->toHaveCount(3)
        ->and(array_map('count', $calls))->toBe([2, 2, 1])
        ->and(collect($calls)->flatten()->sort()->values()->all())->toBe(['A', 'B', 'C', 'D', 'E'])
        ->and($hooks)->toBe(['before', 'after']);
});
