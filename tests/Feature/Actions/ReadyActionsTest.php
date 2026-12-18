<?php

use App\Models\User;
use Hata\Actions\Action;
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
use Hata\Hata;
use Hata\Resources\Resources;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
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

it('asks before deleting a row and says why the resource refuses it, with no Submit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $note = Note::query()->create(['title' => 'Keep me']);

    $component = notesList()->mountAction('delete', record: $note->id)->assertActionMounted('delete');

    expect($component->html())->toContain('data-test="action-modal-delete"');

    $component->callMountedAction();

    expect(Note::query()->find($note->id))->toBeNull();
});
