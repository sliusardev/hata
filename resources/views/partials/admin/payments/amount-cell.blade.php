{{-- The sum of a payment and, under it, what was given back (PaymentResource::table()). Receives $record. --}}
@php
    $sum = fn (int $amount): string => \Hata\Payments\Currency::format($amount, $record->currency, app()->getLocale());
@endphp
<span class="block whitespace-nowrap tabular-nums text-zinc-900 dark:text-white">{{ $sum($record->amount) }}</span>
@if ($record->refunded_amount > 0)
    <span class="block whitespace-nowrap text-xs tabular-nums text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.refunded', ['sum' => $sum($record->refunded_amount)]) }}</span>
@endif
