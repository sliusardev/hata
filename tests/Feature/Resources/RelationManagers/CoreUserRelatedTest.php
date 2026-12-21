<?php

use App\Models\User;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Tag;
use Tests\Fixtures\Resources\TagResource;

/**
 * A manager whose related resource is Hata's core `UserResource`: a tag's users (`Tag::users()`, a `belongsToMany`).
 */
beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new UserTagsResource);
});

it('offers the users to attach as the select\'s options and attaches the chosen one', function () {
    $admin = User::factory()->withPermissions(['admin.access', 'user-tags.view', 'user-tags.edit', 'users.view', 'users.edit'])->create(['name' => 'Admin']);
    $this->actingAs($admin);
    $ann = User::factory()->create(['name' => 'Ann']);
    User::factory()->create(['name' => 'Bob']);
    $tag = new Tag;
    $tag->forceFill(['name' => 'Heavy'])->save();

    $manager = Livewire::test(TagUsersRelationManager::class, ['ownerResource' => 'user-tags', 'ownerKey' => $tag->id])
        ->mountAction('attach', placement: 'header')
        ->assertActionMounted('attach');

    // a few choices are the select's own options, in the page: no search call needed to see them
    $manager->assertSeeHtml('value="'.$ann->id.'"')->assertSee('Bob');

    expect(array_values($manager->instance()->linkableOptions('')))->toBe(['Admin', 'Ann', 'Bob'])
        ->and(array_values($manager->instance()->linkableOptions('an')))->toBe(['Ann']);

    $manager->set('data.recordId', (string) $ann->id)->callMountedAction()->assertHasNoErrors();

    expect($tag->users()->pluck('name')->all())->toBe(['Ann']);
});

it('names the tab by the line under the relation before the related resource\'s plural', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'user-tags.view', 'user-tags.edit', 'users.view'])->create());
    $tag = new Tag;
    $tag->forceFill(['name' => 'Heavy'])->save();
    $title = fn (): string => Livewire::test(TagUsersRelationManager::class, ['ownerResource' => 'user-tags', 'ownerKey' => $tag->id])->instance()->getTitle();

    expect($title())->toBe(app(Resources::class)->get('users')->pluralModelLabel());

    app('translator')->addLines(['hata_resources.user-tags.relations.users.label' => 'Managers'], 'en');

    expect($title())->toBe('Managers');
});

class UserTagsResource extends TagResource
{
    public function key(): string
    {
        return 'user-tags';
    }

    public function getRelations(): array
    {
        return [TagUsersRelationManager::class];
    }
}

class TagUsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $recordTitleAttribute = 'name';
}
