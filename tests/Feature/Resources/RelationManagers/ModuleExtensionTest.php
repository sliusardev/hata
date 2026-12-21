<?php

use Hata\Actions\Action;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Resources\PartResource;
use Tests\Fixtures\Resources\RelationManagers\PartsRelationManager;

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new PartResource);
    rmMachines([PartsRelationManager::class]);
    rmUser(rmAll());
});

it('lets a module remove an automatic action of one manager', function () {
    Hata::recordActions('relations.rm-machines.parts')->remove('delete');
    Hata::bulkActions('relations.rm-machines.parts')->remove('delete');

    expect(rmActions(rmManager(PartsRelationManager::class, rmMachine())))->toBe(['header' => ['create'], 'record' => ['edit'], 'bulk' => []]);
});

it('lets a module add a record action to every manager', function () {
    Hata::recordActions('relations.*')->add(Action::make('inspect')->label('Inspect')->icon('eye')
        ->action(fn (Model $record): string => 'Inspected '.$record->getAttribute('name')), order: 900);
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);

    $manager = rmManager(PartsRelationManager::class, $drill);

    expect(rmActions($manager)['record'])->toBe(['edit', 'delete', 'inspect']);

    $manager->callAction('inspect', record: $bolt->id)
        ->assertNotified(fn (array $toast): bool => str_contains((string) $toast['title'], 'Inspected Bolt'));
});

it('names the mounted row\'s record in its modal among several rows, and runs a live field\'s hook in its form', function () {
    Hata::recordActions('relations.*')
        ->add(Action::make('describe')->requiresConfirmation()->modalDescription(fn (Model $record): string => 'About '.$record->getAttribute('name'))->action(fn () => null))
        ->add(Action::make('label')
            ->schema([
                TextInput::make('text')->live()->afterStateUpdated(fn (?string $state, Set $set) => $set('upper', strtoupper((string) $state))),
                TextInput::make('upper'),
            ])
            ->action(fn () => null));
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);
    rmPart('Nut', $drill);
    rmPart('Screw', $drill);

    $manager = rmManager(PartsRelationManager::class, $drill)->mountAction('describe', record: $bolt->id);

    expect($manager->html())->toContain('About Bolt')->not->toContain('About Nut')->not->toContain('About Screw');

    $manager->callMountedAction()
        ->mountAction('label', record: $bolt->id)
        ->set('mountedActionsData.0.text', 'abc')
        ->assertSet('mountedActionsData.0.upper', 'ABC');
});
