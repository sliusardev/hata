<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

/**
 * A notes resource whose form's map is the test's.
 */
class SaveGateNoteResource extends NoteResource
{
    /** @var array<array-key, mixed> */
    public static array $formActions = [];

    /** @var list<string> */
    public static array $log = [];

    public function key(): string
    {
        return 'save-gate-notes';
    }

    public function getFormActions(): array
    {
        return self::$formActions;
    }
}

/**
 * A Hata page with a form whose map is the test's; its own save() keeps what it saved.
 */
class SaveGatePage extends Page
{
    /** @var array<array-key, mixed> */
    public static array $formActions = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public function key(): string
    {
        return 'save-gate';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [TextInput::make('title')->required()];
    }

    public function getFormActions(): array
    {
        return self::$formActions;
    }

    public function save(): void
    {
        self::$saved = $this->form->getState();
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    SaveGateNoteResource::$formActions = [];
    SaveGateNoteResource::$log = [];
    SaveGatePage::$formActions = [];
    SaveGatePage::$saved = null;
    test()->actingAs(User::factory()->withRole('super-admin')->create());
});

/**
 * The record page of a note of the resource, its form's map `$formActions` (the resource registered once a test).
 */
function saveGateNotes(array $formActions): Testable
{
    SaveGateNoteResource::$formActions = $formActions;

    if (app(Resources::class)->find('save-gate-notes') === null) {
        app(Resources::class)->register(new SaveGateNoteResource);
    }

    $note = Note::query()->firstOrCreate(['title' => 'First']);

    return Livewire::test('hata::admin.resources.edit', ['resource' => 'save-gate-notes', 'record' => $note->id]);
}

it('refuses a save and a "Save and go" of a record form whose Save is dropped, hidden, refused or disabled', function (array $map) {
    saveGateNotes($map)->set('data.title', 'Changed')->call('save')->assertForbidden();
    saveGateNotes($map)->set('data.title', 'Changed')->call('saveAndGo', '/admin')->assertForbidden();

    expect(Note::query()->where('title', 'Changed')->exists())->toBeFalse();
})->with([
    'dropped' => [['save' => false]],
    'hidden' => [['save' => fn (Action $action) => $action->hidden()]],
    'refused' => [['save' => fn (Action $action) => $action->authorize(fn (): bool => false)]],
    'disabled' => [['save' => fn (Action $action) => $action->disabled()]],
]);

it('submits a plain Save straight to save(), in one request', function () {
    saveGateNotes([])
        ->assertSeeHtml('wire:submit="save"')
        ->set('data.title', 'Changed')
        ->call('save')
        ->assertHasNoErrors();

    expect(Note::query()->where('title', 'Changed')->exists())->toBeTrue();
});

it('draws no submit for a form without a Save to run', function () {
    saveGateNotes(['save' => false])
        ->assertDontSeeHtml('wire:submit="save"')
        ->assertDontSeeHtml('data-test="save-and-go"');
});

it('asks first for a Save that requiresConfirmation(), runs its hooks around save(), and offers no "Save and go"', function () {
    $map = ['save' => fn (Action $action) => $action->requiresConfirmation()
        ->before(function () {
            SaveGateNoteResource::$log[] = 'before';
        })
        ->after(function () {
            SaveGateNoteResource::$log[] = 'after';
        })];

    saveGateNotes($map)->set('data.title', 'Confirmed')->call('saveAndGo', '/admin')->assertForbidden();

    $page = saveGateNotes($map)
        ->assertSeeHtml('wire:submit="mountAction(&#039;save&#039;, {}, { placement: &#039;form&#039; })"')
        ->assertDontSeeHtml('data-test="save-and-go"')
        ->set('data.title', 'Confirmed');

    $page->call('mountAction', 'save', [], ['placement' => 'form'])
        ->assertActionMounted('save');

    expect(Note::query()->where('title', 'Confirmed')->exists())->toBeFalse();

    $page->callMountedAction()->assertActionNotMounted()->assertHasNoErrors();

    expect(Note::query()->where('title', 'Confirmed')->exists())->toBeTrue()
        ->and(SaveGateNoteResource::$log)->toBe(['before', 'after']);
});

it('asks before a Save only when its closure says so, the words of the question changing nothing', function () {
    $page = saveGateNotes(['save' => fn (Action $action) => $action
        ->requiresConfirmation(fn (Component $livewire): bool => data_get($livewire, 'data.title') === 'Ask')
        ->modalHeading('Sure?')->modalDescription(fn (): string => 'It is lost.')]);

    $page->set('data.title', 'Plain')->call('mountAction', 'save', [], ['placement' => 'form'])->assertActionNotMounted();
    expect(Note::query()->where('title', 'Plain')->exists())->toBeTrue();

    $page->set('data.title', 'Ask')->call('mountAction', 'save', [], ['placement' => 'form'])->assertActionMounted('save')->assertSee('It is lost.');
    expect(Note::query()->where('title', 'Ask')->exists())->toBeFalse();
});

it('closes a confirmed Save whose form fails, with the errors on the page\'s fields, and runs nothing after it', function () {
    saveGateNotes(['save' => fn (Action $action) => $action->requiresConfirmation()->after(function () {
        SaveGateNoteResource::$log[] = 'after';
    })])
        ->set('data.title', '')
        ->call('mountAction', 'save', [], ['placement' => 'form'])
        ->callMountedAction()
        ->assertActionNotMounted()
        ->assertHasErrors(['data.title']);

    expect(SaveGateNoteResource::$log)->toBe([]);
});

it('refuses a Hata page\'s own save() when its form\'s Save is dropped, and runs a confirmed one through the runner', function () {
    SaveGatePage::$formActions = ['save' => false];
    Hata::pages()->add(SaveGatePage::class);

    Livewire::test(SaveGatePage::class)->set('data.title', 'Kept')->call('save')->assertForbidden();
    Livewire::test(SaveGatePage::class)->set('data.title', 'Kept')->call('saveAndGo', '/admin')->assertForbidden();

    expect(SaveGatePage::$saved)->toBeNull();

    SaveGatePage::$formActions = ['save' => fn (Action $action) => $action->requiresConfirmation()];
    Livewire::test(SaveGatePage::class)
        ->set('data.title', '')
        ->call('mountAction', 'save', [], ['placement' => 'form'])
        ->callMountedAction()
        ->assertHasErrors(['data.title'])
        ->assertActionNotMounted()
        ->set('data.title', 'Saved')
        ->call('mountAction', 'save', [], ['placement' => 'form'])
        ->callMountedAction();

    expect(SaveGatePage::$saved)->toBe(['title' => 'Saved']);
});

it('saves a Hata page through its plain Save as before', function () {
    Hata::pages()->add(SaveGatePage::class);

    Livewire::test(SaveGatePage::class)->assertSeeHtml('wire:submit="save"')->set('data.title', 'Plain')->call('save')->assertHasNoErrors();

    expect(SaveGatePage::$saved)->toBe(['title' => 'Plain']);
});
