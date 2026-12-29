<?php

namespace Hata\Payments;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use InvalidArgumentException;

/**
 * A provider in the registry (`Hata::payments()`): its type as the key, and its class.
 */
final readonly class PaymentProviderEntry implements Entry
{
    use HasChanges;

    /**
     * @param  class-string<PaymentProvider>  $provider
     */
    public function __construct(
        public string $key,
        public string $provider,
        public int $order = 100,
        public string|Closure|null $permission = null,
    ) {}

    /**
     * @param  class-string<PaymentProvider>  $class
     *
     * @throws InvalidArgumentException when the class is not a payment provider
     */
    public static function make(string $class, int $order = 100): self
    {
        if (! is_subclass_of($class, PaymentProvider::class)) {
            throw new InvalidArgumentException("The payment provider [{$class}] does not implement ".PaymentProvider::class.'.');
        }

        return new self($class::type(), $class, $order);
    }
}
