<?php

use App\Models\User;
use Hata\Panels\Panels;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => seedRolesAndPermissions());

it('gives the admin the bell without polling, and the partner panel none', function () {
    $admin = app(Panels::class)->get('admin');
    $partners = app(Panels::class)->get('partners');

    expect($admin->hasDatabaseNotifications())->toBeTrue()
        ->and($admin->getDatabaseNotificationsPollingInterval())->toBeNull()
        ->and($partners->hasDatabaseNotifications())->toBeFalse()
        ->and($partners->getDatabaseNotificationsPollingInterval())->toBeNull();
});

it('costs a panel without the bell nothing: no query, no component, no polling', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (preg_match('/\bnotifications\b/', $query->sql) === 1) {
            $queries[] = $query->sql;
        }
    });

    $html = $this->get('/partners')->assertOk()->getContent();

    expect($queries)->toBe([])
        ->and($html)->not->toContain('data-test="hata-bell"')
        ->not->toContain('wire:poll')
        ->not->toContain('database-notifications');
});

it('draws the bell without polling by default, for a panel that asks', function () {
    app(Panels::class)->get('partners')->databaseNotifications();
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $html = $this->get('/partners')->assertOk()->getContent();

    expect($html)->toContain('data-test="hata-bell"')->not->toContain('wire:poll');
});

it('polls when a panel opts in, and stops again with null', function () {
    $partners = app(Panels::class)->get('partners')->databaseNotifications()->databaseNotificationsPolling();
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    expect($partners->getDatabaseNotificationsPollingInterval())->toBe('30s')
        ->and($this->get('/partners')->assertOk()->getContent())->toContain('wire:poll.30s');

    $partners->databaseNotificationsPolling(null);

    expect($this->get('/partners')->assertOk()->getContent())->not->toContain('wire:poll');
});
