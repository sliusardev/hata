<?php

namespace Hata\Channels;

use Hata\Models\ChannelDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * For a model the channels tell of: its deliveries, deleted with it for good. What deletes rows past the model (a query, a
 * cascade of the database) deletes their deliveries itself, or `Deliverer` drops them when their turn comes.
 *
 * @phpstan-require-extends Model
 */
trait HasDeliveries
{
    public static function bootHasDeliveries(): void
    {
        static::deleted(function (Model $record): void {
            // a record in the trash may come back
            if (! $record->exists) {
                ChannelDelivery::query()->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())->delete();
            }
        });
    }

    /**
     * @return MorphMany<ChannelDelivery, $this>
     */
    public function deliveries(): MorphMany
    {
        return $this->morphMany(ChannelDelivery::class, 'subject');
    }
}
