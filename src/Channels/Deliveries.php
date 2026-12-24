<?php

namespace Hata\Channels;

use Closure;
use Hata\Enums\DeliveryStatus;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * The deliveries of a record the channels tell of: made with it, one for each channel (or for each person the channel
 * sends to), and handed over to `Deliverer`.
 *
 * @phpstan-type Row array{channel_id: int|null, channel_name: string|null, type: string, person: string|null, target: string|null}
 */
final class Deliveries
{
    public function __construct(private readonly Channels $channels) {}

    /**
     * What goes through these channels. Read before the transaction that stores the record: a channel's `target()` is a
     * plugin's code, and nothing it does may cost the record.
     *
     * @param  iterable<ChannelConnection>  $channels
     * @return list<Row>
     */
    public function rowsFor(iterable $channels): array
    {
        $rows = [];

        foreach ($channels as $channel) {
            foreach ($this->targetsOf($channel) as [$person, $target]) {
                $rows[] = [
                    'channel_id' => $channel->id,
                    'channel_name' => $channel->name,
                    'type' => $channel->type,
                    'person' => $person,
                    'target' => $target === null ? null : ChannelDelivery::cut($target),
                ];
            }
        }

        return $rows;
    }

    /**
     * Runs `$store` with the rows of the channels `$channels` reads. One deleted since it was read makes the database
     * refuse its delivery and undo the whole of `$store`, which then gets the channels read anew, and at last none: a
     * delivery must not cost the record.
     *
     * @template T
     *
     * @param  Closure(): iterable<ChannelConnection>  $channels
     * @param  Closure(list<Row>): T  $store  one transaction
     * @return T
     */
    public function storeWith(Closure $channels, Closure $store): mixed
    {
        for ($try = 1; $try <= 2; $try++) {
            $rows = $this->rowsFor($channels());

            try {
                return $store($rows);
            } catch (QueryException $exception) {
                // SQLSTATE class 23, an integrity constraint, on every database
                if ($rows === [] || ! str_starts_with((string) $exception->getCode(), '23')) {
                    throw $exception;
                }
            }
        }

        Log::warning('A record is stored without deliveries: its channels changed meanwhile.');

        return $store([]);
    }

    /**
     * Stores them as due now, in one insert.
     *
     * @param  list<Row>  $rows
     * @param  string|null  $outgoing  the key of the message declared in code; null: the record is a `Deliverable`
     */
    public function store(Model $subject, array $rows, ?string $outgoing = null): void
    {
        $now = now();

        ChannelDelivery::query()->insert(array_map(fn (array $row): array => [
            ...$row,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'outgoing' => $outgoing,
            'status' => DeliveryStatus::Pending->value,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    /**
     * Queues a job for each new delivery of the record once the response is sent (in a command or a job: once it
     * ends), so nobody waits for the queue's server, nor for a mail server when the queue is `sync` and the job runs
     * here. What cannot be queued stays pending for `hata:deliver`.
     */
    public function dispatch(Model $subject, ?string $queue = null): void
    {
        [$type, $id] = [$subject->getMorphClass(), $subject->getKey()];

        defer(function () use ($type, $id, $queue): void {
            try {
                $waiting = ChannelDelivery::query()->where('subject_type', $type)->where('subject_id', $id)->where('status', DeliveryStatus::Pending)->where('attempts', 0);

                foreach ($waiting->orderBy('id')->pluck('id') as $delivery) {
                    app(Dispatcher::class)->dispatch((new Deliver((int) $delivery))->onQueue($queue));
                }
            } catch (Throwable $exception) {
                Log::warning('Deliveries could not be queued.', ['subject' => "{$type} {$id}", 'exception' => $exception::class]);
            }
        }, always: true);
    }

    /**
     * The person and the target of each delivery: one, or one for each person chosen (`SendsToPeople`); with nobody chosen
     * still one, whose failure says so. The target is null when the channel cannot tell: its plugin is gone, its
     * settings are unreadable, its code fails.
     *
     * @return non-empty-list<array{string|null, string|null}>
     */
    private function targetsOf(ChannelConnection $channel): array
    {
        try {
            $handler = $this->channels->channel($channel->type);

            if (! $handler instanceof SendsToPeople) {
                return [[null, $handler?->target($channel->readSettings())]];
            }

            $people = $channel->chosenPeople();

            return $people === [] ? [[null, null]] : array_map(fn (int|string $id, string $name): array => [(string) $id, $name], array_keys($people), array_values($people));
        } catch (Throwable) {
            return [[null, null]];
        }
    }
}
