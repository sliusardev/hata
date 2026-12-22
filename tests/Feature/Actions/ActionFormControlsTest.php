<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Resources\Resources;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

// A server-searched Select and a bulkToggleable() CheckboxList in an action's form talk to that form (its state root,
// `mountedActionsData.<n>`), on a list as on a record page, never to the page's own form.

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new NoteResource);
    Hata::recordActions('resources.notes')->add(
        Action::make('tag')
            ->schema(fn (): array => [
                Select::make('city')->getOptionLabelUsing(fn (string $value): ?string => ['1' => 'Kyiv', '2' => 'Lviv'][$value] ?? null)->getSearchResultsUsing(fn (string $search): array => array_filter(['1' => 'Kyiv', '2' => 'Lviv'], fn (string $name): bool => str_contains($name, $search))),
                CheckboxList::make('colors')->options(['red' => 'Red', 'green' => 'Green'])->bulkToggleable(),
                Select::make('secret')->getOptionLabelUsing(fn (): ?string => null)->getSearchResultsUsing(fn (): array => ['x' => 'Hidden'])->hidden(),
            ])
            ->action(fn () => null),
    );
    test()->actingAs(User::factory()->withRole('super-admin')->create());
});

it('searches an action form\'s Select and toggles its CheckboxList on a list, in the action\'s own state', function () {
    $note = Note::query()->create(['title' => 'First']);

    $list = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])
        ->mountAction('tag', record: $note->id)
        ->assertActionMounted('tag');

    expect($list->instance()->searchFormSelect('city', 'Ky', 'mountedActionsData.0'))->toBe([['value' => '1', 'label' => 'Kyiv']]);

    $list->setActionData(['city' => '2'])->assertSeeHtml('Lviv');

    $list->call('toggleCheckboxListOptions', 'colors', true, null, null, 'mountedActionsData.0')
        ->assertSet('mountedActionsData.0.colors', ['red', 'green'])
        ->call('toggleCheckboxListOptions', 'colors', false, null, null, 'mountedActionsData.0')
        ->assertSet('mountedActionsData.0.colors', []);
});

it('draws the action form\'s state root into the dropdown and the toggle buttons', function () {
    $note = Note::query()->create(['title' => 'First']);

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('tag', record: $note->id)->html();

    expect($html)->toContain('form: \'mountedActionsData.0\'')
        ->toContain('toggleCheckboxListOptions(\'colors\', true, null, null, \'mountedActionsData.0\')');
});

it('refuses a root that is no mounted action\'s, a hidden field, and the page form on a component without one', function () {
    $note = Note::query()->create(['title' => 'First']);
    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('tag', record: $note->id);

    $list()->call('searchFormSelect', 'city', 'Ky', 'mountedActionsData.3')->assertNotFound();
    $list()->call('searchFormSelect', 'city', 'Ky', 'pivot')->assertNotFound();
    $list()->call('searchFormSelect', 'secret', '', 'mountedActionsData.0')->assertNotFound();
    $list()->call('searchFormSelect', 'city', 'Ky')->assertNotFound();
    $list()->call('toggleCheckboxListOptions', 'colors', true, null, null, 'mountedActionsData.1')->assertNotFound();
});

it('refuses disableOptionWhen() in an action\'s form, whose kept values are the page form\'s', function () {
    expect(Select::make('size')->options(['s' => 'S'])->disableOptionWhen(fn (): bool => true)->problemIn(FormPlace::Action))->toContain('disableOptionWhen()')
        ->and(CheckboxList::make('colors')->options(['red' => 'Red'])->disableOptionWhen(fn (): bool => true)->problemIn(FormPlace::Action))->toContain('disableOptionWhen()')
        ->and(CheckboxList::make('colors')->options(['red' => 'Red'])->bulkToggleable()->problemIn(FormPlace::Action))->toBeNull();
});

it('takes a password in an action\'s form: masked, never filled, and absent from the data when left empty', function () {
    $note = Note::query()->create(['title' => 'First']);
    $got = [];
    Hata::recordActions('resources.notes')->add(
        Action::make('connect')
            ->schema([TextInput::make('host'), TextInput::make('token')->password()])
            ->fillForm(['host' => 'example.com', 'token' => 'stored-secret'])
            ->action(function (array $data) use (&$got): void {
                $got[] = $data;
            }),
    );
    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->mountAction('connect', record: $note->id);

    $mounted = $list()->assertActionDataSet(['host' => 'example.com', 'token' => '']);
    expect($mounted->html().json_encode($mounted->snapshot))->toContain('type="password"')->not->toContain('stored-secret');
    $mounted->callMountedAction();
    $list()->setActionData(['token' => 'typed'])->callMountedAction();

    expect($got)->toBe([['host' => 'example.com'], ['host' => 'example.com', 'token' => 'typed']])
        ->and(TextInput::make('a')->password()->confirmed()->problemIn(FormPlace::Action))->toContain('confirmed()');
});
