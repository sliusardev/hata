<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Illuminate\Http\Request;

beforeEach(fn () => seedRolesAndPermissions());

afterEach(fn () => Hata::homeUsing(null));

it('leads a user without a panel to the address of the site', function () {
    $user = User::factory()->create();
    Hata::homeUsing(fn (HataUser $who, Request $request): string => "/kabinet?of={$who->id}");

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect("/kabinet?of={$user->id}");
});

it('keeps the Profile page when the site names none', function () {
    Hata::homeUsing(fn (): ?string => null);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertRedirect(route('account.profile'));
});

it('leads an admin to the admin whatever the site names', function () {
    Hata::homeUsing(fn (): string => '/kabinet');

    $this->actingAs(User::factory()->withRole('editor')->create())->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
});

it('goes back to the page the user was sent from', function () {
    Hata::homeUsing(fn (): string => '/kabinet');
    $user = User::factory()->create();

    $this->get(route('account.language'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('account.language'));
});
