<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panels;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('sends an admin to the admin', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
});

it('sends a partner to the partner panel', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get(route('dashboard'))->assertRedirect(route('partners.dashboard'));
});

it('sends a user with no panel to their profile', function () {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.test']));

    $this->get(route('dashboard'))->assertRedirect(route('account.profile'));
});

it('sends a user allowed into both to the first in config order', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create(['email' => 'boss@partner.test']));

    $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));

    // the same user with the partner panel listed first (the routes stay registered; only the order changes)
    config(['hata.panels' => [PartnerPanelProvider::class, AdminPanelProvider::class]]);
    app()->forgetInstance(Panels::class);

    $this->get(route('dashboard'))->assertRedirect(route('partners.dashboard'));
});
