<?php

namespace Hata\Http\Controllers;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentProviders;
use Hata\Payments\ReceivesNotices;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Where the payment services tell of their payments. Outside the `web` group. What is not proven to be the service's own
 * changes nothing; an answer of 503 asks the service to tell it again.
 */
class PaymentNoticeController extends Controller
{
    private const int MAX_BYTES = 64 * 1024;

    public function __invoke(Request $request, PaymentProviders $providers, Cashier $cashier, string $gatewayKey): Response
    {
        if ((int) $request->headers->get('Content-Length') > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES) {
            return new Response(status: 413);
        }

        $gateway = PaymentGateway::query()->where('key', $gatewayKey)->first();
        $provider = $gateway === null ? null : $providers->provider($gateway->type);

        if ($gateway === null || ! $provider instanceof ReceivesNotices) {
            return new Response(status: 404);
        }

        try {
            $settings = $gateway->providerSettings();
            $notice = $provider->notice($request, $settings);
        } catch (PaymentFailed $failure) {
            return new Response(status: $failure->unanswered ? 503 : 403);
        } catch (DecryptException) {
            return new Response(status: 503);
        } catch (Throwable $exception) {
            // its text may hold a key or a card
            Log::warning('A notice of a payment provider could not be read.', ['gateway' => $gateway->id, 'exception' => $exception::class]);

            return new Response(status: 503);
        }

        if ($notice === null) {
            return new Response;
        }

        try {
            $cashier->apply($gateway, $notice);
        } catch (PaymentFailed) {
            // no such attempt; one of another gateway is heard: a service account may serve several, and tells each
            return new Response(status: self::isKnown($notice) ? 200 : 404);
        }

        return $provider->acknowledge($notice, $settings);
    }

    private static function isKnown(Notice $notice): bool
    {
        return $notice->reference !== null && PaymentAttempt::query()->where('reference', $notice->reference)->exists();
    }
}
