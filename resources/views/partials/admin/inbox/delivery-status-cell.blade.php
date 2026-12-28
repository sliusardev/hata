{{--
    How a delivery stands (DeliveriesRelationManager): the state, when, how many attempts, and why the last one failed. Below
    md, where the target has no column, it stands here too. Receives $record.
--}}
@php
    $shown = fn (?\Carbon\CarbonInterface $time): ?string => $time?->copy()->tz(config('hata.panel.timezone'))->isoFormat('ll, LT');
    $notes = array_filter([
        $record->status === \Hata\Enums\DeliveryStatus::Sent ? $shown($record->sent_at) : null,
        $record->attempts > 1 ? trans_choice('hata::inbox.deliveries.attempts', $record->attempts) : null,
        $record->status === \Hata\Enums\DeliveryStatus::Pending && $record->next_attempt_at !== null && $record->error !== null ? __('hata::inbox.deliveries.next', ['time' => $shown($record->next_attempt_at)]) : null,
    ]);
    $error = $record->errorText();
@endphp
<div class="space-y-1 whitespace-normal">
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <flux:badge size="sm" :color="$record->status->color()">{{ $record->status->label() }}</flux:badge>
        @if ($notes !== [])
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ implode(' · ', $notes) }}</span>
        @endif
    </div>
    @if ($record->target !== null)
        <span class="block text-xs break-all text-zinc-500 md:hidden dark:text-zinc-400">{{ $record->target }}</span>
    @endif
    @if ($error !== null)
        <span class="block max-w-md text-xs break-words text-red-600 dark:text-red-400" data-test="delivery-error">{{ $error }}</span>
    @endif
</div>
