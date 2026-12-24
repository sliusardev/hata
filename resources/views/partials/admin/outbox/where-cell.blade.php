{{-- Where a message goes, in its list. Receives $record, an OutgoingSetting with its channels read. --}}
@php
    $message = Hata\Hata::outbox()->message($record->key);
    $names = $record->channels->where('is_active', true)->pluck('name');
@endphp
@if ($message !== null && $message::audience() === Hata\Outbox\Audience::Customer)
    <span class="text-zinc-500 dark:text-zinc-400">{{ __('hata::outbox.to_customer') }}</span>
@elseif ($names->isEmpty())
    <flux:badge color="amber" size="sm" data-test="outbox-nobody">{{ __('hata::outbox.nobody') }}</flux:badge>
@else
    {{ $names->join(', ') }}
@endif
