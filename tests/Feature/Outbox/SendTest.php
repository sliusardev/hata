<?php

use Acme\Reviews\Outgoing\NewTeamReview;
use Acme\Reviews\Outgoing\ThanksCustomer;
use Hata\Channels\ChannelMail;
use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Outbox\OutgoingEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Inbox\RecordingChannel;
use Tests\Fixtures\Outbox\AgainTeamReview;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(function () {
    bootOutbox();
    Mail::fake();
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
});

/**
 * The message as a channel Hata does not know gets it.
 */
function heard(): ?ChannelMessage
{
    $heard = null;
    RecordingChannel::$onSend = function (ChannelMessage $message) use (&$heard) {
        $heard = $message;

        return null;
    };
    deliverDue();

    return $heard;
}

it('sends a team message to each ticked channel, the letter by mail and the short text elsewhere', function () {
    $mail = ChannelConnection::factory()->create();
    $other = ChannelConnection::factory()->create(['type' => 'recording']);
    ChannelConnection::factory()->create(['type' => 'recording', 'is_active' => false]);
    outgoingSetting(channels: ChannelConnection::all()->all());
    $review = review();

    Hata::outbox()->send(NewTeamReview::class, $review);

    expect(ChannelDelivery::query()->orderBy('channel_id')->pluck('channel_id')->all())->toBe([$mail->id, $other->id])
        ->and(ChannelDelivery::query()->pluck('outgoing')->unique()->all())->toBe(['reviews.new-team']);

    $message = heard();

    expect($message->text())->toBe("Olena: 5 of 5\n\n".__('hata::outbox.open').": {$message->url}")
        ->and($message->text(50))->toStartWith('Olena')->toContain('…')->toEndWith($message->url)
        ->and($message->event)->toBe('reviews.new-team')
        ->and($message->payload)->toBe(['review' => $review->id, 'message' => ['number' => $review->id]]);
    Mail::assertSent(LetterMail::class, fn (LetterMail $sent): bool => $sent->hasTo('owner@example.com') && $sent->letter->subject === 'New review from Olena');
    Mail::assertNotSent(ChannelMail::class);
});

it('keeps nothing for a team message without a channel', function () {
    Hata::outbox()->send(NewTeamReview::class, review());

    expect(ChannelDelivery::query()->count())->toBe(0);
});

it('sends nothing to a customer until it is switched on', function () {
    config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'hata.content.default_locale' => 'en']);
    $review = review(['locale' => 'uk']);

    Hata::outbox()->send(ThanksCustomer::class, $review);
    expect(ChannelDelivery::query()->count())->toBe(0);

    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);
    Hata::outbox()->send(ThanksCustomer::class, $review);
    deliverDue();

    expect(ChannelDelivery::query()->sole())->status->toBe(DeliveryStatus::Sent)->type->toBe('email')->channel_id->toBeNull()->target->toBe('olena@example.com');
    Mail::assertSent(LetterMail::class, fn (LetterMail $sent): bool => $sent->hasTo('olena@example.com')
        && str_contains($sent->letter->html, __('acme-reviews::outgoing.customer.intro', locale: 'uk')));
});

it('sends nothing to a customer without a valid address', function (?string $address) {
    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);

    Hata::outbox()->send(ThanksCustomer::class, review(['email' => $address]));

    expect(ChannelDelivery::query()->count())->toBe(0);
})->with([null, 'olena', 'a@b@c.com']);

it('writes to the address the record has at the attempt, or ends the delivery', function () {
    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);
    [$moved, $gone] = [review(), review()];
    Hata::outbox()->send(ThanksCustomer::class, $moved);
    Hata::outbox()->send(ThanksCustomer::class, $gone);
    $moved->update(['email' => 'new@example.com']);
    $gone->update(['email' => null]);

    deliverDue();

    Mail::assertSent(LetterMail::class, fn (LetterMail $sent): bool => $sent->hasTo('new@example.com'));
    expect($moved->deliveries()->sole()->target)->toBe('new@example.com')
        ->and($gone->deliveries()->sole())->status->toBe(DeliveryStatus::Failed)->error->toBe('hata::inbox.errors.no_recipient');
});

it('waits for the commit, and nothing goes after a rollback', function () {
    outgoingSetting(channels: [ChannelConnection::factory()->create()]);

    DB::transaction(function () {
        Hata::outbox()->send(NewTeamReview::class, review());
        expect(ChannelDelivery::query()->count())->toBe(0);
    });
    expect(ChannelDelivery::query()->count())->toBe(1);

    rescue(fn () => DB::transaction(function () {
        Hata::outbox()->send(NewTeamReview::class, review());

        throw new RuntimeException('no');
    }), report: false);
    expect(ChannelDelivery::query()->count())->toBe(1);
});

it('does not fail the caller', function () {
    outgoingSetting(channels: [ChannelConnection::factory()->create()]);
    $review = review();
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'outgoing_messages')) {
            throw new RuntimeException('broken');
        }
    });

    Hata::outbox()->send(NewTeamReview::class, $review);

    expect(ChannelDelivery::query()->count())->toBe(0);
});

it('sends the corrected record again', function () {
    outgoingSetting(channels: [ChannelConnection::factory()->create()]);
    $review = review(['author' => 'Olna']);
    Hata::outbox()->send(NewTeamReview::class, $review);
    $delivery = ChannelDelivery::query()->sole();
    $delivery->update(['status' => DeliveryStatus::Failed, 'next_attempt_at' => null, 'error' => 'x']);
    $review->update(['author' => 'Olena']);

    app(Deliverer::class)->again($delivery);

    Mail::assertSent(LetterMail::class, fn (LetterMail $sent): bool => $sent->letter->subject === 'New review from Olena');
});

it('ends a waiting delivery whose message is off or gone', function (Closure $change, string $error) {
    outgoingSetting(channels: [ChannelConnection::factory()->create()]);
    Hata::outbox()->send(NewTeamReview::class, review());

    $change();
    deliverDue();

    expect(ChannelDelivery::query()->sole())->status->toBe(DeliveryStatus::Failed)->next_attempt_at->toBeNull()->error->toBe($error);
    Mail::assertNothingSent();
})->with([
    'off' => [fn () => outgoingSetting(attributes: ['is_active' => false]), 'hata::inbox.errors.outgoing_off'],
    'gone' => [fn () => Hata::outbox()->remove('reviews.new-team'), 'hata::inbox.errors.outgoing_unknown'],
]);

it('says a message is gone even when its record\'s model went with its package', function () {
    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);
    Queue::fake();
    Hata::outbox()->send(ThanksCustomer::class, review());
    Hata::outbox()->remove('reviews.thanks-customer');
    ChannelDelivery::query()->update(['subject_type' => 'acme_gone']);

    deliverDue();

    expect(ChannelDelivery::query()->sole())->status->toBe(DeliveryStatus::Failed)->error->toContain('outgoing_unknown');
});

it('puts a message\'s notice before its subject and short text', function () {
    Hata::outbox()->add(new OutgoingEntry('reviews.new-team', AgainTeamReview::class));

    $message = composed('reviews.new-team');

    expect($message->title)->toBe('Again: New review from Olena')
        ->and($message->text())->toStartWith('Again: Olena')
        ->and($message->letter?->subject)->toBe('Again: New review from Olena');
});
