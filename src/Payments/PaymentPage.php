<?php

namespace Hata\Payments;

use Hata\Hata;
use Hata\Models\Payment;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\PageMeta;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws the page of a payment (`hata::payments.page`, which a site may override) in the payment's language. Its address
 * is the buyer's own: not indexed, not stored, not told to trackers or other sites.
 */
final class PaymentPage
{
    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * @param  NextStep|null  $step  a form or a view to draw instead of the button
     * @param  string|null  $error  a translation key
     * @param  bool  $waits  the buyer came back and the provider has not said yet what came of it
     */
    public function response(Payment $payment, ?NextStep $step = null, ?string $error = null, bool $waits = false, int $status = 200): Response
    {
        $this->useLanguageOf($payment);

        // resolved here, not held: scoped to the request
        app(PageMeta::class)->setTitle((string) __('hata::payments.page.title'))->setNoindex()->withoutTrackers();

        $response = response()->view('hata::payments.page', [
            'payment' => $payment,
            'sum' => Currency::format($payment->amount, $payment->currency, app()->getLocale()),
            'state' => $this->stateOf($payment, $waits),
            'canPay' => $payment->isOpen() && $payment->gateway->is_active && Hata::features()->active('payments'),
            'step' => $step,
            'error' => $error,
            'returnUrl' => $payment->payable()?->paymentReturnUrl(),
            'errors' => new ViewErrorBag,
        ], $status);

        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }

    /**
     * What the page says (`hata::payments.page.states.*`).
     */
    private function stateOf(Payment $payment, bool $waits): string
    {
        return match (true) {
            $payment->state === PaymentState::Paid && $payment->refunded_amount > 0 && $payment->refunded_amount >= $payment->captured_amount => 'refunded',
            $payment->state !== PaymentState::Pending => $payment->state->value,
            // money came, but a person must look at it
            ! $payment->isOpen() => 'checking',
            ! $payment->gateway->is_active, Hata::features()->inactive('payments') => 'unavailable',
            $waits => 'waiting',
            in_array($payment->attempts->sortBy('id')->last()?->state, [AttemptState::Failed, AttemptState::Expired], true) => 'failed',
            default => $payment->mode === PaymentMode::Hold ? 'pending_hold' : 'pending',
        };
    }

    private function useLanguageOf(Payment $payment): void
    {
        $code = $this->locales->has($payment->locale) ? $payment->locale : $this->locales->defaultCode();

        $this->locales->setCurrent($code);
        app()->setLocale($code);
        app('translator')->setFallback($this->locales->interfaceDefault());
    }
}
