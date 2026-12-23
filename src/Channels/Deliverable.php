<?php

namespace Hata\Channels;

use Hata\Models\ChannelDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A model that says itself what the channels tell of it. Its deliveries come with `HasDeliveries`.
 *
 * @phpstan-require-extends Model
 */
interface Deliverable
{
    /**
     * @return MorphMany<ChannelDelivery, covariant Model>
     */
    public function deliveries(): MorphMany;

    /**
     * In the site's language. Asked at every attempt, so a repeated one tells of the record as it is then.
     */
    public function toChannelMessage(): ChannelMessage;
}
