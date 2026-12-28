<?php

namespace Hata\Channels;

use Hata\Enums\DeliveryStatus;
use Hata\Inbox\Contacts;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Models\OutgoingSetting;
use Hata\Outbox\Audience;
use Hata\Outbox\Composer;
use Hata\Outbox\Outbox;
use Hata\Security\MailPause;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * Sends deliveries (docs/specs/channels.md, "Deliveries"). The row is the truth: an attempt is claimed on it before it
 * starts, so the job, the command and "Send again" may meet at one delivery and it is sent once. While an attempt runs
 * the row is `pending` with no `error` and its next attempt ahead; a process killed in it is found by `due()`.
 */
final class Deliverer
{
    /**
     * Minutes to the next attempt after the first failure, the second, …; one more failure is the last.
     *
     * @var list<int>
     */
    public const array RETRY_MINUTES = [1, 5, 30, 120, 720];

    /**
     * The longest wait another server may ask for: a day.
     */
    private const int RETRY_AFTER_MAX = 86400;

    private const int CLAIM_MINUTES = 2;

    /**
     * How long `due()` starts new ones: the command runs every minute.
     */
    private const int RUN_SECONDS = 50;

    public function __construct(private readonly Channels $channels, private readonly MailPause $pause) {}

    /**
     * One attempt, when the delivery is due and nobody else has it. Whether it was sent; a failure is on the row, never
     * thrown.
     */
    public function deliver(ChannelDelivery $delivery): bool
    {
        if ($delivery->attempts > count(self::RETRY_MINUTES)) {
            // killed during its last attempt
            $this->change($delivery, ['status' => DeliveryStatus::Failed, 'next_attempt_at' => null, 'error' => 'hata::inbox.errors.interrupted'], onlyDue: true);

            return false;
        }

        if ($this->mailIsPaused($delivery->type)) {
            $this->change($delivery, ['next_attempt_at' => null, 'error' => ChannelDelivery::MAIL_PAUSED, 'response_code' => null], onlyDue: true);

            return false;
        }

        $claimed = $this->change($delivery, [
            'attempts' => $delivery->attempts + 1,
            'next_attempt_at' => now()->addMinutes(self::CLAIM_MINUTES),
            'error' => null,
            'response_code' => null,
        ], onlyDue: true);

        if (! $claimed) {
            return false;
        }

        try {
            // first: a package that is gone took its record's model with its messages
            if ($delivery->outgoing !== null && app(Outbox::class)->message($delivery->outgoing) === null) {
                throw new DeliveryFailed('hata::inbox.errors.outgoing_unknown', final: true);
            }

            $subject = $this->subjectOf($delivery);

            if ($subject === null) {
                // the record went past its model
                $delivery->delete();

                return false;
            }

            $receipt = $this->send($delivery, $subject);
        } catch (Throwable $exception) {
            $this->fail($delivery, $this->failureOf($exception, ['delivery' => $delivery->id, 'channel' => $delivery->type]));

            return false;
        }

        $sent = [
            'status' => DeliveryStatus::Sent,
            'sent_at' => now(),
            'next_attempt_at' => null,
            'response_code' => self::storableCode($receipt->code),
            'error' => null,
        ];
        // whatever the row says by now: it did go out
        ChannelDelivery::query()->whereKey($delivery->id)->update($sent);
        $delivery->forceFill($sent)->syncOriginal();

        return true;
    }

    /**
     * "Send again": a failed delivery, or one that waits for its next attempt, starts anew and is sent at once, in this
     * request. One being sent or already sent is left alone, so a second click sends nothing.
     */
    public function again(ChannelDelivery $delivery): void
    {
        $fresh = ['status' => DeliveryStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now(), 'error' => null, 'response_code' => null];

        $reset = ChannelDelivery::query()->whereKey($delivery->id)
            ->where(fn (Builder $query) => $query
                ->where('status', DeliveryStatus::Failed)
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', DeliveryStatus::Pending)
                    ->where(fn (Builder $query) => $query->whereNotNull('error')->orWhere('next_attempt_at', '<=', now()))))
            ->update($fresh);

        if ($reset === 1) {
            $this->deliver($delivery->forceFill($fresh)->syncOriginal());
        }
    }

    /**
     * Sends what is due, the oldest first: a failure's next attempt, and what no job took or a killed process left. How
     * many were sent.
     */
    public function due(int $limit = 50): int
    {
        $sent = 0;
        $end = now()->addSeconds(self::RUN_SECONDS);

        $deliveries = ChannelDelivery::query()
            ->where('status', DeliveryStatus::Pending)
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($deliveries as $delivery) {
            if (now()->greaterThanOrEqualTo($end)) {
                break;
            }

            try {
                $sent += (int) $this->deliver($delivery);
            } catch (Throwable $exception) {
                $this->log($exception, ['delivery' => $delivery->id]);
            }
        }

        return $sent;
    }

    /**
     * "Send a test" through the channel with its saved settings, on or off: this message, or a made-up one. Nothing is
     * stored.
     *
     * @throws DeliveryFailed always this one, its `text()` safe to show
     */
    public function test(ChannelConnection $channel, ?ChannelMessage $message = null): Receipt
    {
        try {
            if ($this->mailIsPaused($channel->type)) {
                throw new DeliveryFailed(ChannelDelivery::MAIL_PAUSED, final: true);
            }

            $message ??= self::madeUp();

            return $this->testPeople($channel, $message) ?? $this->sendThrough($channel, $message);
        } catch (Throwable $exception) {
            throw $this->failureOf($exception, ['channel' => $channel->type]);
        }
    }

    /**
     * Another channel that sends mail has its letters held as any other (`HoldLetter`).
     */
    private function mailIsPaused(string $type): bool
    {
        return $type === EmailChannel::type() && $this->pause->isOnNow();
    }

    /**
     * A form's message number 0.
     */
    private static function madeUp(): ChannelMessage
    {
        return (new InboxMessage)->forceFill([
            'number' => 0,
            'data' => [
                (string) __('hata::inbox.test.name') => 'Hata',
                (string) __('hata::inbox.test.message') => (string) __('hata::inbox.test.text'),
            ],
            'created_at' => now(),
        ])
            // no form: many may use the channel, or none yet
            ->setRelation('form', (new InboxForm)->forceFill(['name' => (string) __('hata::inbox.test.form'), 'code' => 'test']))
            ->toChannelMessage();
    }

    /**
     * The test to each person chosen, whatever happens to the others; the first failure is told with the person's name.
     * Null when the channel sends to no people, or none is chosen.
     */
    private function testPeople(ChannelConnection $channel, ChannelMessage $message): ?Receipt
    {
        if (! $this->channels->channel($channel->type) instanceof SendsToPeople) {
            return null;
        }

        $receipt = $failed = null;

        foreach (rescue(fn (): array => $channel->chosenPeople(), [], report: false) as $id => $name) {
            try {
                $receipt = $this->sendThrough($channel, $message, (string) $id);
            } catch (Throwable $exception) {
                $failure = $this->failureOf($exception, ['channel' => $channel->type]);
                $failed ??= new DeliveryFailed($name.': '.$failure->text(), $failure->responseCode);
            }
        }

        return $failed === null ? $receipt : throw $failed;
    }

    private function send(ChannelDelivery $delivery, Model $subject): Receipt
    {
        if ($delivery->outgoing !== null) {
            return $this->sendOutgoing($delivery, $delivery->outgoing, $subject);
        }

        if (! $subject instanceof Deliverable) {
            throw new LogicException('The subject of a delivery is not a '.Deliverable::class.'.');
        }

        return $this->sendThrough($this->connectionOf($delivery), $subject->toChannelMessage(), $delivery->person);
    }

    /**
     * A message declared in code, composed now: the switch, the words and the record as they are.
     */
    private function sendOutgoing(ChannelDelivery $delivery, string $key, Model $record): Receipt
    {
        $message = app(Outbox::class)->message($key)
            ?? throw new DeliveryFailed('hata::inbox.errors.outgoing_unknown', final: true);
        $setting = OutgoingSetting::for($key);

        if (! $setting->is_active) {
            throw new DeliveryFailed('hata::inbox.errors.outgoing_off', final: true);
        }

        if ($message::audience() === Audience::Team) {
            $channel = $this->connectionOf($delivery);

            return $this->sendThrough($channel, app(Composer::class)->compose($message, $setting, $record), $delivery->person);
        }

        $address = (string) $message->recipient($record);

        if (! Contacts::isEmail($address)) {
            throw new DeliveryFailed('hata::inbox.errors.no_recipient', final: true);
        }

        if ($delivery->target !== ChannelDelivery::cut($address)) {
            $this->change($delivery, ['target' => ChannelDelivery::cut($address)]);
        }

        $mail = $this->channels->channel('email')
            ?? throw new DeliveryFailed('hata::inbox.errors.channel_unknown', final: true);

        return $mail->send(app(Composer::class)->compose($message, $setting, $record), ['recipients' => [$address]]);
    }

    private function connectionOf(ChannelDelivery $delivery): ChannelConnection
    {
        $channel = ChannelConnection::query()->find($delivery->channel_id)
            ?? throw new DeliveryFailed('hata::inbox.errors.channel_deleted', final: true);

        if (! $channel->is_active) {
            throw new DeliveryFailed('hata::inbox.errors.channel_off', final: true);
        }

        return $channel;
    }

    /**
     * The record it tells of, one in the trash too; null when it is deleted.
     */
    private function subjectOf(ChannelDelivery $delivery): ?Model
    {
        /** @var class-string<Model> $class a package that is gone fails as any other error */
        $class = Relation::getMorphedModel($delivery->subject_type) ?? $delivery->subject_type;

        return $class::query()->withoutGlobalScopes()->find($delivery->subject_id);
    }

    private function sendThrough(ChannelConnection $channel, ChannelMessage $message, ?string $person = null): Receipt
    {
        $handler = $this->channels->channel($channel->type)
            ?? throw new DeliveryFailed('hata::inbox.errors.channel_unknown', final: true);

        try {
            $settings = $channel->readSettings();
        } catch (DecryptException) {
            // `APP_KEY` was changed
            throw new DeliveryFailed('hata::inbox.errors.settings_unreadable', final: true);
        }

        if ($handler instanceof SendsToPeople) {
            // asked anew: who is no longer chosen gets nothing, a repeated attempt included
            if ($person === null || ! array_key_exists($person, $channel->chosenPeople())) {
                throw new DeliveryFailed($person === null ? 'hata::inbox.errors.nobody_chosen' : 'hata::inbox.errors.not_chosen', final: true);
            }

            $settings['person'] = $person;
        }

        return $handler->send($message, $settings);
    }

    private function fail(ChannelDelivery $delivery, DeliveryFailed $failure): void
    {
        $minutes = $failure->final ? null : (self::RETRY_MINUTES[$delivery->attempts - 1] ?? null);

        $this->change($delivery, [
            'status' => $minutes === null ? DeliveryStatus::Failed : DeliveryStatus::Pending,
            'next_attempt_at' => $minutes === null ? null : now()->addSeconds(max($minutes * 60, min($failure->retryAfter ?? 0, self::RETRY_AFTER_MAX))),
            'response_code' => self::storableCode($failure->responseCode),
            'error' => ChannelDelivery::cut($failure->getMessage()),
        ]);
    }

    /**
     * Writes to the row while it is pending at the attempt this copy knows, and to the copy with it. False when the row
     * has moved on (or, with `$onlyDue`, waits).
     *
     * @param  array<string, mixed>  $values
     */
    private function change(ChannelDelivery $delivery, array $values, bool $onlyDue = false): bool
    {
        $changed = ChannelDelivery::query()->whereKey($delivery->id)
            ->where('status', DeliveryStatus::Pending)
            ->where('attempts', $delivery->attempts)
            ->when($onlyDue, fn (Builder $query) => $query->where('next_attempt_at', '<=', now()))
            ->update($values);

        if ($changed === 1) {
            $delivery->forceFill($values)->syncOriginal();
        }

        return $changed === 1;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failureOf(Throwable $exception, array $context): DeliveryFailed
    {
        if ($exception instanceof DeliveryFailed) {
            return $exception;
        }

        $this->log($exception, $context);

        return new DeliveryFailed('hata::inbox.errors.unexpected');
    }

    /**
     * Never the exception's own text: it may hold the message, an address with a token, a mail password.
     *
     * @param  array<string, mixed>  $context
     */
    private function log(Throwable $exception, array $context): void
    {
        Log::warning('A message could not be delivered.', [...$context, 'exception' => $exception::class, 'at' => $exception->getFile().':'.$exception->getLine()]);
    }

    /**
     * A plugin's code that the column cannot hold is dropped.
     */
    private static function storableCode(?int $code): ?int
    {
        return $code !== null && $code >= 0 && $code <= 65535 ? $code : null;
    }
}
