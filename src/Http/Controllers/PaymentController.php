<?php

namespace Hata\Http\Controllers;

use Hata\Inbox\MaskedIp;
use Hata\Models\Payment;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentAddresses;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentPage;
use Hata\Payments\PaymentState;
use Hata\Payments\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page of a payment. Opening it starts nothing, since link previews and mail scanners open addresses too; the button
 * does. What the address of the return says is never believed: the provider is asked.
 */
class PaymentController extends Controller
{
    /**
     * How often in `LIMIT_SECONDS` a payment, and a visitor, may start; and how often a return asks the provider.
     */
    private const int LIMIT = 10;

    private const int LIMIT_SECONDS = 600;

    /**
     * The refusals a buyer is told as they are; the others are about the gateway, and the buyer can do nothing.
     */
    private const array TOLD = ['off', 'closed', 'record_gone', 'starting', 'changed'];

    public function __construct(private readonly Cashier $cashier, private readonly PaymentPage $page) {}

    public function show(string $token): Response
    {
        return $this->page->response($this->find($token));
    }

    public function start(Request $request, string $token): Response
    {
        $payment = $this->find($token);
        $visitor = hash_hmac('sha256', MaskedIp::visitor($request->ip()), (string) config('app.key'));
        $keys = ["hata-payments:start:{$payment->id}", "hata-payments:start-visitor:{$visitor}"];

        if (array_any($keys, fn (string $key): bool => RateLimiter::tooManyAttempts($key, self::LIMIT))) {
            return $this->page->response($payment, error: 'hata::payments.page.too_many', status: 429);
        }

        foreach ($keys as $key) {
            RateLimiter::hit($key, self::LIMIT_SECONDS);
        }

        try {
            $step = $this->cashier->start($payment);
        } catch (PaymentFailed $failure) {
            $told = array_any(self::TOLD, fn (string $reason): bool => $failure->getMessage() === "hata::payments.errors.{$reason}");

            return $this->page->response($payment->refresh(), error: $told ? $failure->getMessage() : 'hata::payments.page.error', status: $failure->unanswered ? 503 : 422);
        }

        return $step instanceof Redirect
            ? redirect()->away($step->url, 303)
            : $this->page->response($payment->refresh(), step: $step);
    }

    public function return(Request $request, string $token): Response
    {
        $payment = $this->completed($request, $token);
        $this->guard($payment);

        $waits = $payment->attempts()->latest('id')->first()?->state === AttemptState::Pending;

        return $this->page->response($payment, waits: $waits);
    }

    /**
     * The service sent the buyer back by POST. What it says is the provider's to read (`CompletesOnReturn`), and is
     * believed no more than an address; the buyer sees the page at the GET.
     */
    public function returnByPost(Request $request, string $token): Response
    {
        return redirect()->to(PaymentAddresses::return($this->completed($request, $token)), 303);
    }

    /**
     * The payment, once its provider was asked what came of it.
     */
    private function completed(Request $request, string $token): Payment
    {
        $payment = Payment::findByToken($token) ?? abort(404);
        $key = "hata-payments:return:{$payment->id}";

        if ($payment->state !== PaymentState::Pending || RateLimiter::tooManyAttempts($key, self::LIMIT)) {
            return $payment;
        }

        RateLimiter::hit($key, self::LIMIT_SECONDS);

        try {
            return $this->cashier->complete($payment, $request);
        } catch (PaymentFailed) {
            // the page says that it waits: a notice or `hata:payments-check` will tell
            return $payment->refresh();
        }
    }

    private function find(string $token): Payment
    {
        $payment = Payment::findByToken($token) ?? abort(404);
        $this->guard($payment);

        return $payment;
    }

    /**
     * In production nobody but who may edit the gateways sees a payment that takes no real money: one paid with test
     * keys, or one that would be. A real one stays when its gateway goes into the test mode.
     */
    private function guard(Payment $payment): void
    {
        $test = $payment->isOpen() ? $payment->gateway->test_mode : $payment->test;

        abort_if($test && app()->isProduction() && ! Gate::allows('payment-gateways.edit'), 404);
    }
}
