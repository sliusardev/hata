<?php

use App\Models\User;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create(['name' => 'Ada', 'email' => 'a-very-long-address-for-the-column@example.com']));
});

it('under a first column drawn by a view, keeps it at least 8rem wide and stops the other text columns at 14rem, never cutting badges', function () {
    $html = $this->get(route('admin.users.index'))->assertOk()->getContent();

    // the users' first column is an avatar and a name: the leftover width is its own
    expect($html)->toMatch('/<td[^>]*w-full max-w-0 min-w-32 truncate[^>]*>/')
        ->and($html)->toMatch('/<td[^>]*max-w-56 truncate 2xl:max-w-xs[^>]*>/')
        ->and($html)->toMatch('/<span\s+title="a-very-long-address-for-the-column@example.com"\s*>/')
        ->and($html)->not->toContain('data-cell-clamp');

    // the roles are badges: their cell is never capped
    preg_match_all('/<td[^>]*>(?:(?!<\/td>).)*Super admin(?:(?!<\/td>).)*<\/td>/s', $html, $roleCells);
    expect($roleCells[0])->not->toBeEmpty();
    foreach ($roleCells[0] as $cell) {
        expect(strstr($cell, '>', true))->not->toContain('max-w-56');
    }
});

it('keeps the header Save of a record and of a page busy while it saves, so a second click queues nothing', function () {
    expect($this->get(route('admin.users.create'))->assertOk()->getContent())
        ->toMatch('/<button[^>]*wire:loading\.attr="disabled"[^>]*wire:target="save"[^>]*data-test="save-record"/')
        ->and($this->get(route('admin.pages.site-settings'))->assertOk()->getContent())
        ->toMatch('/<button[^>]*wire:loading\.attr="disabled"[^>]*wire:target="save"[^>]*data-test="save-page"/');
});
