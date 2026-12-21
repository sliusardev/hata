<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\BulkAction;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Pages\Page;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Tables\Columns\TextColumn;
use Hata\Testing\AssertsListQueries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ViewException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Lists\ArchiveHandler;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ArchiveHandler::$calls = [];
    ArchiveHandler::$message = 'Archived <b>it</b>';
    ArchiveHandler::$throw = null;
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief']));
});

/**
 * The record action a module adds in these tests: it runs ArchiveHandler on the row's record.
 */
function archiveAction(string $name = 'archive'): Action
{
    return Action::make($name)->label('Archive it')->icon('archive-box')
        ->action(fn (Model $record): ?string => app(ArchiveHandler::class)($record, auth()->user()));
}

function pageEntry(string $title = 'About', array $attributes = []): Entry
{
    return Entry::factory()->published()->create(['type' => 'pages', 'title' => $title, 'slug' => str($title)->slug()->toString(), 'path' => str($title)->slug()->toString(), ...$attributes]);
}

function pagesList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'pages']);
}

test('a link action renders in each row with its url, in a new tab', function () {
    Hata::recordActions('content.pages')->add(Action::make('peek')->label('Peek at it')->icon('eye')->url(fn (Entry $record): string => 'https://example.test/peek/'.$record->id)->openUrlInNewTab());
    $one = pageEntry('One');
    $two = pageEntry('Two');

    $html = pagesList()->html();

    expect($html)->toContain('Peek at it')->toContain('https://example.test/peek/'.$one->id)->toContain('https://example.test/peek/'.$two->id)->toContain('target="_blank"');
});

test('an action runs on the row\'s record and toasts the text it returns, escaped', function () {
    Hata::recordActions('content.pages')->add(archiveAction());
    $entry = pageEntry();

    pagesList()->callAction('archive', record: $entry->id)
        ->assertNotified(toastOf('success', 'Archived <b>it</b>'));

    expect(ArchiveHandler::$calls)->toBe([[Entry::class, $entry->id, false]]);
});

test('an action that returns nothing and names no notification shows no toast', function () {
    ArchiveHandler::$message = null;
    Hata::recordActions('content.pages')->add(archiveAction());
    $entry = pageEntry();

    pagesList()->callAction('archive', record: $entry->id)->assertNotNotified();

    expect(ArchiveHandler::$calls)->toHaveCount(1);
});

test('an action with a confirmation opens the dialog first and runs on submit', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation()->modalDescription('Really archive this?'));
    $entry = pageEntry();

    $component = pagesList()->mountAction('archive', record: $entry->id)
        ->assertActionMounted('archive')
        ->assertSee('Really archive this?');

    expect(ArchiveHandler::$calls)->toBe([]);

    $component->callMountedAction()->assertActionNotMounted();

    expect(ArchiveHandler::$calls)->toHaveCount(1);
});

test('requiresConfirmation() without a text asks the general question', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation());
    $entry = pageEntry();

    pagesList()->mountAction('archive', record: $entry->id)->assertSee(__('hata::actions.modal.confirm'));
});

test('a description given without requiresConfirmation() still asks first', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->modalDescription('Archive it for good?'));
    $entry = pageEntry();

    pagesList()->mountAction('archive', record: $entry->id)->assertActionMounted('archive')->assertSee('Archive it for good?');

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('a record outside the view runs nothing and answers that it is gone', function (string $case) {
    Hata::recordActions('content.*')->add(archiveAction());
    $target = match ($case) {
        'other type' => Entry::factory()->published()->create(['type' => 'products', 'title' => 'Shoe', 'slug' => 'shoe', 'path' => 'shoe']),
        'trashed on all' => tap(pageEntry('Gone'))->delete(),
    };

    pagesList()->callAction('archive', record: $target->id)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));

    expect(ArchiveHandler::$calls)->toBe([]);
})->with(['other type', 'trashed on all']);

test('an action the user may not take on a record is not drawn for it and is a 403', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->authorize(fn (Entry $record): bool => $record->title !== 'Locked'));
    $open = pageEntry('Open');
    $locked = pageEntry('Locked');

    $component = pagesList();

    expect($component->html())->toContain('data-test="row-action-archive-'.$open->id.'"')->not->toContain('data-test="row-action-archive-'.$locked->id.'"');

    $component->callAction('archive', record: $locked->id)->assertForbidden();
    pagesList()->mountAction('archive', record: $locked->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('a string authorize() is checked through the gate with the record', function () {
    Gate::define('archive-it', fn ($user, Entry $entry): bool => $entry->title === 'Open');
    Hata::recordActions('content.pages')->add(archiveAction()->authorize('archive-it'));
    $open = pageEntry('Open');
    $locked = pageEntry('Locked');

    $component = pagesList();

    expect($component->html())->toContain('data-test="row-action-archive-'.$open->id.'"')->not->toContain('data-test="row-action-archive-'.$locked->id.'"');
    $component->callAction('archive', record: $locked->id)->assertForbidden();
});

test('a site action alone still gets the menu', function () {
    Hata::recordActions('content.pages')->add(archiveAction());
    $entry = pageEntry();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    expect(pagesList()->html())->toContain('data-test="row-action-archive-'.$entry->id.'"')->toContain('record-actions-'.$entry->id);
});

test('a module\'s action never shows in the trash, even when it says it is visible there, and cannot run there', function () {
    Hata::recordActions('content.pages')
        ->add(archiveAction())
        ->add(archiveAction('archiveTrash')->visible(fn (ListContext $context): bool => $context->isTrash()));
    $live = pageEntry('Live');
    $trashed = tap(pageEntry('Gone'))->delete();

    $component = pagesList()->set('activeTab', 'trash');

    expect($component->html())
        ->toContain('data-test="row-action-restore-'.$trashed->id.'"')
        ->not->toContain('data-test="row-action-archive-'.$trashed->id.'"')
        ->not->toContain('data-test="row-action-archiveTrash-'.$trashed->id.'"');

    $component->callAction('archive', record: $trashed->id)->assertForbidden();
    pagesList()->set('activeTab', 'trash')->callAction('archiveTrash', record: $trashed->id)->assertForbidden();
    expect(ArchiveHandler::$calls)->toBe([]);

    // outside the trash it shows and runs as ever
    expect(pagesList()->html())->toContain('data-test="row-action-archive-'.$live->id.'"');
    pagesList()->callAction('archive', record: $live->id);

    expect(ArchiveHandler::$calls)->toBe([[Entry::class, $live->id, false]]);
});

test('an unknown action name is a 404, a link is never run, and one the user may not take is a 403', function () {
    Hata::recordActions('content.pages')
        ->add(archiveAction()->authorize('roles.edit'))
        ->add(Action::make('peek')->url(fn (Entry $record): string => '/x'));
    $entry = pageEntry();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    pagesList()->callAction('missing', record: $entry->id)->assertNotFound();
    pagesList()->callAction('peek', record: $entry->id)->assertNotFound();
    pagesList()->callAction('archive', record: $entry->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('record actions cost no query per row on the content list', function () {
    Hata::recordActions('content.pages')->add(archiveAction());

    $this->assertListQueriesStable(
        fn (int $count) => Entry::factory()->count($count)->published()->create(['type' => 'pages']),
        fn () => pagesList()->html(),
    );
});

test('the users list renders and runs record actions', function () {
    Hata::recordActions('resources.users')
        ->add(Action::make('mail')->label('Send mail')->icon('envelope')->url(fn (User $record): string => 'mailto:'.$record->email))
        ->add(archiveAction());
    $other = User::factory()->create(['name' => 'Other', 'email' => 'other@example.com']);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users']);

    expect($component->html())->toContain('mailto:other@example.com')->toContain('data-test="row-action-archive-'.$other->id.'"');

    $component->callAction('archive', record: $other->id)->assertNotified();

    expect(ArchiveHandler::$calls)->toBe([[User::class, $other->id, false]]);
});

test('the users list answers an id that is not a user with a danger toast and a refused record with 403', function () {
    Hata::recordActions('resources.users')->add(archiveAction()->authorize(fn (User $record): bool => $record->name !== 'Locked'));
    $locked = User::factory()->create(['name' => 'Locked']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->callAction('archive', record: 999999)->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->callAction('archive', record: $locked->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('record actions cost no query per row on the users list', function () {
    Hata::recordActions('resources.users')->add(archiveAction());

    $this->assertListQueriesStable(
        fn (int $count) => User::factory()->count($count)->create(),
        fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html(),
    );
});

test('a record action with a bad name or a bulk action among record actions is a registration mistake', function () {
    Hata::recordActions('resources.users')->add(Action::make('Bad Key')->action(fn () => null));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'Bad Key');

    Hata::recordActions('resources.users')->remove('Bad Key')->add(BulkAction::make('bulky')->action(fn () => null));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'bulky');
});

test('a record action can be removed and modified like other entries', function () {
    Hata::recordActions('resources.users')->add(archiveAction())->modify('archive', fn (Action $action) => $action->label('Renamed'));
    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->toContain('Renamed');

    Hata::recordActions('resources.users')->remove('archive');
    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->not->toContain('Renamed');
});

test('a cancelled dialog does not break a later tab switch', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation()->modalDescription('Really archive this?'));
    $entry = pageEntry();

    $component = pagesList()
        ->mountAction('archive', record: $entry->id)
        ->call('unmountAction')
        ->assertActionNotMounted()
        ->set('activeTab', 'trash')
        ->assertOk();

    expect($component->html())->not->toContain('Really archive this?');
});

test('a mounted action whose record left the view on a tab switch draws nothing, leaves the stack and runs nothing', function () {
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation()->modalDescription('Really archive this?'));
    $entry = pageEntry();

    $component = pagesList()
        ->mountAction('archive', record: $entry->id)
        ->set('activeTab', 'trash')
        ->assertOk()
        ->assertDontSee('Really archive this?')
        ->assertActionNotMounted();

    // nothing is mounted any more: a submit finds nothing
    $component->callMountedAction()->assertNotFound();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('an action refuses with a ProtectedActionException or a ValidationException, shown as a danger toast', function (string $case) {
    ArchiveHandler::$throw = $case === 'refusal'
        ? new ProtectedActionException('Not this one')
        : ValidationException::withMessages(['reason' => 'Not this one']);
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation());
    $entry = pageEntry();

    pagesList()
        ->mountAction('archive', record: $entry->id)
        ->callMountedAction()
        ->assertOk()
        ->assertActionNotMounted()
        ->assertNotified(toastOf('danger', 'Not this one'));
})->with(['refusal', 'validation']);

test('an action that refuses without a message shows the generic refusal, not an error', function () {
    ArchiveHandler::$throw = new ProtectedActionException('');
    Hata::recordActions('content.pages')->add(archiveAction()->requiresConfirmation());
    $entry = pageEntry();

    pagesList()
        ->mountAction('archive', record: $entry->id)
        ->callMountedAction()
        ->assertOk()
        ->assertNotified(toastOf('danger', __('hata::notifications.refused')));
});

test('a user who lost the list\'s permission cannot run a record action', function (string $list) {
    Hata::recordActions($list === 'users' ? 'resources.users' : 'content.pages')->add(archiveAction());
    $user = User::factory()->withPermissions(['admin.access', 'pages.view', 'users.view'])->create();
    $this->actingAs($user);
    $record = $list === 'users' ? User::factory()->create() : pageEntry();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => $list === 'users' ? 'users' : 'pages']);

    $user->revokePermissionTo($list === 'users' ? 'users.view' : 'pages.view');

    $component->callAction('archive', record: $record->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
})->with(['content', 'users']);

test('closures of list entries get the list context', function () {
    $seen = [];
    $remember = function (string $what) use (&$seen): Closure {
        return function (...$arguments) use ($what, &$seen): bool {
            $seen[$what] = end($arguments);

            return true;
        };
    };
    Hata::columns('content.pages')->add(new TableColumn(key: 'views', label: 'Views', value: fn () => '1', permission: $remember('column')));
    Hata::filters('content.pages')->add(new TableFilter(key: 'stock', label: 'Stock', options: fn () => ['in' => 'In'], apply: fn () => null, permission: $remember('filter')));
    Hata::recordActions('content.pages')->add(archiveAction()->visible(function (ListContext $context) use (&$seen): bool {
        $seen['record'] = $context;

        return true;
    }));
    Hata::bulkActions('content.pages')->add(BulkAction::make('feature')->action(fn () => null)->visible(function (ListContext $context) use (&$seen): bool {
        $seen['bulk'] = $context;

        return true;
    }));
    pageEntry();

    pagesList()->set('activeTab', 'published')->assertOk();

    expect(array_keys($seen))->toEqualCanonicalizing(['column', 'filter', 'record', 'bulk']);

    foreach ($seen as $context) {
        expect($context)->toBeInstanceOf(ListContext::class)
            ->and($context->target)->toBe('content.pages')
            ->and($context->tab)->toBe('published');
    }
});

/**
 * A record with a string key, as a code list or a record of an array table has.
 */
class RecordActionsTestCode extends Model
{
    protected $table = 'record_actions_test_codes';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}

class RecordActionsTestCodesPage extends Page
{
    public static string $model = RecordActionsTestCode::class;

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }
}

test('runs a record action on a record with a string key', function () {
    Schema::create('record_actions_test_codes', function (Blueprint $table) {
        $table->string('code')->primary();
        $table->string('name');
    });
    RecordActionsTestCode::query()->create(['code' => 'abc', 'name' => 'Alpha']);
    Hata::pages()->add(RecordActionsTestCodesPage::class);
    Hata::recordActions('pages.record-actions-test-codes')->add(archiveAction('touch'));

    Livewire::test(RecordActionsTestCodesPage::class)
        ->assertSee('Alpha')
        ->callAction('touch', record: 'abc')
        ->assertNotified();

    expect(ArchiveHandler::$calls)->toBe([[RecordActionsTestCode::class, 'abc', false]]);

    Livewire::test(RecordActionsTestCodesPage::class)->callAction('touch', record: 'nope')->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    Livewire::test(RecordActionsTestCodesPage::class)->callAction('forged', record: 'abc')->assertNotFound();
});

test('a record action\'s form runs a live field\'s hook and validates with the row\'s record', function () {
    $seen = [];
    Hata::recordActions('content.pages')->add(Action::make('retitle')
        ->schema([
            TextInput::make('title')->live()->afterStateUpdated(function (?string $state, Set $set, ?Model $record) use (&$seen): void {
                $seen[] = $record?->getKey();
                $set('slug', strtolower((string) $state));
            }),
            TextInput::make('slug')->required(fn (?Model $record): bool => $record !== null),
        ])
        ->action(fn () => null));
    $entry = pageEntry('First');
    pageEntry('Second');

    pagesList()->mountAction('retitle', record: $entry->id)
        ->callMountedAction()
        ->assertHasActionErrors(['slug'])
        ->set('mountedActionsData.0.title', 'NEW')
        ->assertSet('mountedActionsData.0.slug', 'new');

    expect($seen)->toBe([$entry->id]);
});
