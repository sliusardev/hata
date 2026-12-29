<?php

namespace Hata\Payments;

use Illuminate\Database\Eloquent\Model;

/**
 * A record that can be paid for; it uses `HasPayments` too. A payment copies the sum, the currency, the description and
 * the language when it is made (`Cashier::request()`); the lines and the contacts are read when they are sent, and never
 * stored.
 *
 * @phpstan-require-extends Model
 */
interface Payable
{
    /**
     * What is owed, in minor units.
     */
    public function paymentAmount(): int;

    /**
     * The ISO 4217 code (`UAH`).
     */
    public function paymentCurrency(): string;

    /**
     * What it is for, as the buyer, the provider and the history see it: "Order 1024".
     */
    public function paymentDescription(string $locale): string;

    /**
     * The goods, for a receipt. Where they do not add up to the sum paid, one line with the description is sent instead.
     *
     * @return list<PaymentLine>
     */
    public function paymentLines(string $locale): array;

    /**
     * The language of the payment's page.
     */
    public function paymentLocale(): string;

    public function paymentEmail(): ?string;

    public function paymentPhone(): ?string;

    /**
     * Where the payment's page leads back to.
     */
    public function paymentReturnUrl(): ?string;
}
