<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\BulkAction;
use Hata\Actions\CreateAction;
use Hata\Actions\DeleteAction;
use Hata\Actions\DeleteBulkAction;
use Hata\Actions\EditAction;
use Hata\Actions\EmptyTrashAction;
use Hata\Actions\ForceDeleteAction;
use Hata\Actions\ForceDeleteBulkAction;
use Hata\Actions\PublishAction;
use Hata\Actions\PublishBulkAction;
use Hata\Actions\RestoreAction;
use Hata\Actions\RestoreBulkAction;
use Hata\Actions\UnpublishAction;
use Hata\Actions\UnpublishBulkAction;
use Hata\Actions\ViewAction;
use Hata\Actions\ViewOnSiteAction;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new NoteResource);
    Cache::put('resources.prune_trash.notes', true, now()->addHour());
});

function notesList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'notes']);
}

it('names each ready action as Filament does', function (string $class, string $name) {
    expect($class::make()->getName())->toBe($name);
})->with([
    [CreateAction::class, 'create'], [EditAction::class, 'edit'], [ViewAction::class, 'view'], [ViewOnSiteAction::class, 'viewOnSite'],
    [PublishAction::class, 'publish'], [UnpublishAction::class, 'unpublish'], [DeleteAction::class, 'delete'], [RestoreAction::class, 'restore'],
    [ForceDeleteAction::class, 'forceDelete'], [DeleteBulkAction::class, 'delete'], [PublishBulkAction::class, 'publish'],
    [UnpublishBulkAction::class, 'unpublish'], [RestoreBulkAction::class, 'restore'], [ForceDeleteBulkAction::class, 'forceDelete'],
    [EmptyTrashAction::class, 'emptyTrash'],
]);

it('draws Create in the list\'s title row for a user who may create, as a link to the create page', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view'])->create());
    notesList()->assertDontSeeHtml('data-test="header-action-create"');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.create'])->create());
    $html = notesList()->html();

    expect($html)->toContain('data-test="header-action-create"')
        ->toContain('href="'.app(Resources::class)->get('notes')->getUrl('create').'"');

    // a link is never run through the runner
    notesList()->mountAction('create')->assertNotFound();
});

it('lets the resource\'s header map drop Create and add its own, and a module change it', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'mapped-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'index' ? ['create' => false, Action::make('importNotes')->action(fn () => 'Imported')] : [];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::test('hata::admin.resources.index', ['resource' => 'mapped-notes'])
        ->assertDontSeeHtml('data-test="header-action-create"')
        ->assertSeeHtml('data-test="header-action-importNotes"')
        ->callAction('importNotes')
        ->assertNotified('Imported');

    Hata::headerActions('resources.notes', page: 'index')->modify('create', fn (CreateAction $action) => $action->label('New note'));
    notesList()->assertSee('New note');
});

it('refuses a resource whose header map names no built-in, at registration', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'bad-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return ['archive' => false];
        }
    };

    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(InvalidArgumentException::class, "The resource [bad-notes]'s header actions name the action [archive]");
});

it('asks before deleting a row, and deletes on Submit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $note = Note::query()->create(['title' => 'Keep me']);

    $component = notesList()->mountAction('delete', record: $note->id)->assertActionMounted('delete');

    expect($component->html())->toContain('data-test="action-modal-delete"')
        ->toContain('data-test="action-modal-submit"');

    $component->callMountedAction();

    expect(Note::query()->find($note->id))->toBeNull();
});

it('refuses a selection of more keys than any page holds, before any query', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $note = Note::query()->create(['title' => 'Keep me']);
    $forged = array_map(strval(...), range(1, BulkAction::MAX_RECORDS + 1));

    notesList()->set('selected', $forged)->mountAction('delete', placement: 'bulk')->assertStatus(422);

    expect(Note::query()->find($note->id))->not->toBeNull();

    notesList()->set('selected', [(string) $note->id])->callAction('delete', placement: 'bulk');

    expect(Note::query()->find($note->id))->toBeNull();
});

it('says why the resource refuses a delete, with no Submit, and refuses a forged one', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'kept-notes';
        }

        public function deletionDenial(Model $record, HataUser $user): ?string
        {
            return 'Pinned notes stay';
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'Keep me']);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'kept-notes'])
        ->mountAction('delete', record: $note->id)
        ->assertSee('Pinned notes stay')
        ->assertDontSeeHtml('data-test="action-modal-submit"');

    $component->callMountedAction()->assertForbidden();

    expect(Note::query()->find($note->id))->not->toBeNull();
});

it('draws the record page\'s header actions from its map: Hata\'s, then the resource\'s own, which run on the page\'s record', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'edit-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'edit' ? ['delete' => false, Action::make('stamp')->action(fn (Note $record) => "Stamped {$record->title}")] : [];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'First']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'edit-notes', 'record' => $note->id])
        ->assertDontSeeHtml('data-test="delete-record"')
        ->assertSeeHtml('data-test="header-action-stamp"')
        ->callAction('stamp')
        ->assertNotified('Stamped First');

    // the resource without a map keeps Hata's Delete, run on the page's record
    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $note->id])
        ->assertSeeHtml('data-test="delete-record"')
        ->mountAction('delete')
        ->callMountedAction()
        ->assertRedirect(app(Resources::class)->get('notes')->getUrl());

    expect(Note::withTrashed()->find($note->id)?->trashed())->toBeTrue();
});

it('refuses a header action that names another record on the record page', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'First']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $note->id])
        ->call('mountAction', 'delete', [], ['placement' => 'header', 'record' => 99])
        ->assertNotFound();
});

it('draws Save and Cancel under the record form, and lets the resource and a module change them', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'form-notes';
        }

        public function getFormActions(): array
        {
            return ['cancel' => false, Action::make('stamp')->action(fn (Note $record) => "Stamped {$record->title}")];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'First']);

    $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $note->id])->html();
    expect($html)->toContain('data-test="save-bar-button"')
        ->toMatch('/<a[^>]*href="'.preg_quote(app(Resources::class)->get('notes')->getUrl(), '/').'"[^>]*data-test="cancel-record"|data-test="cancel-record"[^>]*href="'.preg_quote(app(Resources::class)->get('notes')->getUrl(), '/').'"/');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'form-notes', 'record' => $note->id])
        ->assertSeeHtml('data-test="save-bar-button"')
        ->assertDontSeeHtml('data-test="cancel-record"')
        ->assertSeeHtml('data-test="form-action-stamp"')
        ->callAction('stamp')
        ->assertNotified('Stamped First');

    Hata::formActions('resources.notes')->modify('save', fn (Action $action) => $action->label('Keep it'));
    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $note->id])->assertSee('Keep it');
});

it('refuses a resource whose form map names no built-in, at registration', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'bad-form-notes';
        }

        public function getFormActions(): array
        {
            return ['saveAndClose' => false];
        }
    };

    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(InvalidArgumentException::class, 'saveAndClose');
});

it('refuses forged header calls on the record page: delete on a trashed record, restore and delete for good on a live one', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $live = Note::query()->create(['title' => 'Live']);
    $trashed = Note::query()->create(['title' => 'Gone']);
    $trashed->delete();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $trashed->id])->call('mountAction', 'delete', [], ['placement' => 'header'])->assertForbidden();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $live->id])->call('mountAction', 'restore', [], ['placement' => 'header'])->assertForbidden();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'notes', 'record' => $live->id])->call('mountAction', 'forceDelete', [], ['placement' => 'header'])->assertForbidden();

    expect(Note::withTrashed()->find($live->id)?->trashed())->toBeFalse()
        ->and(Note::withTrashed()->find($trashed->id)?->trashed())->toBeTrue();
});

it('runs no header or form action for a view-only user or one who lost view since the page opened', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'stamped-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return [Action::make('mark')->action(fn () => 'Marked')];
        }

        public function getFormActions(): array
        {
            return [Action::make('stamp')->action(fn () => 'Stamped')];
        }
    };
    app(Resources::class)->register($resource);
    seedRolesAndPermissions();
    $note = Note::query()->create(['title' => 'First']);

    // a view-only user: the form is read-only, so the bar has no actions and none of them runs
    $viewer = User::factory()->withPermissions(['admin.access', 'stamped-notes.view'])->create();
    $this->actingAs($viewer);
    Livewire::test('hata::admin.resources.edit', ['resource' => 'stamped-notes', 'record' => $note->id])
        ->assertDontSeeHtml('data-test="form-action-stamp"')
        ->call('mountAction', 'stamp', [], ['placement' => 'form'])
        ->assertNotFound();

    // the page opened, then the user lost `view`: the header action is refused
    $editor = User::factory()->withPermissions(['admin.access', 'stamped-notes.view', 'stamped-notes.edit'])->create();
    $this->actingAs($editor);
    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'stamped-notes', 'record' => $note->id])
        ->assertSeeHtml('data-test="header-action-mark"');

    $editor->revokePermissionTo('stamped-notes.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $page->call('mountAction', 'mark', [], ['placement' => 'header'])->assertForbidden();
});

it('refuses a header map that names another page\'s built-in, at registration', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'misplaced-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'index' ? ['delete' => false] : [];
        }
    };

    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(InvalidArgumentException::class, 'delete');
});

it('gives each copy of a ready action its own state: a clone reads its own resource', function () {
    $notes = app(Resources::class)->get('notes');
    $other = new class extends NoteResource
    {
        public function key(): string
        {
            return 'other-notes';
        }

        public function createLabel(): string
        {
            return 'Other create';
        }
    };

    $original = CreateAction::make()->resource($notes);
    $copy = (clone $original)->resource($other);

    expect($copy->getLabel())->toBe('Other create')
        ->and($original->getLabel())->toBe($notes->createLabel());
});

it('rebinds to a copy only the closures bound to the action it copies', function () {
    $helper = Action::make('helper');
    $label = Closure::bind(fn (): string => 'From '.$this->getName(), $helper, Action::class);
    $original = Action::make('main')->label($label)->action(fn (): null => null);

    expect((clone $original)->getLabel())->toBe('From helper');

    // a subclass's own hooks (`$hooks`, an array of lists) read the copy's arguments, not the original's
    $class = new class('stamp') extends Action
    {
        public ?string $seen = null;

        protected function setUp(): void
        {
            $this->before(function (): void {
                $this->seen = is_string($this->getArguments()['who'] ?? null) ? $this->getArguments()['who'] : null;
            })->action(fn (): null => null);
        }
    };
    $hooked = $class::make('stamp');
    $copy = (clone $hooked)->arguments(['who' => 'the copy']);
    $copy->call();
    $copyOfCopy = (clone $copy)->arguments(['who' => 'its copy']);
    $copyOfCopy->call();

    expect($copy->seen)->toBe('the copy')
        ->and($copyOfCopy->seen)->toBe('its copy')
        ->and($hooked->seen)->toBeNull();
});

it('labels an action\'s form from its owner\'s lines, else the headline of a field\'s name, never a raw key', function () {
    Hata::recordActions('resources.notes')->add(
        Action::make('retitle')->schema([TextInput::make('title'), TextInput::make('priority_level')])->action(fn () => null),
    );
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'First']);

    $html = notesList()->mountAction('retitle', record: $note->id)->html();

    expect($html)->toContain('>Title<')
        ->toContain('Priority Level')
        ->not->toContain('content.fields.');
});

it('reads the named fields again from the record after a header action, keeping what the editor typed in the others', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'refreshed-notes';
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'edit' ? [
                Action::make('archive')
                    ->action(fn (Note $record) => $record->update(['body' => 'Archived']))
                    ->after(fn ($livewire) => $livewire->refreshFormData(['body'])),
            ] : [];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $note = Note::query()->create(['title' => 'First', 'body' => 'Draft']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'refreshed-notes', 'record' => $note->id])
        ->set('data.title', 'Typed, not saved')
        ->callAction('archive')
        ->assertSet('data.body', 'Archived')
        ->assertSet('data.title', 'Typed, not saved');

    expect($note->fresh()?->title)->toBe('First');
});
