{{--
    The page of one payment (PaymentPage): the sum, what it is for, where it stands and "Pay". Receives $payment, $sum
    (written out), $state (a key of hata::payments.page.states), $canPay, $step (a FormPost or a ProviderView the
    provider asked for, else null), $error (a translation key or null) and $returnUrl (the record's page or null). Not
    indexed and not stored.
--}}
@extends('hata::layouts.site')

@section('content')
    <div class="mx-auto max-w-md">
        <h1 class="text-3xl font-semibold leading-tight tracking-tight text-zinc-900 dark:text-white">{{ __('hata::payments.page.title') }}</h1>

        <div class="mt-6 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700 sm:p-6">
            @if ($payment->test)
                <p class="mb-4 rounded-lg bg-amber-100 px-3 py-2 text-sm text-amber-900 dark:bg-amber-900/40 dark:text-amber-100" data-test="payment-test">{{ __('hata::payments.page.test') }}</p>
            @endif

            <p class="break-words text-zinc-600 dark:text-zinc-300">{{ $payment->description }}</p>
            <p class="mt-1 text-3xl font-semibold text-zinc-900 dark:text-white">{{ $sum }}</p>

            @if ($error !== null)
                <p class="mt-4 text-red-700 dark:text-red-300" role="alert" data-test="payment-error">{{ __($error) }}</p>
            @elseif ($step === null)
                <p class="mt-4 text-zinc-600 dark:text-zinc-300" role="status" data-test="payment-{{ $state }}">{{ __("hata::payments.page.states.{$state}") }}</p>
            @endif

            @if ($step instanceof Hata\Payments\FormPost)
                <form action="{{ $step->url }}" method="post" id="hata-payment-form" class="mt-6">
                    @foreach ($step->fields as $name => $value)
                        @if (is_array($value))
                            @foreach ($value as $item)
                                <input type="hidden" name="{{ $name }}[]" value="{{ $item }}" />
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}" />
                        @endif
                    @endforeach
                    <button type="submit" class="w-full cursor-pointer rounded-lg bg-zinc-900 px-5 py-3 font-semibold text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">{{ __('hata::payments.page.continue') }}</button>
                </form>
                <script>HTMLFormElement.prototype.submit.call(document.getElementById('hata-payment-form'));</script>
            @elseif ($step instanceof Hata\Payments\ProviderView)
                <div class="mt-6">
                    @include($step->view, $step->viewData)
                </div>
            @elseif ($canPay)
                <form action="{{ hata_payment_url($payment) }}" method="post" class="mt-6">
                    @csrf
                    <button type="submit" class="w-full cursor-pointer rounded-lg bg-zinc-900 px-5 py-3 font-semibold text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200" data-test="payment-pay">{{ __('hata::payments.page.pay') }}</button>
                </form>
            @endif
        </div>

        <p class="mt-6"><a href="{{ $returnUrl ?? home_url() }}" class="underline">{{ __($returnUrl === null ? 'hata::payments.page.home' : 'hata::payments.page.back') }}</a></p>
    </div>
@endsection
