{{-- What a payment is (a Placeholder in the side column of PaymentResource). Receives $record. --}}
@php
    $when = fn (?\Carbon\CarbonInterface $time): ?string => $time?->copy()->tz(config('hata.panel.timezone'))->isoFormat('LL, LT');
    $subject = \Hata\Support\Admin\RecordLink::to($record, auth()->user());
    $rows = array_filter([
        'description' => $record->description,
        'gateway' => $record->gateway->name,
        'provider' => app(\Hata\Payments\PaymentProviders::class)->label($record->gateway->type),
        'mode' => $record->mode->label(),
        'locale' => app(\Hata\Support\Localization\ContentLocales::class)->language($record->locale)->native,
        'created_at' => $when($record->created_at),
        'paid_at' => $when($record->paid_at),
        'checked_at' => $when($record->checked_at),
    ], fn (?string $text): bool => $text !== null);
@endphp
<dl class="space-y-3" data-test="payment-details">
    @if ($subject !== null)
        <div>
            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.details.subject') }}</dt>
            <dd class="text-sm break-words">
                @if ($subject['title'] === null)
                    <span class="text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.details.subject_gone') }}</span>
                @elseif ($subject['url'] !== null)
                    <a href="{{ $subject['url'] }}" wire:navigate class="text-accent-content hover:underline" data-test="payment-subject">{{ $subject['title'] }}</a>
                @else
                    <span class="text-zinc-900 dark:text-white">{{ $subject['title'] }}</span>
                @endif
            </dd>
        </div>
    @endif
    @foreach ($rows as $row => $text)
        <div>
            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::payments.details.'.$row) }}</dt>
            <dd class="text-sm break-words text-zinc-900 dark:text-white">{{ $text }}</dd>
        </div>
    @endforeach
</dl>
