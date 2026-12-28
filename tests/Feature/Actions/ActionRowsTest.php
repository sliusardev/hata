<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Step;
use Hata\Forms\Components\TextInput;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Resources\Resources;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

// A Repeater in an action's form: its row actions change `mountedActionsData.<n>`, on a list page (no page form) as on
// a record page.

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new NoteResource);
    test()->actingAs(User::factory()->withRole('super-admin')->create());
    test()->got = new ArrayObject;

    $got = test()->got;
    $action = fn (): Action => Action::make('lines')
        ->schema([Repeater::make('lines')->schema([TextInput::make('name')->required()])->minItems(1)->maxItems(3)->cloneable()])
        ->fillForm(['lines' => [['name' => 'first'], ['name' => 'second']]])
        ->action(function (array $data) use ($got): void {
            $got->append($data);
        });

    Hata::headerActions('resources.notes')->add($action());
});

function dialogPage(string $page): Testable
{
    $testable = $page === 'list'
        ? Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])
        : Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => Note::query()->create(['title' => 'First'])->id]);

    return $testable->mountAction('lines', placement: 'header');
}

/** @return list<string> */
function dialogRowNames(Testable $page): array
{
    return array_column($page->get('mountedActionsData.0.lines'), 'name');
}

/** @param  array<string, mixed>  $arguments */
function dialogRowAction(Testable $page, string $name, array $arguments = [], string $form = 'mountedActionsData.0', string $path = 'lines'): Testable
{
    return $page->call('mountAction', $name, $arguments, ['placement' => 'field', 'form' => $form, 'path' => $path]);
}

function dialogRowKey(Testable $page, int $index): string
{
    return $page->get("mountedActionsData.0.lines.{$index}._key");
}

it('draws the rows with buttons that name the action\'s own form, and adds, moves, copies and removes there', function (string $where) {
    $page = dialogPage($where);

    expect(dialogRowNames($page))->toBe(['first', 'second']);
    $page->assertSeeHtml('data-test="repeater-lines-add"')->assertSeeHtml('mountedActionsData.0');

    dialogRowAction($page, 'add');
    expect(dialogRowNames($page))->toBe(['first', 'second', '']);

    dialogRowAction($page, 'add');
    expect(dialogRowNames($page))->toHaveCount(3); // maxItems()

    dialogRowAction($page, 'delete', ['item' => dialogRowKey($page, 2)]);
    dialogRowAction($page, 'reorder', ['item' => dialogRowKey($page, 1), 'position' => 0]);
    expect(dialogRowNames($page))->toBe(['second', 'first']);

    dialogRowAction($page, 'clone', ['item' => dialogRowKey($page, 0)]);
    expect(dialogRowNames($page))->toBe(['second', 'second', 'first'])
        ->and(dialogRowKey($page, 0))->not->toBe(dialogRowKey($page, 1));

    $key = dialogRowKey($page, 0);
    dialogRowAction($page, 'collapse', ['item' => $key]);
    expect($page->get('foldedRows'))->toHaveKey($key);

    $page->callMountedAction()->assertHasNoActionErrors();
    expect(test()->got->getArrayCopy())->toBe([['lines' => [['name' => 'second'], ['name' => 'second'], ['name' => 'first']]]]);
})->with(['a list page' => 'list', 'a record page' => 'edit']);

it('puts a row\'s error on its own field and opens the folded row', function (string $where) {
    $page = dialogPage($where);
    $key = dialogRowKey($page, 1);
    dialogRowAction($page, 'collapse', ['item' => $key]);

    $page->set('mountedActionsData.0.lines.1.name', '')->callMountedAction()
        ->assertHasErrors(['mountedActionsData.0.lines.1.name']);

    expect($page->get('foldedRows'))->not->toHaveKey($key)
        ->and(test()->got->getArrayCopy())->toBe([]);
})->with(['a list page' => 'list', 'a record page' => 'edit']);

it('keeps the fewest rows', function () {
    $page = dialogPage('list');
    $page->set('mountedActionsData.0.lines', [])->callMountedAction()->assertHasErrors(['mountedActionsData.0.lines']);

    expect(test()->got->getArrayCopy())->toBe([]);
});

it('refuses a row call that names no list of a mounted action\'s form', function (string $where, string $form, string $path, array $arguments) {
    dialogRowAction(dialogPage($where), 'delete', $arguments, $form, $path)->assertNotFound();
})->with([
    'an action that is not mounted' => ['list', 'mountedActionsData.1', 'lines', []],
    'a list the form lacks' => ['list', 'mountedActionsData.0', 'other', []],
    'an item the list lacks' => ['list', 'mountedActionsData.0', 'lines', ['item' => 'nope']],
    'the page form on a list' => ['list', 'data', 'lines', []],
    'the page form on a record page' => ['edit', 'data', 'lines', []],
]);

it('checks a step\'s rows before Next', function () {
    Hata::headerActions('resources.notes')->add(
        Action::make('wizard')->steps([
            Step::make('one')->schema([Repeater::make('lines')->schema([TextInput::make('name')->required()])]),
            Step::make('two')->schema([TextInput::make('note')]),
        ])->fillForm(['lines' => [['name' => '']]])->action(fn () => null),
    );

    Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])
        ->mountAction('wizard', placement: 'header')
        ->call('mountedActionStep', 1)
        ->assertHasErrors(['mountedActionsData.0.lines.0.name']);
});

it('still refuses a Builder and MenuItems in an action\'s form', function () {
    expect(Builder::make('b')->blocks([Block::make('x')->schema([TextInput::make('t')])])->problemIn(FormPlace::Action))->toContain('holds rows (Builder)')
        ->and(MenuItems::make('m')->problemIn(FormPlace::Action))->not->toBeNull()
        ->and(Repeater::make('r')->schema([TextInput::make('t')])->problemIn(FormPlace::Action))->toBeNull();
});

it('opens a dialog with a collapsed() list folded', function () {
    Hata::headerActions('resources.notes')->add(
        Action::make('folded')->schema([Repeater::make('lines')->schema([TextInput::make('name')])->collapsed()])->fillForm(['lines' => [['name' => 'a']]]),
    );
    $page = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('folded', placement: 'header');

    expect($page->get('foldedRows'))->toHaveKey(dialogRowKey($page, 0));
});

it('opens the folded row that stops Next', function () {
    Hata::headerActions('resources.notes')->add(
        Action::make('wizard')->steps([
            Step::make('one')->schema([Repeater::make('lines')->schema([TextInput::make('name')->required()])->collapsed()]),
            Step::make('two')->schema([TextInput::make('note')]),
        ])->fillForm(['lines' => [['name' => '']]]),
    );
    $page = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('wizard', placement: 'header');
    $key = dialogRowKey($page, 0);
    expect($page->get('foldedRows'))->toHaveKey($key);

    $page->call('mountedActionStep', 1)->assertHasErrors(['mountedActionsData.0.lines.0.name']);

    expect($page->get('foldedRows'))->not->toHaveKey($key);
});

it('says a dialog went stale, rather than failing, when a row button is pressed in it', function () {
    Hata::headerActions('resources.notes')->add(
        Action::make('stale')
            ->visible(fn (): bool => Note::query()->where('title', 'Moved')->doesntExist())
            ->staleNotificationTitle('Changed meanwhile')
            ->schema([Repeater::make('lines')->schema([TextInput::make('name')])]),
    );
    $page = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('stale', placement: 'header');
    Note::query()->create(['title' => 'Moved']);

    dialogRowAction($page, 'add')->assertOk()->assertNotified('Changed meanwhile')->assertActionNotMounted();
});

it('takes a subclass of Repeater, and refuses a relationship one', function () {
    $own = new class('rows') extends Repeater {};

    expect($own->schema([TextInput::make('t')])->problemIn(FormPlace::Action))->toBeNull()
        ->and(Repeater::make('specs')->relationship()->schema([TextInput::make('t')])->problemIn(FormPlace::Action))->not->toBeNull();
});
