<?php

namespace Hata\Outbox;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use InvalidArgumentException;

/**
 * A message in the registry (`Hata::outbox()`): its key and class, and what a site settles in code:
 * `Hata::outbox()->modify('shop.order-team', fn (OutgoingEntry $entry) => $entry->with(defaultLayout: 'compact'))`.
 */
final readonly class OutgoingEntry implements Entry
{
    use HasChanges;

    /**
     * @param  class-string<OutgoingMessage>  $message
     * @param  string|null  $defaultLayout  used until the admin picks one; null: the package's first
     */
    public function __construct(
        public string $key,
        public string $message,
        public int $order = 100,
        public ?string $defaultLayout = null,
        public string|Closure|null $permission = null,
    ) {}

    /**
     * @param  class-string<OutgoingMessage>  $class
     *
     * @throws InvalidArgumentException when the class is not a message
     */
    public static function make(string $class, int $order = 100): self
    {
        if (! is_subclass_of($class, OutgoingMessage::class)) {
            throw new InvalidArgumentException("The message [{$class}] does not extend ".OutgoingMessage::class.'.');
        }

        return new self($class::key(), $class, $order);
    }
}
