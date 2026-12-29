{{--
    Paddle's checkout over the payment's page (payments/page). Receives $transaction, $token (the client-side token, made
    for the browser), $sandbox, $locale (null: the browser's) and $returnUrl. The button opens it again once closed.
--}}
<button type="button" id="hata-paddle-pay" class="w-full cursor-pointer rounded-lg bg-zinc-900 px-5 py-3 font-semibold text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">{{ __('hata::payments.page.continue') }}</button>
<script src="https://cdn.paddle.com/paddle/v2/paddle.js"></script>
<script>
    (function () {
        @if ($sandbox)
            Paddle.Environment.set('sandbox');
        @endif
        Paddle.Initialize({ token: @js($token) });

        var open = function () {
            var settings = { successUrl: @js($returnUrl), showAddDiscounts: false, allowDiscountRemoval: false };
            @if ($locale !== null)
                settings.locale = @js($locale);
            @endif
            Paddle.Checkout.open({ transactionId: @js($transaction), settings: settings });
        };

        document.getElementById('hata-paddle-pay').addEventListener('click', open);
        open();
    })();
</script>
