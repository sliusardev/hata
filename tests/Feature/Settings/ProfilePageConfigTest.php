<?php

use App\Models\User;
use Hata\HataServiceProvider;
use Hata\Livewire\Account\ProfilePage;
use Hata\Livewire\Account\SecurityPage;
use Hata\Pages\AccountCluster;
use Hata\Pages\Pages;
use Hata\Support\Permissions\PermissionRegistry;
use Livewire\Livewire;
use Tests\Fixtures\Account\SiteProfilePage;
use Tests\Fixtures\Resources\Tag;

/**
 * Registers the Profile page from `hata.account.profile_page` as the registry does at boot, in a registry of its own.
 */
function pagesFromConfig(): Pages
{
    $pages = (new Pages(app(PermissionRegistry::class)))->addOwnCluster(AccountCluster::class)->addOwn(HataServiceProvider::profilePageClass());
    app()->instance(Pages::class, $pages);

    return $pages;
}

test('Hata registers its own Profile page when the config names none', function () {
    config(['hata.account.profile_page' => null]);

    expect(HataServiceProvider::profilePageClass())->toBe(ProfilePage::class)
        ->and(pagesFromConfig()->find('profile')?->class)->toBe(ProfilePage::class);
});

test('a subclass named in the config adds a field that is drawn and saved, at the same route', function () {
    config(['hata.account.profile_page' => SiteProfilePage::class]);
    $entry = pagesFromConfig()->find('profile');
    $user = User::factory()->create(['name' => 'Old Name', 'gender' => 'male']);
    $this->actingAs($user);

    expect($entry?->class)->toBe(SiteProfilePage::class)
        ->and($entry?->route())->toBe('account.profile')
        ->and($entry?->permission)->toBeNull();

    $component = Livewire::test(SiteProfilePage::class)
        ->assertSet('data.gender', 'male')
        ->assertSet('data.name', 'Old Name');

    expect($component->html())->toContain('wire:model="data.gender"');

    $component->set('data.name', 'New Name')
        ->set('data.gender', 'other')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('New Name')
        ->and($user->fresh()->gender)->toBe('other');
});

test('a relationship field of a subclass saves its related records with the user', function () {
    config(['hata.account.profile_page' => SiteProfilePage::class]);
    pagesFromConfig();
    $tags = collect(['Red', 'Blue', 'Green'])->map(fn (string $name): Tag => Tag::query()->forceCreate(['name' => $name]));
    $user = User::factory()->create();
    $user->fixtureTags()->attach($tags[0]->id);
    $this->actingAs($user);

    $component = Livewire::test(SiteProfilePage::class)->assertSet('data.fixtureTags', [(string) $tags[0]->id]);

    expect($component->html())->toContain('Blue')->toContain('Green');

    $component->set('data.fixtureTags', [(string) $tags[1]->id, (string) $tags[2]->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->fixtureTags->pluck('name')->sort()->values()->all())->toBe(['Blue', 'Green']);
});

test('the profile address serves the subclass named in the config', function () {
    withBootConfig($this, ['hata.account.profile_page' => SiteProfilePage::class], function () {
        Tag::query()->forceCreate(['name' => 'Orange']);
        test()->actingAs(User::factory()->create(['gender' => 'female']));

        test()->get('/settings/profile')->assertOk()
            ->assertSee('wire:model="data.gender"', false)
            ->assertSee('Orange')
            ->assertSee('autocomplete="email"', false);
    });
});

test('a class in the config that is not the Profile page is refused, naming the key', function (mixed $class) {
    config(['hata.account.profile_page' => $class]);

    expect(fn () => HataServiceProvider::profilePageClass())
        ->toThrow(InvalidArgumentException::class, 'The config key [hata.account.profile_page] names [');
})->with([
    'another page' => [SecurityPage::class],
    'no class' => ['App\\Nothing'],
    'not a string' => [[ProfilePage::class]],
]);
