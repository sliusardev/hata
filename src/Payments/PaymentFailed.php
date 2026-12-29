<?php

namespace Hata\Payments;

use Hata\Support\Translation\VendorTranslations;
use RuntimeException;

/**
 * Something about a payment that was refused, by Hata or by the provider, with a reason a person may read: a translation
 * key (told `:code` and `$replace`) or plain text. It is shown and may be logged, so no key, no card and nothing of the
 * provider's answer goes into it but its code.
 *
 * From a provider it means a clear no: nothing was done, and it may be asked again. `$unanswered` is for the other case,
 * where the provider may have done it all the same: a capture, release or refund is then not repeated until the provider
 * says what happened. Any other exception of a provider is taken as unanswered.
 */
final class PaymentFailed extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(string $reason, public readonly ?string $providerCode = null, public readonly bool $unanswered = false, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }

    /**
     * A refusal of Hata's own, by the last part of its key (`hata::payments.errors.*`).
     *
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self('hata::payments.errors.'.$reason, replace: $replace);
    }

    public static function unanswered(): self
    {
        return new self('hata::payments.errors.unanswered', unanswered: true);
    }

    /**
     * The reason in the current language.
     */
    public function text(): string
    {
        return VendorTranslations::label($this->getMessage(), ['code' => (string) $this->providerCode, ...$this->replace]);
    }
}
