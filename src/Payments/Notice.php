<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;

/**
 * What a provider says of an attempt, in its notice or when asked. Sums are in minor units and are totals so far, not
 * steps; null where the provider does not say.
 */
final readonly class Notice
{
    /**
     * @param  string|null  $reference  ours; without it the attempt is found by `$externalId`
     * @param  int|null  $amount  the price the provider was asked for; money without it, or without `$currency`, is flagged
     * @param  int|null  $captured  the money taken, before refunds
     * @param  int|null  $refunded  the money given back, once it is final
     * @param  int|null  $charged  what the buyer paid, where the provider adds a tax on top
     * @param  string|null  $code  the provider's own code of the result, for the history
     * @param  CarbonInterface|null  $at  when the state changed at the provider: an older notice than the last one is left out
     * @param  array<string, mixed>  $data  references of the provider's own that a capture or a refund will need
     * @param  bool  $busy  the provider still works on a capture, release or refund
     */
    public function __construct(
        public ?string $reference,
        public ?string $externalId,
        public AttemptState $state,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?int $captured = null,
        public ?int $refunded = null,
        public ?int $charged = null,
        public ?string $code = null,
        public ?CarbonInterface $at = null,
        public array $data = [],
        public bool $busy = false,
    ) {}
}
