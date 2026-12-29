<?php

namespace Hata\Http\Controllers;

use Hata\Models\PaymentAttempt;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentAddresses;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentPage;
use Hata\Payments\PaymentProviders;
use Hata\Payments\TestProvider;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page of the test provider, where a service of its own would be: "Pay" and "Refuse". Never in production.
 */
class PaymentTestController extends Controller
{
    public function __construct(private readonly PaymentProviders $providers, private readonly Cashier $cashier) {}

    public function show(PaymentPage $page, string $reference): Response
    {
        [$attempt] = $this->find($reference);

        return $page->response($attempt->payment, step: $attempt->nextStep() ?? abort(404));
    }

    public function answer(Request $request, string $reference): Response
    {
        [$attempt, $provider] = $this->find($reference);

        try {
            $notice = match ($request->input('answer')) {
                'pay' => $provider->pay($reference),
                'refuse' => $provider->refuse($reference),
                default => abort(404),
            };
            $this->cashier->apply($attempt->payment->gateway, $notice);
        } catch (PaymentFailed) {
            // answered before: the page of the payment shows what came of it
            return redirect()->to(PaymentAddresses::page($attempt->payment), 303);
        }

        return redirect()->to(PaymentAddresses::return($attempt->payment), 303);
    }

    /**
     * @return array{PaymentAttempt, TestProvider}
     */
    private function find(string $reference): array
    {
        $provider = app()->isProduction() ? null : $this->providers->provider(TestProvider::type());
        $attempt = PaymentAttempt::query()->where('reference', $reference)->first();

        abort_unless($provider instanceof TestProvider && $attempt?->payment->gateway->type === TestProvider::type(), 404);

        return [$attempt, $provider];
    }
}
