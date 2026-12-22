<?php

namespace Hata\Inbox;

use Hata\Enums\DeliveryStatus;
use Hata\Enums\MessageStatus;
use Hata\Inbox\Channels\Channels;
use Hata\Models\InboxChannel;
use Hata\Models\InboxDelivery;
use Hata\Models\InboxMessage;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * The deliveries of a message: made with it, one for each active channel of its form, and handed over to `Deliverer`.
 */
final class Deliveries
{
    public function __construct(private readonly Channels $channels) {}

    /**
     * What a message of the form is to be delivered through. Read before the transaction that stores the message: a
     * channel's `target()` is a plugin's code, and nothing it does may cost the message.
     *
     * @return list<array{channel_id: int, type: string, target: string|null}>
     */
    public function rowsFor(int $formId): array
    {
        $channels = InboxChannel::query()->where('form_id', $formId)->where('is_active', true)->orderBy('id')->get();

        return array_values($channels->map(fn (InboxChannel $channel): array => [
            'channel_id' => $channel->id,
            'type' => $channel->type,
            'target' => $this->targetOf($channel),
        ])->all());
    }

    /**
     * Stores them as due now, in one insert.
     *
     * @param  list<array{channel_id: int, type: string, target: string|null}>  $rows
     */
    public function store(InboxMessage $message, array $rows): void
    {
        $now = now();

        InboxDelivery::query()->insert(array_map(fn (array $row): array => [
            ...$row,
            'message_id' => $message->id,
            'status' => DeliveryStatus::Pending->value,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    /**
     * Queues a job for each new delivery of the message once the response is sent (in a command or a job: once it
     * ends), so nobody waits for the queue's server, nor for a mail server when the queue is `sync` and the job runs
     * here. What cannot be queued stays pending for `hata:forms-deliver`.
     */
    public function dispatch(InboxMessage $message): void
    {
        $id = $message->id;

        defer(function () use ($id): void {
            try {
                $waiting = InboxDelivery::query()->where('message_id', $id)->where('status', DeliveryStatus::Pending)->where('attempts', 0);

                foreach ($waiting->orderBy('id')->pluck('id') as $delivery) {
                    app(Dispatcher::class)->dispatch(new DeliverMessage((int) $delivery));
                }
            } catch (Throwable $exception) {
                Log::warning('The deliveries of a form message could not be queued.', ['message' => $id, 'exception' => $exception::class]);
            }
        }, always: true);
    }

    /**
     * "Not spam": the message becomes new, and its deliveries are made and sent, unless it had them before. False when
     * it was not spam (any more).
     */
    public function release(InboxMessage $message): bool
    {
        $rows = $this->rowsFor($message->form_id);

        [$released, $made] = DB::transaction(function () use ($message, $rows): array {
            // the update locks the row, so of two at once only one goes on
            $released = InboxMessage::query()->whereKey($message->id)->where('status', MessageStatus::Spam)
                ->update(['status' => MessageStatus::New, 'read_at' => null]) === 1;
            $made = $released && $rows !== [] && ! $message->deliveries()->exists();

            if ($made) {
                $this->store($message, $rows);
            }

            return [$released, $made];
        }, attempts: 3);

        if ($released) {
            $message->forceFill(['status' => MessageStatus::New, 'read_at' => null])->syncOriginalAttributes(['status', 'read_at']);
        }

        if ($made) {
            $this->dispatch($message);
        }

        return $released;
    }

    /**
     * Null when the channel cannot tell: its plugin is gone, its settings are unreadable, its code fails.
     */
    private function targetOf(InboxChannel $channel): ?string
    {
        try {
            $target = $this->channels->channel($channel->type)?->target($channel->readSettings());
        } catch (Throwable) {
            return null;
        }

        return $target === null ? null : InboxDelivery::cut($target);
    }
}
