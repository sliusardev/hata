<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\RowAction;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Part;

/**
 * The relation manager action tests' helpers: machines under the key `rm-machines` whose managers a test lists, a
 * user with the given permissions, and a manager mounted on a machine.
 */

/**
 * Registers machines under `rm-machines` listing the given managers; their permissions are `rm-machines.<ability>`.
 *
 * @param  list<class-string<RelationManager>>  $relations
 */
function rmMachines(array $relations): void
{
    app(Resources::class)->register(new class($relations) extends MachineResource
    {
        /**
         * @param  list<class-string<RelationManager>>  $relations
         */
        public function __construct(private array $relations) {}

        public function key(): string
        {
            return 'rm-machines';
        }

        public function getRelations(): array
        {
            return $this->relations;
        }
    });
}

/**
 * @param  list<string>  $permissions
 */
function rmUser(array $permissions): HataUser&User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * Every permission of the parent machines, the parts and the tags.
 *
 * @return list<string>
 */
function rmAll(): array
{
    $permissions = [];

    foreach (['rm-machines', 'parts', 'tags'] as $key) {
        foreach (['view', 'create', 'edit', 'delete'] as $ability) {
            $permissions[] = "{$key}.{$ability}";
        }
    }

    return $permissions;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function rmMachine(string $name = 'Drill', array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, ...$attributes])->save();

    return $machine;
}

function rmPart(string $name, ?Model $machine, array $attributes = []): Part
{
    $part = new Part;
    $part->forceFill(['name' => $name, 'machine_id' => $machine?->getKey(), ...$attributes])->save();

    return $part;
}

/**
 * @param  class-string<RelationManager>  $manager
 */
function rmManager(string $manager, Model $machine): Testable
{
    return Livewire::test($manager, ['ownerResource' => 'rm-machines', 'ownerKey' => $machine->getKey()]);
}

/**
 * The keys of the manager's header, record and bulk actions the user sees: the record actions those allowed on the
 * given record (a record action's permission is per record), else every one listed.
 *
 * @return array{header: list<string>, record: list<string>, bulk: list<string>}
 */
function rmActions(Testable $manager, ?Model $record = null): array
{
    $instance = $manager->instance();
    assert($instance instanceof RelationManager);
    $user = auth()->user();
    assert($user instanceof HataUser);
    $context = (fn () => $this->listContext())->call($instance);
    $rows = array_values(array_filter($instance->listRowActions, fn (RowAction $action): bool => $record === null || $action->allows($user, $record, $context, $instance)));

    return [
        'header' => array_map(fn ($action): string => $action->key, $instance->headerActions()),
        'record' => array_map(fn ($action): string => $action->key, $rows),
        'bulk' => array_map(fn ($action): string => $action->key, $instance->listBulkActions),
    ];
}
