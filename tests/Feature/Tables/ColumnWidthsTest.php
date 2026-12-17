<?php

use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create(['name' => 'Ada', 'email' => 'a-very-long-address-for-the-column@example.com']));
});

it('keeps the first column at least 8rem wide and stops the other text columns at 14rem, a long value whole in its tooltip', function () {
    $html = $this->get(route('admin.users.index'))->assertOk()->getContent();

    expect($html)->toMatch('/<td[^>]*w-full max-w-0 min-w-32 truncate[^>]*>/')
        ->and($html)->toMatch('/<td[^>]*max-w-56 truncate 2xl:max-w-xs[^>]*>/')
        ->and($html)->toMatch('/<span\s+title="a-very-long-address-for-the-column@example.com"\s*>/');
});

it('keeps the header Save of a record and of a page busy while it saves, so a second click queues nothing', function () {
    expect($this->get(route('admin.users.create'))->assertOk()->getContent())
        ->toMatch('/<button[^>]*wire:loading\.attr="disabled"[^>]*wire:target="save"[^>]*data-test="save-record"/')
        ->and($this->get(route('admin.pages.site-settings'))->assertOk()->getContent())
        ->toMatch('/<button[^>]*wire:loading\.attr="disabled"[^>]*wire:target="save"[^>]*data-test="save-page"/');
});
