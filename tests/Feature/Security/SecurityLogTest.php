<?php

use App\Models\User;
use Hata\Models\SecurityEvent;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('keeps a thousand refusals of an hour in one row', function () {
    $this->travelTo('2026-12-28 10:15:00');

    foreach (range(1, 1000) as $i) {
        app(SecurityLog::class)->count(SecurityEventType::SignUpLimit, '203.0.113.7');
    }

    $this->travelTo('2026-12-28 10:59:59');
    app(SecurityLog::class)->count(SecurityEventType::SignUpLimit, '203.0.113.7');

    $event = SecurityEvent::query()->sole();
    expect($event->count)->toBe(1001)
        ->and($event->type)->toBe(SecurityEventType::SignUpLimit)
        ->and($event->ip)->toBe('203.0.113.7')
        ->and($event->hour?->toDateTimeString())->toBe('2026-12-28 10:00:00')
        ->and($event->last_at->toDateTimeString())->toBe('2026-12-28 10:59:59');
});

it('starts a row for another hour, address or kind', function () {
    $this->travelTo('2026-12-28 10:15:00');
    $log = app(SecurityLog::class);

    $log->count(SecurityEventType::Bot, '203.0.113.7');
    $log->count(SecurityEventType::Bot, '203.0.113.8');
    $log->count(SecurityEventType::ResetLimit, '203.0.113.7');
    $this->travelTo('2026-12-28 11:00:00');
    $log->count(SecurityEventType::Bot, '203.0.113.7');

    expect(SecurityEvent::query()->pluck('count')->all())->toBe([1, 1, 1, 1]);
});

it('counts what has no address in one row too', function () {
    $this->freezeTime();

    app(SecurityLog::class)->count(SecurityEventType::SignUpCeiling, null);
    app(SecurityLog::class)->count(SecurityEventType::SignUpCeiling, null);

    expect(SecurityEvent::query()->sole())->ip->toBe('')->count->toBe(2);
});

it('keeps an IPv6 visitor as the network, so changing addresses adds no rows', function () {
    $this->freezeTime();

    app(SecurityLog::class)->count(SecurityEventType::Bot, '2001:db8:1:1::1');
    app(SecurityLog::class)->count(SecurityEventType::Bot, '2001:db8:1:1:ffff::2');

    expect(SecurityEvent::query()->sole())->ip->toBe('2001:db8:1:1::/64')->count->toBe(2);
});

it('writes each thing an admin did as a row of its own', function () {
    $admin = User::factory()->create();
    $this->freezeTime();

    app(SecurityLog::class)->add(SecurityEventType::AddressBlocked, $admin, ['network' => '203.0.113.0/24']);
    app(SecurityLog::class)->add(SecurityEventType::AddressBlocked, null);

    [$first, $second] = SecurityEvent::query()->orderBy('id')->get()->all();
    expect($first)->user_id->toBe($admin->id)->hour->toBeNull()->count->toBe(1)->data->toBe(['network' => '203.0.113.0/24'])
        ->and($second)->user_id->toBeNull()->data->toBeNull();
});

it('costs nobody the page when the table cannot be written', function () {
    Event::fake([MessageLogged::class]);
    $default = config('database.default');
    config(['database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nowhere/secret.sqlite'], 'database.default' => 'broken']);

    app(SecurityLog::class)->count(SecurityEventType::Bot, '203.0.113.7');
    app(SecurityLog::class)->add(SecurityEventType::MailPaused, null);
    config(['database.default' => $default]);

    Event::assertDispatchedTimes(MessageLogged::class, 2);
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $log): bool => $log->level === 'warning' && ! str_contains($log->message.json_encode($log->context), 'secret'));
});

it('names every kind in both languages', function (SecurityEventType $type) {
    foreach (['en', 'uk'] as $locale) {
        app()->setLocale($locale);
        expect($type->label())->not->toStartWith('hata::');
    }
})->with(SecurityEventType::cases());

it('forgets events after thirty days', function () {
    $log = app(SecurityLog::class);
    $this->travel(-31)->days();
    $log->count(SecurityEventType::Bot, '203.0.113.7');
    $log->add(SecurityEventType::MailPaused, null);
    $this->travelBack();
    $this->travel(-29)->days();
    $log->count(SecurityEventType::Bot, '203.0.113.8');
    $this->travelBack();

    $this->artisan('hata:security-prune')->expectsOutputToContain('2')->assertSuccessful();

    expect(SecurityEvent::query()->pluck('ip')->all())->toBe(['203.0.113.8']);
});

it('prunes daily from Hata\'s schedule', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'hata:security-prune'));

    expect($event?->expression)->toBe('0 0 * * *');
});
