<?php

use Hata\Channels\Deliver;
use Hata\Channels\Deliverer;
use Hata\Channels\Deliveries;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Inbox\RecordingChannel;
use Tests\Fixtures\Inbox\ToldCrate;
use Tests\Fixtures\Inbox\ToldMachine;

uses(RefreshDatabase::class);

beforeEach(function () {
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
});

/**
 * A record with one delivery through the fixture's channel.
 */
function toldMachine(): ToldMachine
{
    $machine = new ToldMachine;
    $machine->forceFill(['name' => 'Lathe'])->save();
    $channel = ChannelConnection::factory()->create(['type' => 'recording', 'settings' => ['room' => 'one']]);
    $deliveries = app(Deliveries::class);
    $deliveries->store($machine, $deliveries->rowsFor([$channel]));

    return $machine;
}

it('delivers a record that is not a form message', function () {
    $machine = toldMachine();
    $delivery = $machine->deliveries()->sole();

    expect($delivery->subject->is($machine))->toBeTrue()
        ->and(app(Deliverer::class)->deliver($delivery))->toBeTrue()
        ->and($delivery->refresh())->status->toBe(DeliveryStatus::Sent)->target->toBe('room one')
        ->and(RecordingChannel::$sent)->toBe([['number' => $machine->id, 'settings' => ['room' => 'one']]]);
});

it('queues its deliveries on the queue it is told', function () {
    Queue::fake();
    $machine = toldMachine();

    app(Deliveries::class)->dispatch($machine, 'orders');
    app(DeferredCallbackCollection::class)->invoke();

    Queue::assertPushedOn('orders', Deliver::class);
});

it('deletes the deliveries with their record, and the waiting job does nothing', function () {
    $machine = toldMachine();
    $id = $machine->deliveries()->sole()->id;

    $machine->delete();
    app()->call([new Deliver($id), 'handle']);

    expect(ChannelDelivery::query()->count())->toBe(0)->and(RecordingChannel::$sent)->toBe([]);
});

it('drops a delivery whose record went without its model', function () {
    $machine = toldMachine();
    ToldMachine::query()->toBase()->delete();

    expect(app(Deliverer::class)->due())->toBe(0)
        ->and(ChannelDelivery::query()->count())->toBe(0);
});

it('deletes the deliveries of a form deleted with its messages, and no others', function () {
    [$gone, $kept] = InboxForm::factory()->count(2)->create()->all();
    foreach ([$gone, $kept] as $form) {
        ChannelDelivery::factory()->for(InboxMessage::factory()->for($form, 'form')->create(), 'subject')->create();
    }

    $gone->delete();

    expect(ChannelDelivery::query()->sole()->subject->form->is($kept))->toBeTrue();
});

it('keeps the deliveries of a record in the trash, and sends them', function () {
    $crate = new ToldCrate;
    $crate->forceFill(['name' => 'Box', 'locale' => 'en'])->save();
    $deliveries = app(Deliveries::class);
    $deliveries->store($crate, $deliveries->rowsFor([ChannelConnection::factory()->create(['type' => 'recording'])]));

    $crate->delete();

    expect(app(Deliverer::class)->due())->toBe(1)->and($crate->deliveries()->count())->toBe(1);

    $crate->forceDelete();

    expect(ChannelDelivery::query()->count())->toBe(0);
});
