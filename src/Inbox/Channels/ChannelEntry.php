<?php

namespace Hata\Inbox\Channels;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use InvalidArgumentException;

/**
 * A channel in the registry (`Hata::channels()`): its type as the key, and its class.
 */
final readonly class ChannelEntry implements Entry
{
    use HasChanges;

    /**
     * @param  class-string<Channel>  $channel
     */
    public function __construct(
        public string $key,
        public string $channel,
        public int $order = 100,
        public string|Closure|null $permission = null,
    ) {}

    /**
     * @param  class-string<Channel>  $class
     *
     * @throws InvalidArgumentException when the class is not a channel
     */
    public static function make(string $class, int $order = 100): self
    {
        if (! is_subclass_of($class, Channel::class)) {
            throw new InvalidArgumentException("The channel [{$class}] does not implement ".Channel::class.'.');
        }

        return new self($class::type(), $class, $order);
    }
}
