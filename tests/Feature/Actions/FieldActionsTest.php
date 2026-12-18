<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Pages\Page;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * A page whose form fields carry actions, and a header action whose own form does.
 */
class FieldActionsTestPage extends Page
{
    public ?string $ran = null;

    public function key(): string
    {
        return 'field-actions';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            TextInput::make('title')->hintAction(
                Action::make('fill')->action(fn (Set $set, ?string $state, TextInput $component) => $set('title', "Filled {$component->name} from {$state}")),
            ),
            TextInput::make('slug')
                ->suffixAction(Action::make('generate')->icon('sparkles')->action(fn (Get $get, Set $set) => $set('slug', Str::slug((string) $get('title')))))
                ->hintAction(Action::make('secret')->hidden()->action(fn (Set $set) => $set('slug', 'forged'))),
            TextInput::make('code')->hidden()->suffixAction(Action::make('reveal')->icon('eye')->action(fn (Set $set) => $set('code', 'forged'))),
            TextInput::make('locked')->disabled()->suffixAction(Action::make('unlock')->icon('lock-open')->action(fn (Set $set) => $set('locked', 'forged'))),
        ];
    }

    public function save(): void {}

    public function getHeaderActions(): array
    {
        return [
            Action::make('rename')
                ->schema([TextInput::make('name')->suffixAction(Action::make('suggest')->icon('light-bulb')->action(fn (Set $set, Get $get) => $set('name', 'Suggested for '.$get('name'))))])
                ->action(function (array $data): void {
                    $this->ran = (string) $data['name'];
                }),
        ];
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    Hata::pages()->add(FieldActionsTestPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * @return array<string, mixed>
 */
function fieldContext(string $path, string $form = 'data'): array
{
    return ['placement' => 'field', 'form' => $form, 'path' => $path];
}

it('draws a suffix action in its input and a hint action beside its label, each mounting with its field\'s context', function () {
    Livewire::test(FieldActionsTestPage::class)
        ->assertSeeHtml('data-test="field-suffix-actions"')
        ->assertSeeHtml('data-test="field-action-generate"')
        ->assertSeeHtml('data-test="field-title-hint-actions"')
        ->assertSeeHtml('data-test="field-action-fill"')
        ->assertSeeHtml('mountAction(&#039;generate&#039;, {}, JSON.parse(&#039;{\\u0022placement\\u0022:\\u0022field\\u0022,\\u0022form\\u0022:\\u0022data\\u0022,\\u0022path\\u0022:\\u0022slug\\u0022}&#039;))')
        // hidden: the action, the hidden field's, the disabled field's
        ->assertDontSeeHtml('data-test="field-action-secret"')
        ->assertDontSeeHtml('data-test="field-action-reveal"')
        ->assertDontSeeHtml('data-test="field-action-unlock"');
});

it('runs a field action in one request with $get and $set over the form\'s state, and no toast', function () {
    Livewire::test(FieldActionsTestPage::class)
        ->set('data.title', 'Hello World')
        ->call('mountAction', 'generate', [], fieldContext('slug'))
        ->assertSet('data.slug', 'hello-world')
        ->assertActionNotMounted()
        ->assertNotNotified();
});

it('gives a field action its $state and $component', function () {
    Livewire::test(FieldActionsTestPage::class)
        ->set('data.title', 'draft')
        ->call('mountAction', 'fill', [], fieldContext('title'))
        ->assertSet('data.title', 'Filled title from draft');
});

it('refuses a forged field action and changes nothing', function (string $name, array $context, int $status) {
    Livewire::test(FieldActionsTestPage::class)
        ->set('data.slug', 'kept')
        ->call('mountAction', $name, [], $context)
        ->assertStatus($status);
})->with([
    'another field\'s action' => ['generate', ['placement' => 'field', 'form' => 'data', 'path' => 'title'], 404],
    'a field the form has not' => ['generate', ['placement' => 'field', 'form' => 'data', 'path' => 'nothing'], 404],
    'no path' => ['generate', ['placement' => 'field', 'form' => 'data'], 404],
    'a hidden field' => ['reveal', ['placement' => 'field', 'form' => 'data', 'path' => 'code'], 404],
    'a disabled field' => ['unlock', ['placement' => 'field', 'form' => 'data', 'path' => 'locked'], 404],
    'a hidden action' => ['secret', ['placement' => 'field', 'form' => 'data', 'path' => 'slug'], 403],
    'a record named' => ['generate', ['placement' => 'field', 'form' => 'data', 'path' => 'slug', 'record' => 1], 404],
    'an action\'s form not mounted' => ['suggest', ['placement' => 'field', 'form' => 'mountedActionsData.0', 'path' => 'name'], 404],
]);

it('runs a field action of an action\'s form over that form\'s state, the action staying open with its data', function () {
    Livewire::test(FieldActionsTestPage::class)
        ->mountAction('rename')
        ->setActionData(['name' => 'Bob'])
        ->call('mountAction', 'suggest', [], fieldContext('name', 'mountedActionsData.0'))
        ->assertActionMounted('rename')
        ->assertSet('mountedActionsData.0.name', 'Suggested for Bob')
        ->assertSet('data.title', '')
        ->callMountedAction()
        ->assertSet('ran', 'Suggested for Bob')
        ->assertActionNotMounted();
});

it('refuses a field action where it does not apply', function (Closure $form, string $message) {
    expect($form)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a suffix action on a field without an input' => [fn () => Form::make([Select::make('kind')->options(['a' => 'A'])->suffixAction(Action::make('go')->icon('bolt')->action(fn () => null))]), 'uses suffixAction(): only a TextInput'],
    'a theme setting' => [fn () => Form::make([TextInput::make('tagline')->hintAction(Action::make('go')->action(fn () => null))], FormPlace::ThemeSettings), "a theme's settings run no actions"],
    'a dashboard filter' => [fn () => Form::make([TextInput::make('q')->hintAction(Action::make('go')->action(fn () => null))], FormPlace::DashboardFilters), "a dashboard's filters run no actions"],
    'a pivot field' => [fn () => Form::make([TextInput::make('note')->hintAction(Action::make('go')->action(fn () => null))], FormPlace::RelationPivot), 'pivot form runs no field code'],
    'a row\'s field' => [fn () => Repeater::make('offices')->schema([TextInput::make('city')->hintAction(Action::make('go')->action(fn () => null))]), "a row's fields have no actions"],
]);
