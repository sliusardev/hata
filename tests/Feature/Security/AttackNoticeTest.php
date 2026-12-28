<?php

use App\Models\User;
use Hata\Channels\ChannelMessage;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\SecurityEvent;
use Hata\Security\AttackNotice;
use Hata\Security\SecurityEventType;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\Inbox\RecordingChannel;

beforeEach(function () {
    seedRolesAndPermissions();
    config(['hata.security.resets_per_hour' => 1, 'hata.security.resets_per_visitor' => 0]);
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
    $this->travelTo('2026-12-28 10:50:00');
    $this->chief = User::factory()->withRole('super-admin')->create();
});

function floodResets(): TestResponse
{
    test()->post(route('password.email'), ['email' => 'nobody@example.com']);

    return test()->post(route('password.email'), ['email' => 'nobody@example.com']);
}

function noticeChannel(array $attributes = []): ChannelConnection
{
    $channel = ChannelConnection::factory()->create(['type' => 'recording', ...$attributes]);
    app(SiteSettings::class)->put(['security_notice_channels' => [(string) $channel->id]]);

    return $channel;
}

it('tells the bell of who manages security, once an hour', function () {
    $manager = User::factory()->withPermissions(['admin.access', 'security.manage'])->create();
    $viewer = User::factory()->withPermissions(['admin.access', 'security.view'])->create();

    floodResets()->assertStatus(429);
    floodResets();
    // another hour of the clock, the same hour of the attack
    $this->travel(20)->minutes();
    floodResets();

    expect($this->chief->notifications()->count())->toBe(1)->and($manager->notifications()->count())->toBe(1)->and($viewer->notifications()->count())->toBe(0);

    $notice = json_encode($manager->notifications()->first()->data, JSON_UNESCAPED_SLASHES);
    expect($notice)->toContain('/site-security/events?tab=busiest')->toContain('/site-security/state');

    $this->travel(45)->minutes();
    floodResets();
    expect($this->chief->notifications()->count())->toBe(2);
});

it('goes through the channels chosen, and only them', function () {
    $heard = [];
    RecordingChannel::$onSend = function (ChannelMessage $message) use (&$heard) {
        $heard[] = $message;

        return null;
    };
    ChannelConnection::factory()->create(['type' => 'recording']);
    $channel = noticeChannel();

    floodResets()->assertStatus(429);

    expect(ChannelDelivery::query()->sole()->channel_id)->toBe($channel->id)->and($heard)->toHaveCount(1)
        ->and($heard[0]->title)->toBe(__('hata::security.events.reset_ceiling'))->and($heard[0]->url)->toContain('/site-security/state');
});

it('does not cost the visitor anything when a channel fails', function () {
    RecordingChannel::$onSend = fn () => throw new RuntimeException('the secret token');
    noticeChannel();

    floodResets()->assertStatus(429)->assertSee(__('hata::security.refused.reset_ceiling'));

    expect(ChannelDelivery::query()->sole()->status)->toBe(DeliveryStatus::Pending);
});

it('does not cost the visitor anything when the bell or the deliveries are not there', function () {
    noticeChannel();
    Log::spy();
    User::addGlobalScope('broken', fn () => throw new RuntimeException('secret'));

    try {
        floodResets()->assertStatus(429);
    } finally {
        User::clearBootedModels();
    }

    Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $context): bool => ! str_contains(json_encode($context), 'secret'));
});

it('is gone with its event', function () {
    noticeChannel();
    floodResets();
    $this->travel(31)->days();
    $this->artisan('hata:security-prune')->assertSuccessful();

    expect(SecurityEvent::query()->count())->toBe(0)->and(ChannelDelivery::query()->count())->toBe(0);
});

it('is not sent by a visitor\'s own limit', function () {
    config(['hata.security.resets_per_hour' => 0, 'hata.security.resets_per_visitor' => 1]);
    floodResets()->assertStatus(429);

    expect($this->chief->notifications()->count())->toBe(0);
});

it('leads from too many sign-ups to the sign-ups', function () {
    app(AttackNotice::class)->send(SecurityEventType::SignUpCeiling);

    expect(json_encode($this->chief->notifications()->sole()->data, JSON_UNESCAPED_SLASHES))->toContain('/site-security/sign-ups')->not->toContain('/site-security/events');
});
