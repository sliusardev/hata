{{--
    The step of the test provider, inside the payment's page (payments/page): "Pay" and "Refuse", as the page of a real
    service would have. Receives $reference, the attempt's. Never drawn in production.
--}}
<p class="text-zinc-600 dark:text-zinc-300">{{ __('hata::payments.test.text') }}</p>
<form action="{{ route('payments.test', ['reference' => $reference]) }}" method="post" class="mt-4 flex flex-wrap gap-3">
    @csrf
    <button type="submit" name="answer" value="pay" class="flex-1 cursor-pointer rounded-lg bg-zinc-900 px-5 py-3 font-semibold text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">{{ __('hata::payments.test.pay') }}</button>
    <button type="submit" name="answer" value="refuse" class="flex-1 cursor-pointer rounded-lg border border-zinc-300 px-5 py-3 font-semibold text-zinc-900 hover:bg-zinc-100 dark:border-zinc-600 dark:text-white dark:hover:bg-zinc-800">{{ __('hata::payments.test.refuse') }}</button>
</form>
