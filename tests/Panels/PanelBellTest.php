<?php

use App\Models\User;
use Hata\Panels\Panels;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => seedRolesAndPermissions());

it('gives the admin the bell with 30 s polling, and the partner panel none', function () {
    $admin = app(Panels::class)->get('admin');
    $partners = app(Panels::class)->get('partners');

    expect($admin->hasDatabaseNotifications())->toBeTrue()
        ->and($admin->getDatabaseNotificationsPollingInterval())->toBe('30s')
        ->and($partners->hasDatabaseNotifications())->toBeFalse()
        ->and($partners->getDatabaseNotificationsPollingInterval())->toBe('30s');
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

it('turns polling off with null, and the bell on for a panel that asks', function () {
    app(Panels::class)->get('partners')->databaseNotifications()->databaseNotificationsPolling(null);
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $html = $this->get('/partners')->assertOk()->getContent();

    expect($html)->toContain('data-test="hata-bell"')->not->toContain('wire:poll');
});
