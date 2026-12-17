<?php

use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Tables\Actions\Action;
use Hata\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Tests\Fixtures\Resources\Document;
use Tests\Fixtures\Resources\Part;
use Tests\Fixtures\Resources\PartResource;
use Tests\Fixtures\Resources\RelationManagers\DocumentsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\PartsRelationManager;

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new PartResource);
});

function hasManyParts(): PartResource
{
    $resource = app(Resources::class)->get('parts');
    assert($resource instanceof PartResource);

    return $resource;
}

it('gives a hasMany manager create, edit and delete, and keeps associate and dissociate off', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());

    expect(rmActions(rmManager(PartsRelationManager::class, rmMachine())))->toBe([
        'header' => ['create'],
        'record' => ['edit', 'delete'],
        'bulk' => ['delete'],
    ]);
});

it('creates a record in the dialog through SaveRecord and its hooks, tied to the parent', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $saw = rmMachine('Saw');

    $manager = rmManager(PartsRelationManager::class, $drill)
        ->call('runHeaderAction', 'create')
        ->assertSet('modalAction', 'create')
        ->assertSet('showActionModal', true)
        ->assertSeeHtml('data-test="relation-modal"')
        ->assertSeeHtml('data-test="field-name"')
        ->assertDontSeeHtml('data-test="field-machine_id"')
        ->set('data.name', 'Bolt')
        // a forged tie: the field is left out, and the parent's key is set after the hooks
        ->set('data.machine_id', (string) $saw->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showActionModal', false)
        ->assertSet('modalAction', '')
        ->assertDispatched('hata-relations-changed')
        ->assertDispatched('toast-show');

    $part = Part::query()->where('name', 'Bolt')->sole();

    expect($part->machine_id)->toBe($drill->id)
        ->and(hasManyParts()->log)->toContain('beforeCreate', 'afterCreate')
        ->and($manager->html())->toContain('Bolt');
});

it('validates the dialog with the related resource\'s rules, unique() included', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    rmPart('Bolt', $drill, ['sku' => 'B-1']);

    rmManager(PartsRelationManager::class, $drill)
        ->call('runHeaderAction', 'create')
        ->set('data.name', '')
        ->set('data.sku', 'B-1')
        ->call('save')
        ->assertHasErrors(['data.name', 'data.sku'])
        ->assertSet('showActionModal', true);

    expect(Part::query()->count())->toBe(1);
});

it('edits a record of the relation in the dialog, its key locked, and never one outside it', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $saw = rmMachine('Saw');
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', $saw);

    $manager = rmManager(PartsRelationManager::class, $drill)
        ->call('runRowAction', 'edit', $bolt->id)
        ->assertSet('modalAction', 'edit')
        ->assertSet('modalRecordKey', $bolt->id)
        ->assertSet('data.name', 'Bolt');

    expect(fn () => $manager->set('modalRecordKey', $blade->id))->toThrow(CannotUpdateLockedPropertyException::class);

    $manager->set('data.name', 'Hex bolt')
        ->set('data.machine_id', (string) $saw->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showActionModal', false);

    expect($bolt->fresh()?->name)->toBe('Hex bolt')
        ->and($bolt->fresh()?->machine_id)->toBe($drill->id)
        ->and(hasManyParts()->log)->toContain('beforeSave', 'afterSave');

    // a record of another machine is not in the manager: nothing opens
    rmManager(PartsRelationManager::class, $drill)
        ->call('runRowAction', 'edit', $blade->id)
        ->assertSet('modalAction', '')
        ->assertDispatched('toast-show');
});

it('deletes a record of the relation through DeleteRecord (to the trash) and not one outside it', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', rmMachine('Saw'));

    rmManager(PartsRelationManager::class, $drill)
        ->call('runRowAction', 'delete', $bolt->id)
        ->assertDispatched('hata-relations-changed')
        ->call('runRowAction', 'delete', $blade->id);

    expect(Part::query()->find($bolt->id))->toBeNull()
        ->and(Part::withTrashed()->find($bolt->id)?->trashed())->toBeTrue()
        ->and(Part::query()->find($blade->id))->not->toBeNull()
        ->and(hasManyParts()->log)->toContain('beforeDelete');
});

it('turns associate and dissociate on with true, and runs them', function () {
    $manager = new class extends PartsRelationManager
    {
        public function actions(): array
        {
            return ['associate' => true, 'dissociate' => true];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $loose = rmPart('Loose nut', null);
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', rmMachine('Saw'));

    $testable = rmManager($manager::class, $drill);

    expect(rmActions($testable))->toBe([
        'header' => ['create', 'associate'],
        'record' => ['edit', 'delete', 'dissociate'],
        'bulk' => ['delete', 'dissociate'],
    ]);

    $found = $testable->call('runHeaderAction', 'associate')->assertSet('modalAction', 'associate')->instance()->searchFormSelect('recordId', '');

    // the parts not on this machine: loose and on another machine, never its own
    expect(array_column($found, 'label'))->toBe(['Blade', 'Loose nut']);

    $testable->set('data.recordId', (string) $loose->id)->call('save')->assertHasNoErrors();
    $testable->call('runRowAction', 'dissociate', $bolt->id);

    expect($loose->fresh()?->machine_id)->toBe($drill->id)
        ->and($bolt->fresh()?->machine_id)->toBeNull()
        ->and($blade->fresh()?->machine_id)->not->toBe($drill->id);

    // a part already on the machine cannot be associated again
    $testable->call('runHeaderAction', 'associate')->set('data.recordId', (string) $loose->id)->call('save')->assertHasErrors(['data.recordId']);
});

it('drops an action with false, changes one with a closure, and runs the actions it adds', function () {
    $manager = new class extends PartsRelationManager
    {
        public function actions(): array
        {
            return [
                'delete' => false,
                'create' => fn (Action $action) => $action->label('Add a part'),
                Action::make('import')->header()->button()->action(fn (Model $owner): string => 'Imported for '.$owner->getAttribute('name')),
                Action::make('stamp')->action(function (Model $record): void {
                    $record->forceFill(['sku' => 'S-1'])->save();
                }),
                BulkAction::make('archive')->action(function (Collection $records): string {
                    $records->each(fn (Model $record) => $record->forceFill(['sku' => 'ARCH'])->save());

                    return 'Archived';
                }),
            ];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $bolt = rmPart('Bolt', $drill);
    $nut = rmPart('Nut', $drill);

    $testable = rmManager($manager::class, $drill);
    $instance = $testable->instance();
    assert($instance instanceof RelationManager);

    expect(rmActions($testable))->toBe([
        'header' => ['create', 'import'],
        'record' => ['edit', 'stamp'],
        // `'delete' => false` drops the record and the bulk Delete
        'bulk' => ['archive'],
    ])->and($instance->headerActions()[0]->label)->toBe('Add a part');

    $testable->assertSee('Add a part')
        ->call('runHeaderAction', 'import')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_contains((string) json_encode($params), 'Imported for Drill'))
        ->call('runRowAction', 'stamp', $bolt->id)
        ->set('selected', [(string) $nut->id])
        ->call('runBulkAction', 'archive');

    expect($bolt->fresh()?->sku)->toBe('S-1')
        ->and($nut->fresh()?->sku)->toBe('ARCH');
});

it('refuses a map entry for an action the manager does not have, or one that is no action', function (array $map, string $message) {
    $manager = new class extends PartsRelationManager
    {
        /** @var array<int|string, mixed> */
        public static array $map = [];

        public function actions(): array
        {
            return self::$map;
        }
    };
    $manager::$map = $map;
    rmMachines([$manager::class]);
    rmUser(rmAll());

    expect(fn () => rmManager($manager::class, rmMachine()))->toThrow($message);
})->with([
    'unknown name' => [['attach' => true], 'names the action [attach], which the manager does not have'],
    'not an action' => [['oops'], 'holds string at [0]'],
    'a wrong value' => [['delete' => 'yes'], 'gives the action [delete] string'],
]);

it('drops every automatic action with $automaticActions = false', function () {
    $manager = new class extends PartsRelationManager
    {
        protected static bool $automaticActions = false;
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());

    expect(rmActions(rmManager($manager::class, rmMachine())))->toBe(['header' => [], 'record' => [], 'bulk' => []]);
});

it('hides each action without its permission', function (array $without, array $expected) {
    rmMachines([PartsRelationManager::class]);
    rmUser(array_values(array_diff(rmAll(), $without)));
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    expect(rmActions(rmManager(PartsRelationManager::class, $drill), $bolt))->toBe($expected);
})->with([
    'no create on the related' => [['parts.create'], ['header' => [], 'record' => ['edit', 'delete'], 'bulk' => ['delete']]],
    'no edit on the parent' => [['rm-machines.edit'], ['header' => [], 'record' => ['edit', 'delete'], 'bulk' => ['delete']]],
    'no edit on the related' => [['parts.edit'], ['header' => ['create'], 'record' => ['delete'], 'bulk' => ['delete']]],
    'no delete on the related' => [['parts.delete'], ['header' => ['create'], 'record' => ['edit'], 'bulk' => []]],
]);

it('refuses a forged action the user may not run, and changes nothing', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(array_values(array_diff(rmAll(), ['parts.create', 'parts.delete'])));
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    rmManager(PartsRelationManager::class, $drill)->call('runHeaderAction', 'create')->assertNotFound();
    rmManager(PartsRelationManager::class, $drill)->call('runRowAction', 'delete', $bolt->id)->assertForbidden();
    rmManager(PartsRelationManager::class, $drill)->call('save')->assertNotFound();

    expect(Part::query()->count())->toBe(1);
});

it('keeps an automatic action\'s permission when a map closure calls authorize(), or returns another action', function () {
    $manager = new class extends PartsRelationManager
    {
        public function actions(): array
        {
            return [
                'create' => fn (Action $action) => $action->authorize(fn (): bool => true),
                'edit' => fn (Action $action) => $action->authorize(fn (): bool => true),
                // untyped: the record Delete and its bulk twin
                'delete' => fn ($action) => $action->authorize(fn (): bool => true),
                // a closure turns an optional action on in both lists; this one replaces the record Dissociate
                'dissociate' => fn (Action $action) => Action::make('dissociate')->authorize(fn (): bool => true)->action(function (Model $record): void {
                    $record->forceFill(['machine_id' => null])->save();
                }),
            ];
        }
    };
    rmMachines([$manager::class]);
    rmUser(['rm-machines.view', 'parts.view']);
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    expect(rmActions(rmManager($manager::class, $drill), $bolt))->toBe(['header' => [], 'record' => [], 'bulk' => []]);

    rmManager($manager::class, $drill)->call('runHeaderAction', 'create')->assertNotFound();
    rmManager($manager::class, $drill)->call('runRowAction', 'edit', $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->call('runRowAction', 'delete', $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->call('runRowAction', 'dissociate', $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->set('selected', [(string) $bolt->id])->call('runBulkAction', 'delete')->assertNotFound();
    rmManager($manager::class, $drill)->set('selected', [(string) $bolt->id])->call('runBulkAction', 'dissociate')->assertNotFound();

    expect($bolt->fresh()?->machine_id)->toBe($drill->id)
        ->and($bolt->fresh()?->trashed())->toBeFalse();

    // with the permissions the same map runs them all
    rmUser(rmAll());
    expect(rmActions(rmManager($manager::class, $drill), $bolt))->toBe([
        'header' => ['create'],
        'record' => ['edit', 'delete', 'dissociate'],
        'bulk' => ['delete', 'dissociate'],
    ]);
});

it('creates a morphMany record with its own form, setting both morph columns', function () {
    rmMachines([DocumentsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();

    rmManager(DocumentsRelationManager::class, $drill)
        ->call('runHeaderAction', 'create')
        ->set('data.title', 'Manual')
        ->call('save')
        ->assertHasNoErrors();

    $document = Document::query()->sole();

    expect($document->documentable_type)->toBe($drill->getMorphClass())
        ->and($document->documentable_id)->toBe($drill->id);
});

it('says a record whose key cannot be null cannot be dissociated, and leaves it', function () {
    $manager = new class extends DocumentsRelationManager
    {
        public function actions(): array
        {
            return ['dissociate' => true];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $manual = new Document;
    $manual->forceFill(['title' => 'Manual', 'documentable_type' => $drill->getMorphClass(), 'documentable_id' => $drill->id])->save();

    rmManager($manager::class, $drill)
        ->call('runRowAction', 'dissociate', $manual->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_contains((string) json_encode($params, JSON_UNESCAPED_UNICODE), 'cannot be left without a parent'));

    expect($manual->fresh()?->documentable_id)->toBe($drill->id);
});
