<?php

use Hata\Resources\Resources;
use Tests\Fixtures\Resources\Part;
use Tests\Fixtures\Resources\PartResource;
use Tests\Fixtures\Resources\RelationManagers\PartsRelationManager;

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new PartResource);
    rmMachines([PartsRelationManager::class]);
});

it('gives a related model with a trash its all and trash tabs, restore and delete for good there', function () {
    rmUser(rmAll());
    $drill = rmMachine();
    $bolt = rmPart('Bolt', $drill);
    $nut = rmPart('Nut', $drill);
    $old = rmPart('Old', $drill);
    $gone = rmPart('Gone', rmMachine('Saw'));
    $old->delete();
    $nut->delete();
    $gone->delete();

    $manager = rmManager(PartsRelationManager::class, $drill)
        ->assertSeeHtml('data-test="tab-trash"')
        ->assertSee('Bolt')
        ->assertDontSee('Old');

    expect(array_keys($manager->instance()->tabs()))->toBe(['all', 'trash']);

    $manager->set('activeTab', 'trash')->assertSee('Old')->assertSee('Nut')->assertDontSee('Bolt')->assertDontSee('Gone');

    expect(rmActions($manager))->toBe(['header' => [], 'record' => ['restore', 'force-delete'], 'bulk' => ['restore', 'force-delete']]);

    $manager->call('runRowAction', 'restore', $old->id)
        ->call('runRowAction', 'force-delete', $nut->id)
        // a trashed part of another machine is not in this trash
        ->call('runRowAction', 'restore', $gone->id);

    expect(Part::query()->find($old->id))->not->toBeNull()
        ->and(Part::withTrashed()->find($nut->id))->toBeNull()
        ->and(Part::query()->find($gone->id))->toBeNull()
        ->and(Part::query()->find($bolt->id))->not->toBeNull();
});

it('restores with edit on the related, and deletes for good with delete', function () {
    rmUser(array_values(array_diff(rmAll(), ['parts.edit'])));
    $drill = rmMachine();
    $old = rmPart('Old', $drill);
    $old->delete();
    $trashed = Part::withTrashed()->findOrFail($old->id);

    expect(rmActions(rmManager(PartsRelationManager::class, $drill)->set('activeTab', 'trash'), $trashed)['record'])->toBe(['force-delete']);

    rmUser(array_values(array_diff(rmAll(), ['parts.delete'])));

    expect(rmActions(rmManager(PartsRelationManager::class, $drill)->set('activeTab', 'trash'), $trashed)['record'])->toBe(['restore']);
});
