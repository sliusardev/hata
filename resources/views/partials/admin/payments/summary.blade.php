{{--
    The first card of a payment (a Placeholder of PaymentResource): the sum, where it stands, what was taken and given back,
    what a person must know, and the link to send while it can be paid. Receives $record.
--}}
@php
    $sum = fn (int $amount): string => \Hata\Payments\Currency::format($amount, $record->currency, app()->getLocale());
    $when = fn (\Carbon\CarbonInterface $time): string => $time->copy()->tz(config('hata.panel.timezone'))->isoFormat('LL, LT');
    $money = array_filter([
        'captured' => $record->captured_amount,
        'refunded' => $record->refunded_amount,
        'kept' => $record->refunded_amount > 0 ? $record->captured_amount - $record->refunded_amount : 0,
    ]);
    $link = $record->isOpen() ? hata_payment_url($record) : null;
@endphp
<div class="space-y-5" data-test="payment-summary">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <p class="text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $sum($record->amount) }}</p>
        @include('hata::partials.admin.payments.state-badges')
    </div>

    @if ($record->flag !== null)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$record->flag->label()" :text="__('hata::payments.flag_help.'.$record->flag->value)" data-test="payment-flag-help" />
    @endif

    @if ($record->operation !== null)
        <flux:callout variant="warning" icon="clock" :heading="$record->operation->label()" :text="__('hata::payments.asked_text')" />
    @endif

    @if ($record->state === \Hata\Payments\PaymentState::Held && $record->held_until !== null)
        <flux:callout color="blue" icon="lock-closed" :text="__('hata::payments.held_until', ['date' => $when($record->held_until)])" data-test="payment-held-until" />
    @endif

    @if ($money !== [])
        <dl class="flex flex-wrap gap-x-8 gap-y-3" data-test="payment-money">
            @foreach ($money as $name => $amount)
                <div>
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.money.'.$name) }}</dt>
                    <dd class="font-medium tabular-nums text-zinc-900 dark:text-white">{{ $sum($amount) }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($link !== null)
        <div class="space-y-2" data-test="payment-link">
            <flux:heading>{{ __('hata::payments.link.label') }}</flux:heading>
            <div class="flex flex-wrap gap-2 sm:flex-nowrap">
                <flux:input readonly :value="$link" :aria-label="__('hata::payments.link.label')" class="min-w-0 flex-1" x-on:focus="$event.target.select()" />
                <x-hata::admin.copy-button :text="$link" :label="__('hata::common.copy.action')" size="base" />
            </div>
            <flux:text size="sm">{{ __($record->gateway->is_active && \Hata\Hata::features()->active('payments') ? 'hata::payments.link.hint' : 'hata::payments.link.off') }}</flux:text>
        </div>
    @endif
</div>
