<?php

use Hata\Enums\MessageStatus;
use Hata\Inbox\Messages;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('deletes nothing while it is off', function () {
    InboxMessage::factory()->create(['created_at' => now()->subYears(5)]);

    $this->artisan('hata:forms-prune')->assertSuccessful();

    expect(InboxMessage::query()->count())->toBe(1);
});

it('deletes what is older, whatever its status, with its deliveries', function () {
    config(['hata.forms.prune' => true, 'hata.forms.retention_months' => 12]);
    foreach (MessageStatus::cases() as $status) {
        ChannelDelivery::factory()->for(InboxMessage::factory()->status($status)->create(['created_at' => now()->subMonths(13)]), 'subject')->create();
    }
    $kept = ChannelDelivery::factory()->for(InboxMessage::factory()->create(['created_at' => now()->subMonths(11)]), 'subject')->create();
    expect(app(Messages::class)->newCount())->toBe(2);

    $this->artisan('hata:forms-prune')->expectsOutputToContain('4')->assertSuccessful();

    expect(InboxMessage::query()->pluck('id')->all())->toBe([$kept->subject_id])
        ->and(ChannelDelivery::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(app(Messages::class)->newCount())->toBe(1);
});

it('goes in chunks to the end', function () {
    config(['hata.forms.prune' => true]);
    $form = InboxForm::factory()->create();
    $rows = array_map(fn (int $number): array => ['form_id' => $form->id, 'number' => $number, 'data' => '{}', 'status' => 'read', 'created_at' => now()->subYears(2)], range(1, 2001));
    foreach (array_chunk($rows, 500) as $chunk) {
        InboxMessage::query()->insert($chunk);
    }

    $this->artisan('hata:forms-prune')->assertSuccessful();

    expect(InboxMessage::query()->count())->toBe(0);
});

it('deletes nothing with months that make no sense', function (mixed $months) {
    config(['hata.forms.prune' => true, 'hata.forms.retention_months' => $months]);
    InboxMessage::factory()->create(['created_at' => now()->subYears(20)]);

    $this->artisan('hata:forms-prune')->assertFailed();

    expect(InboxMessage::query()->count())->toBe(1);
})->with([0, -1, null, 'soon', 121]);

it('runs daily from Hata\'s schedule', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'hata:forms-prune'));

    expect($event?->expression)->toBe('0 0 * * *');
});
