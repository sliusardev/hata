<?php

use Hata\Channels\ChannelEntry;
use Hata\Channels\Deliver;
use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Channels\EmailChannel;
use Hata\Channels\Receipt;
use Hata\Channels\WebhookChannel;
use Hata\Enums\DeliveryStatus;
use Hata\Enums\MessageStatus;
use Hata\Hata;
use Hata\Inbox\Messages;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Inbox\RecordingChannel;

uses(RefreshDatabase::class);

beforeEach(function () {
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
});

/**
 * A form with one channel of the fixture's type.
 */
function recordingForm(array $channel = []): InboxForm
{
    $form = InboxForm::factory()->create(['name' => 'Contact']);
    ChannelConnection::factory()->usedBy($form)->create(['type' => 'recording', 'settings' => ['room' => 'one'], ...$channel]);

    return $form;
}

/**
 * A delivery that waits, of a message of its own.
 */
function waitingDelivery(array $state = [], array $channel = []): ChannelDelivery
{
    $form = recordingForm($channel);

    return ChannelDelivery::factory()->create([
        'subject_id' => InboxMessage::factory()->for($form, 'form'),
        'channel_id' => $form->channels()->sole()->id,
        'type' => 'recording',
        ...$state,
    ]);
}

function failSending(string $message = 'the secret text'): void
{
    RecordingChannel::$onSend = fn () => throw new RuntimeException($message);
}

describe('receiving', function () {
    it('keeps the message when a channel is deleted while it is being stored', function () {
        Queue::fake();
        $form = recordingForm();
        $email = ChannelConnection::factory()->usedBy($form)->create(['settings' => ['recipients' => ['a@example.com']]]);
        RecordingChannel::$onTarget = function (): string {
            ChannelConnection::query()->where('type', 'recording')->delete();

            return 'gone';
        };

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk()->assertJson(['number' => 1]);

        expect(InboxMessage::query()->sole()->deliveries()->pluck('channel_id')->all())->toBe([$email->id]);
        Queue::assertPushed(Deliver::class, 1);
    });

    it('costs five queries and one insert before the answer, whatever the number of channels', function () {
        // a site reads them as it boots
        app(SiteSettings::class)->stored();
        Queue::fake();
        $form = recordingForm();
        ChannelConnection::factory()->count(4)->usedBy($form)->create();
        $queries = [];
        $answered = false;
        Event::listen(RequestHandled::class, function () use (&$answered): void {
            $answered = true;
        });
        DB::listen(function ($query) use (&$queries, &$answered): void {
            if (! $answered) {
                $queries[] = $query->sql;
            }
        });

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect($queries)->toHaveCount(6)->and(ChannelDelivery::query()->count())->toBe(5);
    });

    it('stores the message without deliveries when the channels keep changing', function () {
        Queue::fake();
        $form = recordingForm();
        RecordingChannel::$onTarget = function () use ($form): string {
            $form->channels()->delete();
            ChannelConnection::factory()->usedBy($form)->create(['type' => 'recording']);

            return 'gone';
        };

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect(InboxMessage::query()->count())->toBe(1)->and(ChannelDelivery::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('releases a message from spam when a channel is deleted meanwhile', function () {
        Queue::fake();
        $form = recordingForm();
        $message = InboxMessage::factory()->for($form, 'form')->create(['status' => MessageStatus::Spam]);
        RecordingChannel::$onTarget = function () use ($form): string {
            $form->channels()->delete();

            return 'gone';
        };

        expect(app(Messages::class)->release($message))->toBeTrue()
            ->and($message->refresh()->status)->toBe(MessageStatus::New)
            ->and(ChannelDelivery::query()->count())->toBe(0);
    });

    it('makes one pending delivery for each active channel', function () {
        Queue::fake();
        $this->freezeSecond();
        config(['hata.forms.queue' => 'forms']);
        $form = recordingForm();
        ChannelConnection::factory()->usedBy($form)->create(['settings' => ['recipients' => ['a@example.com', 'b@example.com']]]);
        ChannelConnection::factory()->usedBy($form)->create(['is_active' => false]);
        ChannelConnection::factory()->create();

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        $deliveries = ChannelDelivery::query()->orderBy('id')->get();

        expect($deliveries->pluck('target')->all())->toBe(['room one', 'a@example.com, b@example.com'])
            ->and($deliveries->pluck('type')->all())->toBe(['recording', 'email'])
            ->and($deliveries[0]->status)->toBe(DeliveryStatus::Pending)
            ->and($deliveries[0]->attempts)->toBe(0)
            ->and($deliveries[0]->next_attempt_at->equalTo(now()))->toBeTrue()
            ->and($deliveries[0]->created_at)->not->toBeNull()
            ->and($deliveries[0]->subject_id)->toBe(InboxMessage::query()->sole()->id);
        Queue::assertPushedOn('forms', Deliver::class, fn (Deliver $job): bool => $job->deliveryId === $deliveries[0]->id);
        Queue::assertPushed(Deliver::class, 2);
    });

    it('makes none for a caught bot, and answers it the same', function () {
        Queue::fake();
        $form = recordingForm();

        $this->postJson("/f/{$form->code}", ['name' => 'a', '_gotcha' => 'x'])->assertOk()->assertExactJson(['ok' => true, 'number' => 1]);

        expect(ChannelDelivery::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('keeps the message when a channel cannot name its target', function (Closure $break) {
        Queue::fake();
        $form = recordingForm();
        ChannelConnection::factory()->usedBy($form)->create();
        $break($form->channels()->orderBy('id')->first());

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect(InboxMessage::query()->count())->toBe(1)
            ->and(ChannelDelivery::query()->orderBy('id')->pluck('target')->all())->toBe([null, 'owner@example.com']);
    })->with([
        'it throws' => [fn () => RecordingChannel::$onTarget = fn () => throw new RuntimeException('no')],
        'its settings are unreadable' => [fn (ChannelConnection $channel) => DB::table('channel_connections')->where('id', $channel->id)->update(['settings' => 'x'])],
        'its plugin is gone' => [fn () => Hata::channels()->remove('recording')],
    ]);

    it('cuts a long target', function () {
        Queue::fake();
        RecordingChannel::$onTarget = fn (): string => "\xff".str_repeat('ї', 600);

        $this->postJson('/f/'.recordingForm()->code, ['name' => 'a'])->assertOk();

        expect(ChannelDelivery::query()->sole()->target)->toBe('?'.str_repeat('ї', 499));
    });

    it('sends nothing before the answer when the queue is sync', function () {
        $before = null;
        Event::listen(function (RequestHandled $event) use (&$before): void {
            $before = [count(RecordingChannel::$sent), ChannelDelivery::query()->sole()->status];
        });

        $this->postJson('/f/'.recordingForm()->code, ['name' => 'a'])->assertOk();

        expect($before)->toBe([0, DeliveryStatus::Pending])
            ->and(RecordingChannel::$sent)->toBe([['number' => 1, 'settings' => ['room' => 'one']]])
            ->and(ChannelDelivery::query()->sole()->status)->toBe(DeliveryStatus::Sent);
    });

    it('answers a success when the queue is down, and the command sends later', function () {
        config(['queue.default' => 'broken', 'queue.connections.broken' => ['driver' => 'no-such-driver']]);
        $form = recordingForm();

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk()->assertExactJson(['ok' => true, 'number' => 1]);

        expect(ChannelDelivery::query()->sole())->status->toBe(DeliveryStatus::Pending)->attempts->toBe(0);

        $this->artisan('hata:deliver')->assertSuccessful();

        expect(RecordingChannel::$sent)->toHaveCount(1);
    });

    it('costs five queries and one insert of the deliveries', function () {
        // a site reads them as it boots
        app(SiteSettings::class)->stored();
        Queue::fake();
        $form = recordingForm();
        ChannelConnection::factory()->count(3)->usedBy($form)->create();
        $count = null;
        Event::listen(function (RequestHandled $event) use (&$count): void {
            $count = count(DB::getQueryLog());
        });
        DB::enableQueryLog();

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect($count)->toBeLessThanOrEqual(6)->and(ChannelDelivery::query()->count())->toBe(4);
    });
});

describe('delivering', function () {
    it('records what was sent', function () {
        $this->freezeSecond();
        RecordingChannel::$onSend = fn (): Receipt => new Receipt(202);
        $delivery = waitingDelivery();

        expect(app(Deliverer::class)->deliver($delivery))->toBeTrue()
            ->and($delivery->status)->toBe(DeliveryStatus::Sent)
            ->and($delivery->fresh())
            ->status->toBe(DeliveryStatus::Sent)
            ->attempts->toBe(1)
            ->response_code->toBe(202)
            ->error->toBeNull()
            ->next_attempt_at->toBeNull()
            ->and($delivery->fresh()->sent_at->equalTo(now()))->toBeTrue();
    });

    it('tries again after 1, 5, 30, 120 and 720 minutes, then gives up', function () {
        $this->freezeSecond();
        failSending();
        $delivery = waitingDelivery();

        foreach ([1, 5, 30, 120, 720] as $i => $minutes) {
            expect(app(Deliverer::class)->deliver($delivery->refresh()))->toBeFalse()
                ->and($delivery->fresh())->status->toBe(DeliveryStatus::Pending)->attempts->toBe($i + 1)
                ->and($delivery->fresh()->next_attempt_at->equalTo(now()->addMinutes($minutes)))->toBeTrue();

            $this->travel($minutes * 60 - 1)->seconds();
            expect(app(Deliverer::class)->due())->toBe(0)->and($delivery->fresh()->attempts)->toBe($i + 1);
            $this->travel(1)->seconds();
        }

        app(Deliverer::class)->deliver($delivery->refresh());

        expect($delivery->fresh())->status->toBe(DeliveryStatus::Failed)->attempts->toBe(6)->next_attempt_at->toBeNull()
            ->and(InboxMessage::query()->count())->toBe(1);
    });

    it('keeps the text of a failure out of the row and the log', function () {
        $logged = [];
        Event::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
        failSending('token T0PSECRET of the visitor');
        $delivery = waitingDelivery();

        app(Deliverer::class)->deliver($delivery);

        expect($delivery->fresh()->errorText())->toBe(__('hata::inbox.errors.unexpected'))
            ->and($logged)->toHaveCount(1)
            ->and($logged[0])->toContain('RuntimeException')->not->toContain('T0PSECRET');
    });

    it('shows the reason a channel gives, with its code, and does not retry a final one', function () {
        RecordingChannel::$onSend = fn () => throw new DeliveryFailed(str_repeat('ї', 600), 403, final: true);
        $delivery = waitingDelivery();

        app(Deliverer::class)->deliver($delivery);

        expect($delivery->fresh())->status->toBe(DeliveryStatus::Failed)->attempts->toBe(1)->response_code->toBe(403)
            ->error->toBe(str_repeat('ї', 500))->next_attempt_at->toBeNull();
    });

    it('sends once when two ask at once', function () {
        $delivery = waitingDelivery();
        $same = $delivery->fresh();
        RecordingChannel::$onSend = function () use ($delivery): null {
            // while the first is sending: a stale copy, a fresh one, and the command
            expect(app(Deliverer::class)->deliver($delivery->fresh()))->toBeFalse()
                ->and(app(Deliverer::class)->due())->toBe(0);

            return null;
        };

        app(Deliverer::class)->deliver($delivery);
        app(Deliverer::class)->deliver($same);

        expect(RecordingChannel::$sent)->toHaveCount(1)->and($delivery->fresh()->attempts)->toBe(1);
    });

    it('ends when the channel can no longer send', function (Closure $break, string $reason) {
        $delivery = waitingDelivery();
        $break($delivery);

        expect(app(Deliverer::class)->due())->toBe(0)
            ->and($delivery->fresh())->status->toBe(DeliveryStatus::Failed)->next_attempt_at->toBeNull()
            ->and($delivery->fresh()->errorText())->toBe(__("hata::inbox.errors.{$reason}"))
            ->and(RecordingChannel::$sent)->toBe([]);
    })->with([
        'switched off' => [fn (ChannelDelivery $delivery) => $delivery->channel->update(['is_active' => false]), 'channel_off'],
        'deleted' => [fn (ChannelDelivery $delivery) => $delivery->channel->delete(), 'channel_deleted'],
        'its plugin is gone' => [fn () => Hata::channels()->remove('recording'), 'channel_unknown'],
        'its settings are unreadable' => [fn (ChannelDelivery $delivery) => DB::table('channel_connections')->where('id', $delivery->channel_id)->update(['settings' => 'x']), 'settings_unreadable'],
    ]);
});

describe('the command', function () {
    it('takes what a killed process left, when its claim is over', function () {
        $delivery = waitingDelivery(['attempts' => 1, 'next_attempt_at' => now()->addMinutes(2)]);

        expect(app(Deliverer::class)->due())->toBe(0);
        $this->travel(121)->seconds();
        expect(app(Deliverer::class)->due())->toBe(1)
            ->and($delivery->fresh())->status->toBe(DeliveryStatus::Sent)->attempts->toBe(2);
    });

    it('ends one killed during its last attempt, without a seventh', function () {
        $delivery = waitingDelivery(['attempts' => 6, 'next_attempt_at' => now()->subMinute()]);

        expect(app(Deliverer::class)->due())->toBe(0)
            ->and($delivery->fresh())->status->toBe(DeliveryStatus::Failed)->attempts->toBe(6)->next_attempt_at->toBeNull()
            ->and($delivery->fresh()->errorText())->toBe(__('hata::inbox.errors.interrupted'))
            ->and(RecordingChannel::$sent)->toBe([]);
    });

    it('goes on after a bad delivery', function () {
        $bad = waitingDelivery(['next_attempt_at' => now()->subHour()]);
        DB::table('channel_connections')->where('id', $bad->channel_id)->update(['settings' => 'x']);
        $good = waitingDelivery();

        expect(app(Deliverer::class)->due())->toBe(1)->and($good->fresh()->status)->toBe(DeliveryStatus::Sent);
    });

    it('takes a limited number, the oldest first', function () {
        $new = waitingDelivery(['next_attempt_at' => now()->subMinute()]);
        $old = waitingDelivery(['next_attempt_at' => now()->subHour()]);

        expect(app(Deliverer::class)->due(1))->toBe(1)
            ->and($old->fresh()->status)->toBe(DeliveryStatus::Sent)
            ->and($new->fresh()->status)->toBe(DeliveryStatus::Pending)
            ->and((new ReflectionMethod(Deliverer::class, 'due'))->getParameters()[0]->getDefaultValue())->toBe(50);
    });

    it('leaves the rest to the next run when sending is slow', function () {
        RecordingChannel::$onSend = function (): null {
            $this->travel(30)->seconds();

            return null;
        };
        foreach (range(1, 3) as $i) {
            waitingDelivery();
        }

        expect(app(Deliverer::class)->due())->toBe(2)->and(app(Deliverer::class)->due())->toBe(1);
    });

    it('says how many it sent, and runs every minute, never twice at once', function () {
        waitingDelivery();

        $this->artisan('hata:deliver')->expectsOutputToContain('Sent 1 message(s).')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'hata:deliver'));
        expect($event->expression)->toBe('* * * * *')->and($event->withoutOverlapping)->toBeTrue();
    });
});

describe('the job', function () {
    beforeEach(fn () => config(['queue.default' => 'database']));

    it('adds no retries of the queue to the row\'s own', function () {
        failSending();
        $form = recordingForm();
        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect(DB::table('jobs')->count())->toBe(1)
            ->and(json_decode(DB::table('jobs')->value('payload'))->maxTries)->toBe(1);

        Artisan::call('queue:work', ['--once' => true, '--tries' => 5]);

        expect(DB::table('jobs')->count())->toBe(0)
            ->and(DB::table('failed_jobs')->count())->toBe(0)
            ->and(ChannelDelivery::query()->sole())->status->toBe(DeliveryStatus::Pending)->attempts->toBe(1);
    });

    it('sends nothing the command has sent already', function () {
        $form = recordingForm();
        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        app(Deliverer::class)->due();
        Artisan::call('queue:work', ['--once' => true]);

        expect(RecordingChannel::$sent)->toHaveCount(1)->and(DB::table('jobs')->count())->toBe(0);
    });

    it('does not send while the command\'s try waits for its next one', function () {
        failSending();
        $delivery = waitingDelivery();
        app(Deliverer::class)->due();

        (new Deliver($delivery->id))->handle(app(Deliverer::class));

        expect($delivery->fresh()->attempts)->toBe(1);
    });

    it('ends quietly when its delivery is deleted', function () {
        $delivery = waitingDelivery();
        dispatch(new Deliver($delivery->id));
        $delivery->subject->delete();

        Artisan::call('queue:work', ['--once' => true]);

        expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
    });
});

describe('sending again', function () {
    it('starts a failed one anew', function () {
        $delivery = waitingDelivery(['status' => DeliveryStatus::Failed, 'attempts' => 6, 'error' => 'x', 'response_code' => 500, 'next_attempt_at' => null]);

        app(Deliverer::class)->again($delivery);

        expect($delivery->fresh())->status->toBe(DeliveryStatus::Sent)->attempts->toBe(1)->error->toBeNull()->response_code->toBeNull()
            ->and(RecordingChannel::$sent)->toHaveCount(1);
    });

    it('does not wait for the next try of one that failed', function () {
        failSending();
        $delivery = waitingDelivery();
        app(Deliverer::class)->deliver($delivery);
        RecordingChannel::reset();

        app(Deliverer::class)->again($delivery);

        expect($delivery->fresh()->status)->toBe(DeliveryStatus::Sent);
    });

    it('sends once when it is asked twice', function () {
        $delivery = waitingDelivery(['status' => DeliveryStatus::Failed, 'attempts' => 6, 'next_attempt_at' => null]);
        $stale = $delivery->fresh();
        RecordingChannel::$onSend = function () use ($delivery): null {
            app(Deliverer::class)->again($delivery->fresh());

            return null;
        };

        app(Deliverer::class)->again($delivery);
        app(Deliverer::class)->again($stale);

        expect(RecordingChannel::$sent)->toHaveCount(1)->and($delivery->fresh()->attempts)->toBe(1);
    });
});

describe('not spam', function () {
    it('makes the message new and its deliveries once', function () {
        Queue::fake();
        $form = recordingForm();
        $message = InboxMessage::factory()->for($form, 'form')->status(MessageStatus::Spam)->create(['read_at' => now()]);

        expect(app(Messages::class)->release($message))->toBeTrue()
            ->and($message->fresh())->status->toBe(MessageStatus::New)->read_at->toBeNull()
            ->and($message->status)->toBe(MessageStatus::New)
            ->and($message->deliveries()->count())->toBe(1)
            ->and(app(Messages::class)->release($message))->toBeFalse();

        $message->update(['status' => MessageStatus::Spam]);

        expect(app(Messages::class)->release($message))->toBeTrue()->and($message->deliveries()->count())->toBe(1);
    });
});

describe('a test', function () {
    it('sends a made-up message and stores nothing', function () {
        $form = recordingForm();

        app(Deliverer::class)->test($form->channels()->sole());

        expect(RecordingChannel::$sent)->toBe([['number' => 0, 'settings' => ['room' => 'one']]])
            ->and(InboxMessage::query()->count())->toBe(0)
            ->and(ChannelDelivery::query()->count())->toBe(0);
    });

    it('fails with a reason that is safe to show', function () {
        failSending('T0PSECRET');
        $channel = recordingForm()->channels()->sole();

        expect(fn () => app(Deliverer::class)->test($channel))
            ->toThrow(fn (DeliveryFailed $failure) => expect($failure->text())->toBe(__('hata::inbox.errors.unexpected'))
                ->and($failure->getPrevious())->toBeNull());
    });
});

describe('the registry', function () {
    it('holds Hata\'s channels and a plugin\'s', function () {
        expect(array_map(fn (ChannelEntry $entry): string => $entry->key, Hata::channels()->all()))->toBe(['email', 'telegram', 'slack', 'webhook', 'recording'])
            ->and(Hata::channels()->channel('email'))->toBeInstanceOf(EmailChannel::class)
            ->and(Hata::channels()->channel('webhook'))->toBeInstanceOf(WebhookChannel::class)
            ->and(Hata::channels()->channel('gone'))->toBeNull();

        Artisan::call('hata:admin');
        expect(Artisan::output())->toContain('Channels')->toContain(RecordingChannel::class);
    });

    it('refuses what is no channel', function () {
        Hata::channels()->add(stdClass::class);
    })->throws(InvalidArgumentException::class);

    it('names a type that does not match its key', function () {
        Hata::channels()->add(new ChannelEntry('other', RecordingChannel::class));

        expect(Hata::channels()->inspect()['problems'])->toHaveKey('other');
    });
});
