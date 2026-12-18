<?php

use Hata\Forms\Components\TextInput;
use Hata\Resources\Resources;
use Tests\Fixtures\Resources\PartResource;
use Tests\Fixtures\Resources\RelationManagers\DocumentsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\MachineTagsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\PartsRelationManager;
use Tests\Fixtures\Resources\TagResource;

/**
 * A manager's own `form()` and `pivotForm()` are labelled by the site's lines under the relation, else the related
 * resource's, else by the headline of the field's name: never a raw key.
 */
beforeEach(function () {
    seedRolesAndPermissions();
});

it('labels an own form without a related resource by the headline of the name, or the line under the relation', function () {
    rmMachines([DocumentsRelationManager::class]);
    rmUser(rmAll());

    rmManager(DocumentsRelationManager::class, rmMachine())
        ->mountAction('create', placement: 'header')
        ->assertSee('Title')
        ->assertDontSee('content.fields.title');

    app('translator')->addLines(['hata_resources.rm-machines.relations.documents.fields.title' => 'Document title'], 'en');

    rmManager(DocumentsRelationManager::class, rmMachine('Saw'))
        ->mountAction('create', placement: 'header')
        ->assertSee('Document title');
});

it('labels an own form over a related resource by the related resource\'s lines, the relation\'s line first', function () {
    app(Resources::class)->register(new PartResource);
    $manager = new class extends PartsRelationManager
    {
        public function form(): array
        {
            return [TextInput::make('name')->required(), TextInput::make('serial_number')];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());
    app('translator')->addLines(['hata_resources.parts.fields.name' => 'Part name'], 'en');

    rmManager($manager::class, rmMachine())
        ->mountAction('create', placement: 'header')
        ->assertSee('Part name')
        ->assertSee('Serial Number')
        ->assertDontSee('content.fields');

    app('translator')->addLines(['hata_resources.rm-machines.relations.parts.fields.name' => 'Spare part'], 'en');

    rmManager($manager::class, rmMachine('Saw'))
        ->mountAction('create', placement: 'header')
        ->assertSee('Spare part')
        ->assertDontSee('Part name');
});

it('labels the pivot form and the attach select without a raw key', function () {
    app(Resources::class)->register(new TagResource);
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());

    rmManager(MachineTagsRelationManager::class, rmMachine())
        ->mountAction('attach', placement: 'header')
        ->assertSee('Note')
        ->assertDontSee('content.fields');

    app('translator')->addLines(['hata_resources.rm-machines.relations.tags.fields.note' => 'Why tagged'], 'en');

    rmManager(MachineTagsRelationManager::class, rmMachine('Saw'))
        ->mountAction('attach', placement: 'header')
        ->assertSee('Why tagged');
});
