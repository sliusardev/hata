<?php

namespace Hata\Inbox;

use Hata\Channels\Deliveries;
use Hata\Enums\MessageStatus;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the admin does with the messages of the public forms, and the number of new ones, which the menu shows. Each
 * change is one `UPDATE` of the rows still in the status it starts from, so two people at once undo nothing of each
 * other's.
 */
final class Messages
{
    private const string COUNT_KEY = 'hata.forms.new_messages';

    /**
     * How long a wrong count may live: one read just before a message was stored and cached just after.
     */
    private const int COUNT_SECONDS = 600;

    /**
     * New ones only: a message in the archive or in spam stays there.
     *
     * @param  InboxMessage|Collection<int, Model>  $messages
     * @return int how many were changed
     */
    public function markRead(InboxMessage|Collection $messages): int
    {
        return $this->move($messages, [MessageStatus::New], ['status' => MessageStatus::Read, 'read_at' => now()]);
    }

    /**
     * @param  InboxMessage|Collection<int, Model>  $messages
     */
    public function archive(InboxMessage|Collection $messages): int
    {
        return $this->move($messages, [MessageStatus::New, MessageStatus::Read], ['status' => MessageStatus::Archived]);
    }

    public function unarchive(InboxMessage $message): int
    {
        return $this->move($message, [MessageStatus::Archived], ['status' => MessageStatus::Read]);
    }

    public function markSpam(InboxMessage $message): int
    {
        return $this->move($message, [MessageStatus::New, MessageStatus::Read, MessageStatus::Archived], ['status' => MessageStatus::Spam]);
    }

    /**
     * "Not spam": the message becomes new, and its deliveries are made and sent, unless it had them before. False when
     * it was not spam (any more).
     */
    public function release(InboxMessage $message): bool
    {
        // not the constructor's: the menu makes this class on every admin page
        $deliveries = app(Deliveries::class);

        [$released, $made] = $deliveries->storeWith(fn (): iterable => $message->form->activeChannels(), fn (array $rows): array => DB::transaction(function () use ($message, $rows, $deliveries): array {
            // the update locks the row, so of two at once only one goes on
            $released = InboxMessage::query()->whereKey($message->id)->where('status', MessageStatus::Spam)
                ->update(['status' => MessageStatus::New, 'read_at' => null]) === 1;
            $made = $released && $rows !== [] && ! $message->deliveries()->exists();

            if ($made) {
                $deliveries->store($message, $rows);
            }

            return [$released, $made];
        }, attempts: 3));

        if ($released) {
            $message->forceFill(['status' => MessageStatus::New, 'read_at' => null])->syncOriginalAttributes(['status', 'read_at']);
            $this->forgetCount();
        }

        if ($made) {
            $deliveries->dispatch($message, config('hata.forms.queue'));
        }

        return $released;
    }

    /**
     * For what deletes messages past their model: their deliveries, first.
     *
     * @param  QueryBuilder|array<int, int>  $messages  their ids
     */
    public function deleteDeliveries(QueryBuilder|array $messages): void
    {
        ChannelDelivery::query()->where('subject_type', (new InboxMessage)->getMorphClass())->whereIn('subject_id', $messages)->delete();
    }

    /**
     * How many messages are new: a cache read, and a query only after a change. Null when it cannot be told (Hata was
     * updated and its migrations have not run): every admin page asks, the one that runs them too.
     */
    public function newCount(): ?int
    {
        try {
            return (int) Cache::memo()->remember(self::COUNT_KEY, self::COUNT_SECONDS, fn (): int => InboxMessage::query()->where('status', MessageStatus::New)->count());
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * Once the change is committed. A cache that is down costs a wrong number for a while, never a visitor's message.
     */
    public function forgetCount(): void
    {
        DB::afterCommit(function (): void {
            try {
                Cache::memo()->forget(self::COUNT_KEY);
            } catch (Throwable $exception) {
                Log::warning('The count of new form messages could not be cleared.', ['exception' => $exception::class]);
            }
        });
    }

    /**
     * The messages older than this many months, of every form and status.
     *
     * @return Builder<InboxMessage>
     */
    public function olderThan(int $months): Builder
    {
        // the statuses are named for the index (status, created_at)
        return InboxMessage::query()->whereIn('status', MessageStatus::cases())->where('created_at', '<', now()->subMonthsNoOverflow($months));
    }

    /**
     * @param  InboxMessage|Collection<int, Model>  $messages
     * @param  list<MessageStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(InboxMessage|Collection $messages, array $from, array $values): int
    {
        $keys = $messages instanceof InboxMessage ? [$messages->id] : $messages->modelKeys();
        $changed = InboxMessage::query()->whereKey($keys)->whereIn('status', $from)->update($values);

        if ($changed > 0) {
            if ($messages instanceof InboxMessage) {
                $messages->forceFill($values)->syncOriginalAttributes(array_keys($values));
            }

            $this->forgetCount();
        }

        return $changed;
    }
}
