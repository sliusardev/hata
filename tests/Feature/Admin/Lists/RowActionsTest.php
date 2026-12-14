<?php

use App\Models\User;
use Hata\Exceptions\ProtectedActionException;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Pages\Page;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Tables\Columns\TextColumn;
use Hata\Testing\AssertsListQueries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ViewException;
use Livewire\Livewire;
use Tests\Fixtures\Lists\ArchiveBulkHandler;
use Tests\Fixtures\Lists\ArchiveHandler;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ArchiveHandler::$calls = [];
    ArchiveHandler::$message = 'Archived <b>it</b>';
    ArchiveHandler::$throw = null;
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief']));
});

function archiveAction(array $overrides = []): RowAction
{
    $confirm = $overrides['confirm'] ?? null;
    unset($overrides['confirm']);

    $action = RowAction::handler(...[
        'key' => 'archive',
        'label' => 'Archive it',
        'icon' => 'archive-box',
        'handler' => ArchiveHandler::class,
        ...$overrides,
    ]);

    return $confirm === null ? $action : $action->requiresConfirmation($confirm);
}

function pageEntry(string $title = 'About', array $attributes = []): Entry
{
    return Entry::factory()->published()->create(['type' => 'pages', 'title' => $title, 'slug' => str($title)->slug()->toString(), 'path' => str($title)->slug()->toString(), ...$attributes]);
}

test('a link action renders in each row with its url', function () {
    Hata::rowActions('content.pages')->add(RowAction::link('peek', 'Peek at it', 'eye', fn (Entry $entry): string => 'https://example.test/peek/'.$entry->id, newTab: true));
    $one = pageEntry('One');
    $two = pageEntry('Two');

    $html = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->html();

    expect($html)->toContain('Peek at it')->toContain('https://example.test/peek/'.$one->id)->toContain('https://example.test/peek/'.$two->id);
});

test('a handler action runs, toasts its message escaped and reaches the handler with the record', function () {
    Hata::rowActions('content.pages')->add(archiveAction());
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('runRowAction', 'archive', $entry->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['slots']['text'] ?? null) === 'Archived <b>it</b>' && ($params['dataset']['variant'] ?? null) === 'success');

    expect(ArchiveHandler::$calls)->toBe([[Entry::class, $entry->id, false]]);
});

test('a handler returning null shows no toast', function () {
    ArchiveHandler::$message = null;
    Hata::rowActions('content.pages')->add(archiveAction());
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('runRowAction', 'archive', $entry->id)
        ->assertNotDispatched('toast-show');

    expect(ArchiveHandler::$calls)->toHaveCount(1);
});

test('an action with a confirmation opens the dialog first and runs on confirm', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['confirm' => 'Really archive this?', 'danger' => true]));
    $entry = pageEntry();

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->assertSet('showRowActionModal', true);

    expect(ArchiveHandler::$calls)->toBe([])->and($component->html())->toContain('Really archive this?');

    $component->call('runPendingRowAction')->assertSet('showRowActionModal', false);

    expect(ArchiveHandler::$calls)->toHaveCount(1);
});

test('requiresConfirmation() without a text asks the general question', function () {
    Hata::rowActions('content.pages')->add(archiveAction()->requiresConfirmation());
    $entry = pageEntry();

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->assertSet('showRowActionModal', true);

    expect(ArchiveHandler::$calls)->toBe([])->and($component->html())->toContain(__('hata::common.actions.confirm_run'));
});

test('an action without a confirmation runs at once', function () {
    Hata::rowActions('content.pages')->add(archiveAction());
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->call('confirmRowAction', 'archive', $entry->id)->assertSet('showRowActionModal', false);

    expect(ArchiveHandler::$calls)->toHaveCount(1);
});

test('a record outside the view runs nothing and answers that it is gone', function (string $case) {
    Hata::rowActions('content.*')->add(archiveAction());
    $target = match ($case) {
        'other type' => Entry::factory()->published()->create(['type' => 'products', 'title' => 'Shoe', 'slug' => 'shoe', 'path' => 'shoe']),
        'trashed on all' => tap(pageEntry('Gone'))->delete(),
        'other language' => pageEntry('Deutsch', ['locale' => 'de']),
    };

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages']);

    if ($case === 'other language') {
        $component->set('locale', 'en');
    }

    $component->call('runRowAction', 'archive', $target->id)->assertOk()->assertDispatched('toast-show', recordGoneToast());

    $second = Livewire::test('hata::admin.content.index', ['resource' => 'pages']);
    $other = $case === 'other language' ? $second->set('locale', 'en') : $second;
    $other->call('confirmRowAction', 'archive', $target->id)->assertOk()->assertSet('showRowActionModal', false)->assertDispatched('toast-show', recordGoneToast());

    expect(ArchiveHandler::$calls)->toBe([]);
})->with(['other type', 'trashed on all', 'other language']);

test('runRowAction answers a record outside the view with a danger toast', function () {
    Hata::rowActions('content.pages')->add(archiveAction());
    $trashed = tap(pageEntry('Gone'))->delete();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('runRowAction', 'archive', $trashed->id)
        ->assertOk()
        ->assertDispatched('toast-show', recordGoneToast());

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('an action the user may not take on a record shows no item and is a 403', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['permission' => fn ($user, Entry $entry): bool => $entry->title !== 'Locked']));
    $open = pageEntry('Open');
    $locked = pageEntry('Locked');

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages']);

    expect($component->html())->toContain("confirmRowAction('archive', {$open->id})")->not->toContain("confirmRowAction('archive', {$locked->id})");

    $component->call('runRowAction', 'archive', $locked->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('a string permission is checked through the gate with the record', function () {
    Gate::define('archive-it', fn ($user, Entry $entry): bool => $entry->title === 'Open');
    Hata::rowActions('content.pages')->add(archiveAction(['permission' => 'archive-it']));
    $open = pageEntry('Open');
    $locked = pageEntry('Locked');

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages']);

    expect($component->html())->toContain("confirmRowAction('archive', {$open->id})")->not->toContain("confirmRowAction('archive', {$locked->id})");
    $component->call('runRowAction', 'archive', $locked->id)->assertForbidden();
});

test('a site action alone still gets the menu', function () {
    Hata::rowActions('content.pages')->add(archiveAction());
    $entry = pageEntry();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    $html = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->html();

    expect($html)->toContain("confirmRowAction('archive', {$entry->id})")->toContain('entry-actions-'.$entry->id);
});

test('row actions are not shown in the trash by default, and load with onlyTrashed when visibleIn allows it', function () {
    Hata::rowActions('content.pages')->add(archiveAction());
    Hata::rowActions('content.pages')->add(archiveAction(['key' => 'archive-trash', 'visibleIn' => fn () => true]));
    $trashed = tap(pageEntry('Gone'))->delete();

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->set('tab', 'trash');

    expect($component->html())->toContain("confirmRowAction('archive-trash', {$trashed->id})")->not->toContain("confirmRowAction('archive', {$trashed->id})");

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->set('tab', 'trash')->call('runRowAction', 'archive', $trashed->id)->assertNotFound();
    expect(ArchiveHandler::$calls)->toBe([]);

    $component->call('runRowAction', 'archive-trash', $trashed->id);
    expect(ArchiveHandler::$calls)->toBe([[Entry::class, $trashed->id, true]]);
});

test('an unknown action key is a 404 and one the user may not take is a 403', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['permission' => 'roles.edit']));
    $entry = pageEntry();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->call('runRowAction', 'missing', $entry->id)->assertNotFound();
    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->call('runRowAction', 'archive', $entry->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('a link action cannot be run as a handler', function () {
    Hata::rowActions('content.pages')->add(RowAction::link('peek', 'Peek', 'eye', fn (Entry $entry): string => '/x'));
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->call('runRowAction', 'peek', $entry->id)->assertNotFound();
});

test('a list without registered row actions has no action dialog', function () {
    pageEntry();

    expect(Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->html())->not->toContain('row-action-modal')->not->toContain('confirmRowAction');
});

test('row actions cost no query per row on the content list', function () {
    Hata::rowActions('content.pages')->add(archiveAction());

    $this->assertListQueriesStable(
        fn (int $count) => Entry::factory()->count($count)->published()->create(['type' => 'pages']),
        fn () => Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->html(),
    );
});

test('the users list renders and runs row actions', function () {
    Hata::rowActions('resources.users')->add(RowAction::link('mail', 'Send mail', 'envelope', fn (User $user): string => 'mailto:'.$user->email));
    Hata::rowActions('resources.users')->add(archiveAction());
    $other = User::factory()->create(['name' => 'Other', 'email' => 'other@example.com']);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users']);

    expect($component->html())->toContain('mailto:other@example.com')->toContain("confirmRowAction('archive', {$other->id})");

    $component->call('runRowAction', 'archive', $other->id)->assertDispatched('toast-show');

    expect(ArchiveHandler::$calls)->toBe([[User::class, $other->id, false]]);
});

test('the users list answers an id that is not a user with a danger toast and a refused record with 403', function () {
    Hata::rowActions('resources.users')->add(archiveAction(['permission' => fn ($user, User $record): bool => $record->name !== 'Locked']));
    $locked = User::factory()->create(['name' => 'Locked']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->call('runRowAction', 'archive', 999999)->assertOk()->assertDispatched('toast-show', recordGoneToast());
    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->call('runRowAction', 'archive', $locked->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
});

test('row actions cost no query per row on the users list', function () {
    Hata::rowActions('resources.users')->add(archiveAction());

    $this->assertListQueriesStable(
        fn (int $count) => User::factory()->count($count)->create(),
        fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html(),
    );
});

test('a row action with a bad key or a missing handler class is a registration mistake', function () {
    Hata::rowActions('resources.users')->add(archiveAction(['key' => 'Bad Key']));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'Bad Key');
});

test('a row action can be removed and modified like other entries', function () {
    Hata::rowActions('resources.users')->add(archiveAction())->modify('archive', fn (RowAction $action) => $action->with(label: 'Renamed'));
    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->toContain('Renamed');

    Hata::rowActions('resources.users')->remove('archive');
    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->not->toContain('Renamed');
});

test('a cancelled dialog does not break a later tab switch', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['confirm' => 'Really archive this?']));
    Hata::rowActions('content.pages')->add(archiveAction(['key' => 'archive-trash', 'visibleIn' => fn () => true]));
    $entry = pageEntry();

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->assertSet('showRowActionModal', true)
        ->set('showRowActionModal', false)
        ->assertSet('rowActionKey', null)
        ->set('tab', 'trash')
        ->assertOk();

    expect($component->html())->not->toContain('Really archive this?');
});

test('a pending key that left the context renders nothing instead of a 404', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['confirm' => 'Really archive this?']));
    Hata::rowActions('content.pages')->add(archiveAction(['key' => 'archive-trash', 'visibleIn' => fn () => true]));
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->set('tab', 'trash')
        ->assertOk();
});

test('confirmRowAction on a refused record is a 403 and the dialog stays closed', function () {
    Hata::rowActions('content.pages')->add(archiveAction(['confirm' => 'Sure?', 'permission' => fn ($user, Entry $entry): bool => false]));
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->call('confirmRowAction', 'archive', $entry->id)->assertForbidden();
});

test('a handler class that does not exist is a registration mistake', function () {
    Hata::rowActions('resources.users')->add(archiveAction(['handler' => 'App\\Nope\\Missing']));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'is not a class');
});

test('a handler refuses with a ProtectedActionException or a ValidationException, shown as a danger toast', function (string $case) {
    ArchiveHandler::$throw = $case === 'refusal'
        ? new ProtectedActionException('Not this one')
        : ValidationException::withMessages(['reason' => 'Not this one']);
    Hata::rowActions('content.pages')->add(archiveAction(['confirm' => 'Sure?']));
    $entry = pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->call('runPendingRowAction')
        ->assertOk()
        ->assertSet('showRowActionModal', false)
        ->assertSet('rowActionKey', null)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['slots']['text'] ?? null) === 'Not this one' && ($params['dataset']['variant'] ?? null) === 'danger');
})->with(['refusal', 'validation']);

test('a user who lost the list\'s permission cannot run a row action', function (string $list) {
    Hata::rowActions($list === 'users' ? 'resources.users' : 'content.pages')->add(archiveAction());
    $user = User::factory()->withPermissions(['admin.access', 'pages.view', 'users.view'])->create();
    $this->actingAs($user);
    $record = $list === 'users' ? User::factory()->create() : pageEntry();

    $component = $list === 'users'
        ? Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        : Livewire::test('hata::admin.content.index', ['resource' => 'pages']);

    $user->revokePermissionTo($list === 'users' ? 'users.view' : 'pages.view');

    $component->call('runRowAction', 'archive', $record->id)->assertForbidden();

    expect(ArchiveHandler::$calls)->toBe([]);
})->with(['content', 'users']);

test('a row action handler class without __invoke is a registration mistake', function () {
    Hata::rowActions('resources.users')->add(archiveAction(['handler' => stdClass::class]));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'has no __invoke');
});

test('permission closures of list entries get the list context', function () {
    $seen = [];
    $remember = function (string $what) use (&$seen): Closure {
        return function (...$arguments) use ($what, &$seen): bool {
            $seen[$what] = end($arguments);

            return true;
        };
    };
    Hata::columns('content.pages')->add(new TableColumn(key: 'views', label: 'Views', value: fn () => '1', permission: $remember('column')));
    Hata::filters('content.pages')->add(new TableFilter(key: 'stock', label: 'Stock', options: fn () => ['in' => 'In'], apply: fn () => null, permission: $remember('filter')));
    Hata::rowActions('content.pages')->add(archiveAction(['permission' => $remember('row')]));
    Hata::bulkActions('content.pages')->add(new BulkAction(key: 'feature', label: 'Feature', icon: 'star', handler: ArchiveBulkHandler::class, permission: $remember('bulk')));
    pageEntry();

    Livewire::test('hata::admin.content.index', ['resource' => 'pages'])->set('tab', 'published')->assertOk();

    expect(array_keys($seen))->toEqualCanonicalizing(['column', 'filter', 'row', 'bulk']);

    foreach ($seen as $context) {
        expect($context)->toBeInstanceOf(ListContext::class)
            ->and($context->target)->toBe('content.pages')
            ->and($context->tab)->toBe('published');
    }
});

test('a description given without requiresConfirmation() still asks first', function () {
    Hata::rowActions('content.pages')->add(archiveAction()->modalDescription('Archive it for good?'));
    $entry = pageEntry();

    $component = Livewire::test('hata::admin.content.index', ['resource' => 'pages'])
        ->call('confirmRowAction', 'archive', $entry->id)
        ->assertSet('showRowActionModal', true);

    expect(ArchiveHandler::$calls)->toBe([])
        ->and($component->html())->toContain('Archive it for good?')
        ->and(RowAction::handler('x', 'X', 'bolt', ArchiveHandler::class)->isConfirmationRequired())->toBeFalse()
        ->and((new RowAction(key: 'x', label: 'X', icon: 'bolt', handler: ArchiveHandler::class, modalDescription: 'Sure?'))->isConfirmationRequired())->toBeTrue();
});

test('a row action with a view of its own is drawn by it, with the record, the action and a wire:key', function () {
    View::addNamespace('fixtures', dirname(__DIR__, 3).'/fixtures/views');
    Hata::rowActions('resources.users')->add(RowAction::link('stamp', 'Stamp', 'star', fn ($user): string => 'https://example.test/stamp/'.$user->id)->view('fixtures::lists.stamp-item'));
    $chief = auth()->user();

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($html)->toContain('data-test="stamp-'.$chief->id.'"')
        ->toContain('Stamp of Chief')
        ->toContain('https://example.test/stamp/'.$chief->id)
        ->toContain('wire:key="row-action-stamp-'.$chief->id.'"');
});

test('a row action whose view does not exist is a registration mistake', function () {
    Hata::rowActions('resources.users')->add(RowAction::link('stamp', 'Stamp', 'star', fn (): string => '#')->view('nowhere::missing'));

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']))->toThrow(ViewException::class, 'its view [nowhere::missing] does not exist');
});

/**
 * A record with a string key, as a code list or a record of an array table has.
 */
class RowActionsTestCode extends Model
{
    protected $table = 'row_actions_test_codes';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}

class RowActionsTestCodesPage extends Page
{
    public static string $model = RowActionsTestCode::class;

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }
}

test('runs a row action on a record with a string key', function () {
    Schema::create('row_actions_test_codes', function (Blueprint $table) {
        $table->string('code')->primary();
        $table->string('name');
    });
    RowActionsTestCode::query()->create(['code' => 'abc', 'name' => 'Alpha']);
    Hata::pages()->add(RowActionsTestCodesPage::class);
    Hata::rowActions('pages.row-actions-test-codes')->add(archiveAction(['key' => 'touch']));

    Livewire::test(RowActionsTestCodesPage::class)
        ->assertSee('Alpha')
        ->call('runRowAction', 'touch', 'abc')
        ->assertDispatched('toast-show');

    expect(ArchiveHandler::$calls)->toBe([[RowActionsTestCode::class, 'abc', false]]);

    Livewire::test(RowActionsTestCodesPage::class)->call('runRowAction', 'touch', 'nope')->assertOk()->assertDispatched('toast-show', recordGoneToast());
    Livewire::test(RowActionsTestCodesPage::class)->call('runRowAction', 'forged', 'abc')->assertNotFound();
    Livewire::test(RowActionsTestCodesPage::class)
        ->call('confirmRowAction', 'touch', 'abc')
        ->assertSet('rowActionId', null);
    expect(ArchiveHandler::$calls)->toHaveCount(2);
});
