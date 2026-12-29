<?php

use Acme\Reviews\Outgoing\NewTeamReview;
use Acme\Reviews\Outgoing\ThanksCustomer;
use Hata\Hata;
use Hata\Models\OutgoingSetting;
use Hata\Outbox\OutgoingEntry;
use Tests\Fixtures\Outbox\PaymentReminder;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(fn () => bootOutbox());

it('gives a registered message by its key, and none for an unknown one', function () {
    expect(Hata::outbox()->message('reviews.new-team'))->toBeInstanceOf(NewTeamReview::class)
        ->and(Hata::outbox()->message('reviews.gone'))->toBeNull();
});

it('takes the default layout from code until the admin picks one', function () {
    siteLayout('reviews.new-team', 'compact', '<p>compact</p>');
    siteLayout('reviews.new-team', 'wide', '<p>wide</p>');
    Hata::outbox()->modify('reviews.new-team', fn (OutgoingEntry $entry) => $entry->with(defaultLayout: 'compact'));

    expect(composed('reviews.new-team')->letter->html)->toContain('compact');

    outgoingSetting(attributes: ['layout' => 'wide']);

    expect(composed('reviews.new-team')->letter->html)->toContain('wide');
});

it('is on for a team message and off for a customer\'s until the admin says', function () {
    expect(OutgoingSetting::for(NewTeamReview::key())->is_active)->toBeTrue()
        ->and(OutgoingSetting::for(ThanksCustomer::key())->is_active)->toBeFalse()
        ->and(OutgoingSetting::query()->count())->toBe(0);
});

it('switches a customer\'s message on at the start when it says so, and leaves a stored switch alone', function () {
    Hata::outbox()->add(PaymentReminder::class);

    expect(OutgoingSetting::for(PaymentReminder::key())->is_active)->toBeTrue();

    OutgoingSetting::sync();

    expect(OutgoingSetting::for(PaymentReminder::key())->is_active)->toBeTrue()
        ->and(OutgoingSetting::for(ThanksCustomer::key())->is_active)->toBeFalse();

    OutgoingSetting::query()->where('key', PaymentReminder::key())->update(['is_active' => false]);
    OutgoingSetting::sync();

    expect(OutgoingSetting::for(PaymentReminder::key())->is_active)->toBeFalse();
});
