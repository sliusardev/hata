<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\RecordTransaction;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
use Tests\Fixtures\Resources\RecordsLifecycleHooks;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * A machines resource (`hooked-machines`, deleted for good) whose lifecycle hooks note when they ran, registered.
 */
function hookedMachines(): Resource
{
    $resource = new class extends Resource
    {
        use RecordsLifecycleHooks;

        public static string $model = Machine::class;

        public function key(): string
        {
            return 'hooked-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), TextInput::make('model')];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($resource);

    return $resource;
}

/**
 * The notes resource with a trash (`hooked-notes`), its lifecycle hooks noting when they ran, registered.
 */
function hookedNotes(): Resource
{
    $resource = new class extends NoteResource
    {
        use RecordsLifecycleHooks;

        public function key(): string
        {
            return 'hooked-notes';
        }
    };
    app(Resources::class)->register($resource);

    return $resource;
}

function hookAdmin(): User
{
    return User::factory()->withRole('super-admin')->create();
}

/**
 * @param  array<string, mixed>  $data
 */
function hookedSave(Resource $resource, array $data, ?Model $record = null): Model
{
    return app(SaveRecord::class)->handle(hookAdmin(), $resource, $record, $data);
}

it('runs the create hooks in Filament\'s order, then afterCommit once the save committed', function () {
    $resource = hookedMachines();

    $machine = hookedSave($resource, ['name' => 'Press', 'model' => 'P-1']);

    expect($resource->log)->toBe(['beforeValidate', 'afterValidate', 'mutateFormDataBeforeCreate', 'beforeCreate', 'afterCreate', 'afterCommit:create'])
        ->and($resource->seen['beforeValidate'])->toBe(['name' => 'Press', 'model' => 'P-1'])
        ->and($resource->seen['beforeCreate'])->toBe([false, ['name' => 'Press', 'model' => 'P-1']])
        ->and($resource->seen['afterCreate'])->toBeTrue()
        ->and($machine->exists)->toBeTrue();
});

it('runs the edit hooks in Filament\'s order, beforeSave on the record as stored', function () {
    $resource = hookedMachines();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    hookedSave($resource, ['name' => 'Drill'], $machine);

    expect($resource->log)->toBe(['beforeValidate', 'afterValidate', 'mutateFormDataBeforeSave', 'beforeSave', 'afterSave', 'afterCommit:edit'])
        ->and($resource->seen['beforeSave'])->toBe(['Press', ['name' => 'Drill']])
        ->and($machine->fresh()?->name)->toBe('Drill');
});

it('runs the delete hooks around a delete for good and around a move to the trash', function () {
    $machines = hookedMachines();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    app(DeleteRecord::class)->handle(hookAdmin(), $machines, $machine);

    expect($machines->log)->toBe(['beforeDelete', 'afterDelete', 'afterCommit:delete'])
        ->and($machines->seen['beforeDelete'])->toBeTrue()
        ->and($machines->seen['afterDelete'])->toBeFalse()
        ->and(Machine::query()->whereKey($machine->id)->exists())->toBeFalse();

    $notes = hookedNotes();
    $note = Note::query()->forceCreate(['title' => 'Memo']);

    app(DeleteRecord::class)->handle(hookAdmin(), $notes, $note);

    expect($notes->log)->toBe(['beforeDelete', 'afterDelete', 'afterCommit:delete'])
        ->and($notes->seen['beforeDelete'])->toBeTrue()
        ->and($notes->seen['afterDelete'])->toBeFalse()
        ->and(Note::withTrashed()->findOrFail($note->id)->trashed())->toBeTrue();
});

it('stores what the mutators return, a key they add too, never a key of the request', function () {
    $resource = hookedMachines();
    $resource->mutate['mutateFormDataBeforeCreate'] = fn (array $data): array => [...$data, 'name' => mb_strtoupper($data['name']), 'power' => 42];
    $resource->mutate['mutateFormDataBeforeSave'] = fn (array $data, Model $record): array => [...$data, 'model' => $record->getAttribute('model').'-2'];

    $machine = hookedSave($resource, ['name' => 'Press', 'model' => 'P', 'power' => 7, 'featured' => true]);

    expect($resource->seen['mutateFormDataBeforeCreate'])->toBe(['name' => 'Press', 'model' => 'P'])
        ->and($machine->fresh()?->only(['name', 'model', 'power', 'featured']))->toBe(['name' => 'PRESS', 'model' => 'P', 'power' => 42, 'featured' => false]);

    hookedSave($resource, ['name' => 'Press', 'model' => 'Q'], $machine->fresh());

    expect($machine->fresh()?->only(['name', 'model', 'power']))->toBe(['name' => 'Press', 'model' => 'P-2', 'power' => 42]);
});

it('rolls the save or the delete back when a hook inside the transaction throws, and never calls afterCommit', function (string $hook, bool $edit) {
    $resource = hookedMachines();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $resource->throwIn = $hook;

    $action = match (true) {
        in_array($hook, ['beforeDelete', 'afterDelete'], true) => fn () => app(DeleteRecord::class)->handle(hookAdmin(), $resource, $machine),
        $edit => fn () => hookedSave($resource, ['name' => 'Drill'], $machine),
        default => fn () => hookedSave($resource, ['name' => 'Drill']),
    };

    expect($action)->toThrow(RuntimeException::class, "{$hook} failed.")
        ->and(Machine::query()->pluck('name')->all())->toBe(['Press'])
        ->and(array_filter($resource->log, fn (string $entry): bool => str_starts_with($entry, 'afterCommit')))->toBe([]);
})->with([
    'beforeCreate' => ['beforeCreate', false],
    'afterCreate' => ['afterCreate', false],
    'beforeSave' => ['beforeSave', true],
    'afterSave' => ['afterSave', true],
    'beforeDelete' => ['beforeDelete', false],
    'afterDelete' => ['afterDelete', false],
]);

it('calls afterCommit once the outermost transaction commits, and not when it rolls back', function () {
    $resource = hookedMachines();

    DB::transaction(function () use ($resource): void {
        hookedSave($resource, ['name' => 'Press']);

        expect($resource->log)->not->toContain('afterCommit:create');
    });

    expect($resource->log)->toContain('afterCommit:create');

    $resource->log = [];

    try {
        DB::transaction(function () use ($resource): void {
            hookedSave($resource, ['name' => 'Drill']);

            throw new RuntimeException('Outer failed.');
        });
    } catch (RuntimeException) {
    }

    expect($resource->log)->toContain('afterCreate')
        ->not->toContain('afterCommit:create')
        ->and(Machine::query()->where('name', 'Drill')->exists())->toBeFalse();
});

it('calls afterCommit of a record on another connection once that connection\'s transaction commits, never on a rollback', function () {
    config(['database.connections.hata_second' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    $model = new class extends Model
    {
        protected $connection = 'hata_second';
    };
    $second = DB::connection('hata_second');
    // One manager for both connections, as outside the tests: the testing one runs a commit's callbacks at level 1 of
    // any connection, taking it for the test's own transaction.
    $manager = new DatabaseTransactionsManager;
    DB::connection()->setTransactionManager($manager);
    $second->setTransactionManager($manager);
    $log = [];
    $note = function (string $entry) use (&$log, $second): Closure {
        return function () use (&$log, $entry, $second): void {
            $log[] = $entry.':'.$second->transactionLevel();
        };
    };

    try {
        RecordTransaction::run($model, $note('callback'), $note('afterCommit'));

        expect($log)->toBe(['callback:1', 'afterCommit:0']);

        $log = [];
        $second->transaction(function () use ($model, $note, &$log): void {
            RecordTransaction::run($model, $note('callback'), $note('afterCommit'));

            expect($log)->toBe(['callback:2']);
        });

        expect($log)->toBe(['callback:2', 'afterCommit:0']);

        $log = [];

        try {
            $second->transaction(function () use ($model, $note): void {
                RecordTransaction::run($model, $note('callback'), $note('afterCommit'));

                throw new RuntimeException('Outer failed.');
            });
        } catch (RuntimeException) {
        }

        expect($log)->toBe(['callback:2']);
    } finally {
        DB::connection()->setTransactionManager(app('db.transactions'));
        DB::purge('hata_second');
    }
});

it('calls neither afterDelete nor afterCommit when a foreign key refuses a delete for good', function () {
    $resource = new class extends MakerResource
    {
        use RecordsLifecycleHooks;

        public function key(): string
        {
            return 'hooked-makers';
        }
    };
    app(Resources::class)->register($resource);
    $maker = new Maker;
    $maker->forceFill(['name' => 'Siemens'])->save();
    Machine::query()->forceCreate(['name' => 'Extruder', 'maker_id' => $maker->id]);

    expect(fn () => app(DeleteRecord::class)->handle(hookAdmin(), $resource, $maker))->toThrow(ProtectedActionException::class)
        ->and($resource->log)->toBe(['beforeDelete'])
        ->and(Maker::query()->whereKey($maker->id)->exists())->toBeTrue();
});

it('fills the form through beforeFill, the fill mutator and afterFill on mount and on the refill after a save', function () {
    $resource = hookedMachines();
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'P-1']);
    $resource->mutate['mutateFormDataBeforeFill'] = fn (array $data): array => [...$data, 'model' => $data['model'].' (filled)', 'power' => 9];
    $resource->mutate['afterFill'] = fn (array $state): array => [...$state, 'name' => $state['name'].'!'];
    $this->actingAs(hookAdmin());

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'hooked-machines', 'record' => $machine->id]);

    expect($resource->log)->toBe(['beforeFill', 'mutateFormDataBeforeFill', 'afterFill'])
        ->and($resource->seen['mutateFormDataBeforeFill'])->toBe(['name' => 'Press', 'model' => 'P-1'])
        ->and($page->get('data'))->toMatchArray(['name' => 'Press!', 'model' => 'P-1 (filled)'])
        ->and($page->get('data'))->not->toHaveKey('power');

    $resource->log = [];
    $page->set('data.name', 'Drill')->call('save')->assertHasNoErrors();

    expect($resource->log)->toBe(['beforeValidate', 'afterValidate', 'mutateFormDataBeforeSave', 'beforeSave', 'afterSave', 'afterCommit:edit', 'beforeFill', 'mutateFormDataBeforeFill', 'afterFill'])
        ->and($page->get('data'))->toMatchArray(['name' => 'Drill!', 'model' => 'P-1 (filled) (filled)']);
});

it('fills a new record\'s form through beforeFill and afterFill, without the fill mutator', function () {
    $resource = hookedMachines();
    $resource->mutate['afterFill'] = fn (array $state): array => [...$state, 'model' => 'M-0'];
    $this->actingAs(hookAdmin());

    $page = Livewire::test('hata::admin.resources.create', ['resource' => 'hooked-machines']);

    expect($resource->log)->toBe(['beforeFill', 'afterFill'])
        ->and($page->get('data'))->toMatchArray(['name' => '', 'model' => 'M-0']);
});
