<?php

namespace Hata\Payments;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Models\PaymentAttempt;

/**
 * A payment service: `Hata::payments()->add(MyProvider::class)` in a provider's `boot()`. Made by the container when it is
 * needed; `$settings` are what `schema()`'s fields stored. This is all every service must do; what else it can is said by
 * the interfaces it implements: `ReceivesNotices`, `CompletesOnReturn`, `HoldsPayments`, `RefundsPayments`,
 * `CancelsAttempts`, `ChecksSettings`, `TakesReceiptLines`.
 *
 * Amounts are integers in minor units (`Currency::decimals()` says how many). A refusal is a `PaymentFailed`; whatever
 * else is thrown is "no answer", and only its class is logged. Every call must end within a minute.
 */
interface PaymentProvider
{
    /**
     * The name it is stored under (`monobank`): lowercase letters and digits joined by hyphens or dots, at most 64.
     */
    public static function type(): string;

    /**
     * Its name in the admin, translated.
     */
    public function label(): string;

    /**
     * The fields of its settings. A secret is a `TextInput::password()`.
     *
     * @return list<Field|Section>
     */
    public function schema(): array;

    /**
     * Whether it takes this currency (`UAH`).
     */
    public function supports(string $currency): bool;

    /**
     * Opens a try to pay at the service and says where the buyer goes. The service's notice may come before this returns.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function start(AttemptRequest $attempt, array $settings): NextStep;

    /**
     * Asks the service where the attempt stands, with the sums captured and refunded so far.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function status(PaymentAttempt $attempt, array $settings): Notice;
}
