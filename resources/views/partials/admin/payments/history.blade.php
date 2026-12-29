{{--
    What happened to a payment (a Placeholder of PaymentResource), the latest first, at most a hundred lines: what, how much,
    who asked, and the service's code. Two queries: the lines, and the people in them. Receives $record.
--}}
@php
    $events = $record->events()->with('user')->latest('id')->limit(100)->get();
    // money in another currency is told with that currency as its code (`Cashier`), or its number where the service gives one
    $came = fn (\Hata\Models\PaymentEvent $event): bool => in_array($event->type, [\Hata\Payments\PaymentEventType::Held, \Hata\Payments\PaymentEventType::Paid], true);
    $unnamed = fn (\Hata\Models\PaymentEvent $event): bool => $came($event) && preg_match('/\A\d{3}\z/', (string) $event->code) === 1;
    $foreign = fn (\Hata\Models\PaymentEvent $event): bool => $came($event) && $event->code !== $record->currency && in_array($event->code, \Hata\Payments\Currency::codes(), true);
@endphp
<ol class="space-y-4" data-test="payment-history">
    @foreach ($events as $event)
        <li class="flex gap-3">
            <span @class(['mt-1.5 size-2 shrink-0 rounded-full', match ($event->type) {
                \Hata\Payments\PaymentEventType::Paid => 'bg-green-500',
                \Hata\Payments\PaymentEventType::Held => 'bg-blue-500',
                \Hata\Payments\PaymentEventType::Failed, \Hata\Payments\PaymentEventType::Flagged, \Hata\Payments\PaymentEventType::CaptureRefused, \Hata\Payments\PaymentEventType::ReleaseRefused, \Hata\Payments\PaymentEventType::RefundRefused => 'bg-red-500',
                default => 'bg-zinc-300 dark:bg-zinc-600',
            }]) aria-hidden="true"></span>
            <div class="min-w-0">
                <p class="text-sm text-zinc-900 dark:text-white">
                    {{ $event->type->label() }}@if ($event->amount !== null && ! $unnamed($event))<span class="tabular-nums">: {{ \Hata\Payments\Currency::format($event->amount, $foreign($event) ? $event->code : $record->currency, app()->getLocale()) }}</span>@endif
                </p>
                <p class="text-xs break-words text-zinc-500 dark:text-zinc-400">
                    {{ implode(' · ', array_filter([
                        $event->created_at?->copy()->tz(config('hata.panel.timezone'))->isoFormat('ll, LTS'),
                        $event->user_id === null ? null : ($event->user?->name ?? __('hata::payments.history.user_gone')),
                        match (true) {
                            $event->code === null, $foreign($event) => null,
                            $event->type === \Hata\Payments\PaymentEventType::Flagged => \Hata\Payments\PaymentFlag::tryFrom($event->code)?->label() ?? $event->code,
                            default => __('hata::payments.history.code', ['code' => $event->code]),
                        },
                    ])) }}
                </p>
            </div>
        </li>
    @endforeach
</ol>
