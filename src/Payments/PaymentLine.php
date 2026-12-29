<?php

namespace Hata\Payments;

/**
 * One line of a receipt. The sums are in minor units; `$total` is what counts (a discount makes it less than the price
 * times the quantity). `$tax` is the code the provider or the cash register knows the tax by.
 */
final readonly class PaymentLine
{
    public function __construct(
        public string $name,
        public int $quantity,
        public int $price,
        public int $total,
        public ?string $sku = null,
        public ?string $tax = null,
    ) {}
}
