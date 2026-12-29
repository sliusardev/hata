<?php

namespace Hata\Payments;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * The registry of the payment services (`Hata::payments()`). Bound as a singleton that holds Hata's own and the site's
 * (`hata.payments.providers`) from the start; no provider is made before somebody asks for it.
 *
 * @extends Registry<PaymentProviderEntry>
 */
final class PaymentProviders extends Registry
{
    /**
     * The length of `payment_gateways.type`.
     */
    private const int TYPE_MAX = 64;

    public function name(): string
    {
        return 'payment provider';
    }

    /**
     * Adds a provider, or replaces the one of its type.
     *
     * @param  PaymentProviderEntry|class-string<PaymentProvider>  $entry
     */
    public function add(Entry|string $entry): static
    {
        return parent::add(is_string($entry) ? PaymentProviderEntry::make($entry) : $entry);
    }

    public function describe(Entry $entry): string
    {
        return "class [{$entry->provider}]";
    }

    /**
     * The types in order, without loading their classes: the admin's "Add gateway" is made of them.
     *
     * @return list<string>
     */
    public function types(): array
    {
        $entries = $this->resolve()['entries'];
        uasort($entries, fn (PaymentProviderEntry $a, PaymentProviderEntry $b): int => $a->order <=> $b->order);

        return array_keys($entries);
    }

    /**
     * The provider of a type, or null when none is registered (its package is gone, or the test one in production).
     */
    public function provider(string $type): ?PaymentProvider
    {
        $entry = $this->find($type);

        return $entry === null ? null : app($entry->provider);
    }

    /**
     * The name of a type for the admin; the type itself when none is registered.
     */
    public function label(string $type): string
    {
        return $this->provider($type)?->label() ?? $type;
    }

    protected function validate(Entry $entry): ?string
    {
        return match (true) {
            ! is_subclass_of($entry->provider, PaymentProvider::class) => "its class [{$entry->provider}] does not implement ".PaymentProvider::class,
            $entry->provider::type() !== $entry->key => 'its key is not the type of its class ['.$entry->provider::type().']',
            strlen($entry->key) > self::TYPE_MAX => 'its key is longer than '.self::TYPE_MAX.' characters',
            default => null,
        };
    }
}
