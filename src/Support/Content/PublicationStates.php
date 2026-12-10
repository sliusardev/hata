<?php

namespace Hata\Support\Content;

use Carbon\CarbonInterface;
use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The one definition of draft, scheduled and published, for content records (`Entry`) and a resource's
 * `Publishable` records alike: a record is published when its status is `published` and its date has come,
 * scheduled when the date is still ahead, and a draft otherwise (a `published` status without a date included).
 */
final class PublicationStates
{
    /**
     * Limits the query to the records in the state, reading `status` and `published_at` of the qualifier (a table or
     * an alias).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, EntryState $state, string $qualifier): Builder
    {
        $status = $qualifier.'.status';
        $date = $qualifier.'.published_at';

        return match ($state) {
            EntryState::Published => $query->where($status, EntryStatus::Published->value)->where($date, '<=', now()),
            EntryState::Scheduled => $query->where($status, EntryStatus::Published->value)->where($date, '>', now()),
            EntryState::Draft => $query->where(fn (Builder $drafts) => $drafts
                ->where($status, '<>', EntryStatus::Published->value)
                ->orWhereNull($date)),
        };
    }

    /**
     * The state of one record from its stored status and date, as `apply()` defines it.
     */
    public static function of(?EntryStatus $status, ?CarbonInterface $publishedAt): EntryState
    {
        if ($status !== EntryStatus::Published || $publishedAt === null) {
            return EntryState::Draft;
        }

        return $publishedAt->isFuture() ? EntryState::Scheduled : EntryState::Published;
    }
}
