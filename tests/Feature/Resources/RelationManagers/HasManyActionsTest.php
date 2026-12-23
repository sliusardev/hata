<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\BulkAction;
use Hata\Actions\CreateAction;
use Hata\Actions\DissociateAction;
use Hata\Actions\Media\DeleteMedia;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\TextInput;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Document;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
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

it('creates a record in the slide-over through SaveRecord and its hooks, tied to the parent', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $saw = rmMachine('Saw');

    $manager = rmManager(PartsRelationManager::class, $drill)
        ->mountAction('create', placement: 'header')
        ->assertActionMounted('create')
        ->assertSeeHtml('data-test="action-modal-create"')
        ->assertSeeHtml('data-test="relation-dialog"')
        ->assertSeeHtml('data-test="field-name"')
        ->assertDontSeeHtml('data-test="field-machine_id"')
        ->set('data.name', 'Bolt')
        // a forged tie: the field is left out, and the parent's key is set after the hooks
        ->set('data.machine_id', (string) $saw->id)
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertActionNotMounted()
        ->assertSet('data', [])
        ->assertDispatched('hata-relations-changed')
        ->assertNotified();

    $part = Part::query()->where('name', 'Bolt')->sole();

    expect($part->machine_id)->toBe($drill->id)
        ->and(hasManyParts()->log)->toContain('beforeCreate', 'afterCreate')
        ->and($manager->html())->toContain('Bolt');
});

it('validates the slide-over with the related resource\'s rules, unique() included, and keeps it open', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    rmPart('Bolt', $drill, ['sku' => 'B-1']);

    rmManager(PartsRelationManager::class, $drill)
        ->mountAction('create', placement: 'header')
        ->set('data.name', '')
        ->set('data.sku', 'B-1')
        ->callMountedAction()
        ->assertHasErrors(['data.name', 'data.sku'])
        ->assertActionMounted('create')
        ->assertSeeHtml('data-test="relation-dialog"')
        // Cancel closes it: the form's state and errors go
        ->call('unmountAction')
        ->assertActionNotMounted()
        ->assertSet('data', [])
        ->assertHasNoErrors();

    expect(Part::query()->count())->toBe(1);
});

it('edits a record of the relation in the slide-over, its key locked, and never one outside it', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $saw = rmMachine('Saw');
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', $saw);

    $manager = rmManager(PartsRelationManager::class, $drill)
        ->mountAction('edit', record: $bolt->id)
        ->assertActionMounted('edit')
        ->assertSet('data.name', 'Bolt');

    expect(fn () => $manager->set('mountedActions.0.context.record', $blade->id))->toThrow(CannotUpdateLockedPropertyException::class);

    $manager->set('data.name', 'Hex bolt')
        ->set('data.machine_id', (string) $saw->id)
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertActionNotMounted();

    expect($bolt->fresh()?->name)->toBe('Hex bolt')
        ->and($bolt->fresh()?->machine_id)->toBe($drill->id)
        ->and(hasManyParts()->log)->toContain('beforeSave', 'afterSave');

    // a record of another machine is not in the manager: nothing opens
    rmManager(PartsRelationManager::class, $drill)
        ->mountAction('edit', record: $blade->id)
        ->assertActionNotMounted()
        ->assertSet('data', [])
        ->assertNotified();
});

it('deletes a record of the relation through DeleteRecord (to the trash) and not one outside it', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', rmMachine('Saw'));

    rmManager(PartsRelationManager::class, $drill)
        ->callAction('delete', record: $bolt->id)
        ->assertDispatched('hata-relations-changed')
        ->callAction('delete', record: $blade->id);

    expect(Part::query()->find($bolt->id))->toBeNull()
        ->and(Part::withTrashed()->find($bolt->id)?->trashed())->toBeTrue()
        ->and(Part::query()->find($blade->id))->not->toBeNull()
        ->and(hasManyParts()->log)->toContain('beforeDelete');
});

it('turns associate and dissociate on with true, and runs them', function () {
    $manager = new class extends PartsRelationManager
    {
        public function getHeaderActions(): array
        {
            return ['associate' => true];
        }

        public function recordActions(): array
        {
            return ['dissociate' => true];
        }

        public function bulkActions(): array
        {
            return ['dissociate' => true];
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

    $found = $testable->mountAction('associate', placement: 'header')->assertActionMounted('associate')->instance()->linkableOptions('');

    // the parts not on this machine: loose and on another machine, never its own
    expect(array_values($found))->toBe(['Blade', 'Loose nut']);

    $testable->set('data.recordId', (string) $loose->id)->callMountedAction()->assertHasNoErrors()->assertActionNotMounted();
    $testable->callAction('dissociate', record: $bolt->id);

    expect($loose->fresh()?->machine_id)->toBe($drill->id)
        ->and($bolt->fresh()?->machine_id)->toBeNull()
        ->and($blade->fresh()?->machine_id)->not->toBe($drill->id);

    // a part already on the machine cannot be associated again
    $testable->mountAction('associate', placement: 'header')->set('data.recordId', (string) $loose->id)->callMountedAction()->assertHasErrors(['data.recordId'])->assertActionMounted('associate');
});

it('drops an action with false, changes one with a closure, and runs the actions it adds', function () {
    $manager = new class extends PartsRelationManager
    {
        public function getHeaderActions(): array
        {
            return [
                'create' => fn (CreateAction $action) => $action->label('Add a part'),
                Action::make('import')->button()->action(fn (Model $owner): string => 'Imported for '.$owner->getAttribute('name')),
            ];
        }

        public function recordActions(): array
        {
            return [
                'delete' => false,
                Action::make('stamp')->action(function (Model $record): void {
                    $record->forceFill(['sku' => 'S-1'])->save();
                }),
            ];
        }

        public function bulkActions(): array
        {
            return [
                'delete' => false,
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
        'bulk' => ['archive'],
    ])->and($instance->headerActions()[0]->getLabel())->toBe('Add a part');

    $testable->assertSee('Add a part')
        ->callAction('import', placement: 'header')
        ->assertNotified(fn (array $toast): bool => str_contains((string) $toast['title'], 'Imported for Drill'))
        ->callAction('stamp', record: $bolt->id)
        ->set('selected', [(string) $nut->id])
        ->callAction('archive', placement: 'bulk');

    expect($bolt->fresh()?->sku)->toBe('S-1')
        ->and($nut->fresh()?->sku)->toBe('ARCH');
});

it('refuses a map entry for an action the manager does not have, one that is no action, or one of the wrong kind, naming the manager', function (string $placement, array $map, string $message) {
    $manager = new class extends PartsRelationManager
    {
        /** @var array<string, array<int|string, mixed>> */
        public static array $maps = [];

        public function getHeaderActions(): array
        {
            return self::$maps['header'] ?? [];
        }

        public function recordActions(): array
        {
            return self::$maps['record'] ?? [];
        }

        public function bulkActions(): array
        {
            return self::$maps['bulk'] ?? [];
        }
    };
    $manager::$maps = [$placement => $map];
    rmMachines([$manager::class]);
    rmUser(rmAll());

    expect(fn () => rmManager($manager::class, rmMachine()))->toThrow('The relation manager ['.$manager::class."]'s {$placement} actions{$message}");
})->with([
    'unknown name' => ['header', ['attach' => true], ' name the action [attach], which is none of the built-in ones'],
    'a record action in the header' => ['header', ['dissociate' => true], ' name the action [dissociate], which is none of the built-in ones'],
    'not an action' => ['record', ['oops'], ' hold string at [0]'],
    'a wrong value' => ['record', ['delete' => 'yes'], ' give the action [delete] string'],
    'a record action in the bulk bar' => ['bulk', [Action::make('stamp')->action(fn (): null => null)], ': the action [stamp] is not a BulkAction'],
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

    rmManager(PartsRelationManager::class, $drill)->mountAction('create', placement: 'header')->assertForbidden();
    rmManager(PartsRelationManager::class, $drill)->callAction('delete', record: $bolt->id)->assertForbidden();
    rmManager(PartsRelationManager::class, $drill)->call('callMountedAction')->assertNotFound();

    expect(Part::query()->count())->toBe(1);
});

it('refuses a forged call to the slide-over: an unknown name, a record on a header action, a record outside the manager, a lost permission', function () {
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine('Drill');
    $bolt = rmPart('Bolt', $drill);
    $blade = rmPart('Blade', rmMachine('Saw'));

    rmManager(PartsRelationManager::class, $drill)->call('mountAction', 'publish', [], ['placement' => 'header'])->assertNotFound();
    rmManager(PartsRelationManager::class, $drill)->call('mountAction', 'create', [], ['placement' => 'header', 'record' => $bolt->id])->assertNotFound();
    rmManager(PartsRelationManager::class, $drill)->call('mountAction', 'edit', [], ['placement' => 'record', 'record' => $blade->id])
        ->assertActionNotMounted()
        ->assertSet('data', []);

    // the permission goes while the slide-over is open: its Submit is refused, nothing is saved
    $manager = rmManager(PartsRelationManager::class, $drill)->mountAction('edit', record: $bolt->id)->set('data.name', 'Forged');
    rmUser(array_values(array_diff(rmAll(), ['parts.edit'])));
    $manager->callMountedAction()->assertForbidden();

    expect($bolt->fresh()?->name)->toBe('Bolt')
        ->and($blade->fresh()?->name)->toBe('Blade');
});

it('keeps an automatic action\'s permission when a map closure calls authorize(), or returns another action', function () {
    $manager = new class extends PartsRelationManager
    {
        public function getHeaderActions(): array
        {
            return ['create' => fn (Action $action) => $action->authorize(fn (): bool => true)];
        }

        public function recordActions(): array
        {
            return [
                'edit' => fn (Action $action) => $action->authorize(fn (): bool => true),
                'delete' => fn ($action) => $action->authorize(fn (): bool => true),
                // a closure turns an optional action on; this one replaces Dissociate with another of its class
                'dissociate' => fn (DissociateAction $action) => DissociateAction::make()->authorize(fn (): bool => true)->action(function (Model $record): void {
                    $record->forceFill(['machine_id' => null])->save();
                }),
            ];
        }

        public function bulkActions(): array
        {
            return [
                'delete' => fn ($action) => $action->authorize(fn (): bool => true),
                'dissociate' => fn ($action) => $action->authorize(fn (): bool => true),
            ];
        }
    };
    rmMachines([$manager::class]);
    rmUser(['rm-machines.view', 'parts.view']);
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    expect(rmActions(rmManager($manager::class, $drill), $bolt))->toBe(['header' => [], 'record' => [], 'bulk' => []]);

    rmManager($manager::class, $drill)->mountAction('create', placement: 'header')->assertForbidden();
    rmManager($manager::class, $drill)->mountAction('edit', record: $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->callAction('delete', record: $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->callAction('dissociate', record: $bolt->id)->assertForbidden();
    rmManager($manager::class, $drill)->set('selected', [(string) $bolt->id])->callAction('delete', placement: 'bulk')->assertForbidden();
    rmManager($manager::class, $drill)->set('selected', [(string) $bolt->id])->callAction('dissociate', placement: 'bulk')->assertForbidden();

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
        ->mountAction('create', placement: 'header')
        ->set('data.title', 'Manual')
        ->callMountedAction()
        ->assertHasNoErrors();

    $document = Document::query()->sole();

    expect($document->documentable_type)->toBe($drill->getMorphClass())
        ->and($document->documentable_id)->toBe($drill->id);
});

it('says a record whose key cannot be null cannot be dissociated, and leaves it', function () {
    $manager = new class extends DocumentsRelationManager
    {
        public function recordActions(): array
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
        ->callAction('dissociate', record: $manual->id)
        ->assertNotified(fn (array $toast): bool => str_contains((string) $toast['title'], 'cannot be left without a parent'));

    expect($manual->fresh()?->documentable_id)->toBe($drill->id);
});

it('never takes a site\'s own action named like a dialog for the manager\'s dialog', function () {
    $manager = new class extends PartsRelationManager
    {
        public function recordActions(): array
        {
            return [
                'edit' => false,
                Action::make('edit')
                    ->schema([TextInput::make('rename')])
                    ->action(fn (Model $record, array $data) => $record->forceFill(['name' => $data['rename']])->save()),
            ];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    $component = rmManager($manager::class, $drill)
        ->mountAction('edit', record: $bolt->id)
        ->assertActionMounted('edit')
        ->assertDontSeeHtml('data-test="relation-dialog"');

    expect($component->instance()->dialogDescription())->toBeNull();

    $component->setActionData(['rename' => 'Nut'])
        ->callMountedAction()
        ->assertActionNotMounted();

    expect($bolt->refresh()->name)->toBe('Nut');
});

it('records the files of a record saved in the manager\'s own form, and forgets them with it', function () {
    $manager = new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        protected static ?string $recordTitleAttribute = 'name';

        public function table(): array
        {
            return [TextColumn::make('name')];
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), MediaFile::make('photo_id')];
        }

        // no related resource: the manager deletes through the model
        public function relatedResource(): ?Resource
        {
            return null;
        }
    };
    app(Resources::class)->register(new class($manager::class) extends MakerResource
    {
        /** @param  class-string<RelationManager>  $manager */
        public function __construct(private string $manager) {}

        public function key(): string
        {
            return 'media-makers';
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }
    });
    $user = User::factory()->withRole('super-admin')->create();
    $this->actingAs($user);
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    [$first, $second] = Media::factory()->image()->count(2)->create()->all();
    $open = fn () => Livewire::test($manager::class, ['ownerResource' => 'media-makers', 'ownerKey' => $maker->id]);

    $open()->mountAction('create', placement: 'header')
        ->set('data.name', 'Drill')
        ->set('data.photo_id', $first->id)
        ->callMountedAction()
        ->assertHasNoErrors();
    $machine = Machine::query()->sole();

    expect(MediaUsage::query()->sole()->only(['media_id', 'usable_id', 'field']))->toBe(['media_id' => $first->id, 'usable_id' => $machine->id, 'field' => 'photo_id']);

    app(DeleteMedia::class)->handle($user, $first);
    expect($machine->fresh()?->photo_id)->toBeNull();

    $open()->mountAction('edit', record: $machine->id)->set('data.photo_id', $second->id)->callMountedAction()->assertHasNoErrors();
    expect(MediaUsage::query()->pluck('media_id')->all())->toBe([$second->id]);

    $open()->mountAction('delete', record: $machine->id)->callMountedAction();
    expect(Machine::query()->count())->toBe(0)
        ->and(MediaUsage::query()->count())->toBe(0);
});
