{{-- The tries to pay (a Placeholder of PaymentResource), the latest first. Receives $record. --}}
@php
    $sum = fn (int $amount): string => \Hata\Payments\Currency::format($amount, $record->currency, app()->getLocale());
    $attempts = $record->attempts->sortByDesc('id');
@endphp
@if ($attempts->isEmpty())
    <flux:text>{{ __('hata::payments.attempts.empty') }}</flux:text>
@else
    <ul class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="payment-attempts">
        @foreach ($attempts as $attempt)
            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" :color="$attempt->state->color()">{{ $attempt->state->label() }}</flux:badge>
                        <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $attempt->created_at?->copy()->tz(config('hata.panel.timezone'))->isoFormat('ll, LT') }}</span>
                    </div>
                    @if ($attempt->external_id !== null)
                        <p class="text-xs break-all text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.attempts.external_id', ['id' => $attempt->external_id]) }}</p>
                    @endif
                </div>
                <div class="text-end text-sm tabular-nums">
                    <p class="text-zinc-900 dark:text-white">{{ $sum($attempt->amount) }}</p>
                    @if ($attempt->charged_amount !== null && $attempt->charged_amount !== $attempt->amount)
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.attempts.charged', ['sum' => $sum($attempt->charged_amount)]) }}</p>
                    @endif
                    @if ($attempt->refunded_amount > 0)
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.refunded', ['sum' => $sum($attempt->refunded_amount)]) }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
