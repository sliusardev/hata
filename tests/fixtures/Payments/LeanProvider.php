<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptRequest;
use Hata\Payments\AttemptState;
use Hata\Payments\NextStep;
use Hata\Payments\Notice;
use Hata\Payments\PaymentProvider;
use Hata\Payments\Redirect;

/**
 * A payment service that can do only what every one must: hryvnia, no notices, no holds, no refunds.
 */
class LeanProvider implements PaymentProvider
{
    public static function type(): string
    {
        return 'lean';
    }

    public function label(): string
    {
        return 'Lean';
    }

    public function schema(): array
    {
        return [];
    }

    public function supports(string $currency): bool
    {
        return $currency === 'UAH';
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        return new Redirect('https://lean.test/'.$attempt->reference);
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        return new Notice($attempt->reference, null, AttemptState::Paid, $attempt->amount, 'UAH');
    }
}
