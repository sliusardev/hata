<?php

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Collection;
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

    expect(rmActions($manager))->toBe(['header' => [], 'record' => ['restore', 'forceDelete'], 'bulk' => ['restore', 'forceDelete']]);

    $manager->callAction('restore', record: $old->id)
        ->callAction('forceDelete', record: $nut->id)
        // a trashed part of another machine is not in this trash
        ->callAction('restore', record: $gone->id);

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

    expect(rmActions(rmManager(PartsRelationManager::class, $drill)->set('activeTab', 'trash'), $trashed)['record'])->toBe(['forceDelete']);

    rmUser(array_values(array_diff(rmAll(), ['parts.delete'])));

    expect(rmActions(rmManager(PartsRelationManager::class, $drill)->set('activeTab', 'trash'), $trashed)['record'])->toBe(['restore']);
});

it('restores and deletes for good the selected records of its trash, never one of another parent', function () {
    rmUser(rmAll());
    $drill = rmMachine();
    $old = rmPart('Old', $drill);
    $nut = rmPart('Nut', $drill);
    $bolt = rmPart('Bolt', $drill);
    $gone = rmPart('Gone', rmMachine('Saw'));
    collect([$old, $nut, $bolt, $gone])->each->delete();

    rmManager(PartsRelationManager::class, $drill)
        ->set('activeTab', 'trash')
        ->set('selected', [(string) $old->id, (string) $nut->id, (string) $gone->id])
        ->callAction('restore', placement: 'bulk')
        ->set('selected', [(string) $bolt->id, (string) $gone->id])
        ->callAction('forceDelete', placement: 'bulk');

    expect(Part::query()->pluck('name')->sort()->values()->all())->toBe(['Nut', 'Old'])
        ->and(Part::withTrashed()->find($bolt->id))->toBeNull()
        // the other machine's part stays in the trash
        ->and(Part::onlyTrashed()->find($gone->id))->not->toBeNull();
});

it('draws the header actions at the right end of the table\'s toolbar row, the tab row holding only the tabs', function () {
    rmUser(rmAll());

    $html = rmManager(PartsRelationManager::class, rmMachine())->html();
    $toolbar = strpos($html, 'data-test="list-toolbar-actions"');
    $actions = strpos($html, 'data-test="relation-header-actions"');
    $tabs = strpos($html, 'data-test="tab-trash"');

    expect($toolbar)->toBeInt()
        ->and($actions)->toBeGreaterThan($toolbar)
        ->and($tabs)->toBeLessThan($toolbar)
        ->and(substr_count($html, 'data-test="relation-action-create"'))->toBe(1);
});

it('draws the toolbar row for the header actions alone when the manager has no search and no filters', function () {
    // parts keep no search index and the manager declares no filter
    rmUser(rmAll());

    rmManager(PartsRelationManager::class, rmMachine())
        ->assertDontSeeHtml('data-test="list-search"')
        ->assertDontSeeHtml('data-test="list-filter-')
        ->assertSeeHtml('data-test="list-toolbar-actions"')
        ->assertSeeHtml('data-test="relation-action-create"');
});

it('counts only the records it restores or deletes for good, on a manager without a related resource', function () {
    $manager = new class extends PartsRelationManager
    {
        public function relatedResource(): ?Resource
        {
            return null;
        }
    };
    $user = rmUser(rmAll());
    $drill = rmMachine();
    $old = rmPart('Old', $drill);
    $live = rmPart('Live', $drill);
    $old->delete();
    $instance = rmManager(PartsRelationManager::class, $drill)->instance();
    $other = new $manager;
    $other->ownerResource = $instance->ownerResource;
    $other->ownerKey = $instance->ownerKey;
    $context = (fn () => $this->listContext())->call($instance);

    $trashed = Part::withTrashed()->findOrFail($old->id);

    expect($other->forceDeleteRecords(new Collection([$trashed, $live]), $user, $context))->toBe('1 record deleted.')
        ->and(Part::query()->find($live->id))->not->toBeNull()
        ->and($other->restoreRecords(new Collection([$live]), $user, $context))->toBe('0 records restored.');
});
