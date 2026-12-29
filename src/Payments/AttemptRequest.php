<?php

namespace Hata\Payments;

use SensitiveParameter;

/**
 * What a provider is told to open a try to pay with.
 */
final readonly class AttemptRequest
{
    /**
     * @param  string  $reference  ours, unique: Latin letters and digits, at most 40
     * @param  int  $amount  in minor units
     * @param  list<PaymentLine>  $lines  for a receipt, empty when none are to be sent; else they add up to the amount
     * @param  string  $returnUrl  where the buyer comes back to
     * @param  string  $notifyUrl  where the provider's notices go
     */
    public function __construct(
        public string $reference,
        public int $amount,
        public string $currency,
        public PaymentMode $mode,
        public string $description,
        public array $lines,
        public string $locale,
        #[SensitiveParameter] public ?string $email,
        #[SensitiveParameter] public ?string $phone,
        public string $returnUrl,
        public string $notifyUrl,
    ) {}
}
