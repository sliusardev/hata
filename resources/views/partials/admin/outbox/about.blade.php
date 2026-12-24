{{-- Whom a message is for and what it tells of. Receives $record, an OutgoingSetting. --}}
@php($message = $record === null ? null : Hata\Hata::outbox()->message($record->key))
@if ($message !== null)
    <div class="space-y-2" data-test="outbox-about">
        <flux:badge size="sm">{{ __('hata::outbox.audience.'.$message::audience()->value) }}</flux:badge>
        @if ($message->description() !== null)
            <flux:text>{{ $message->description() }}</flux:text>
        @endif
    </div>
@endif
