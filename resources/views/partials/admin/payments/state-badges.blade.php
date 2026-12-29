{{--
    Where a payment stands (the list's column and the card): its state, and beside it a test, why a person must look at it,
    and what the service was asked and has not confirmed. Receives $record.
--}}
<span class="flex flex-wrap items-center gap-1.5 xl:flex-nowrap">
    <flux:badge size="sm" :color="$record->state->color()" data-test="payment-state">{{ $record->state->label() }}</flux:badge>
    @if ($record->flag !== null)
        <flux:badge size="sm" color="red" icon="exclamation-triangle" data-test="payment-flag">{{ $record->flag->label() }}</flux:badge>
    @endif
    @if ($record->operation !== null)
        <flux:badge size="sm" color="amber" icon="clock" data-test="payment-operation">{{ $record->operation->label() }}</flux:badge>
    @endif
    @if ($record->test)
        <flux:badge size="sm" color="zinc" data-test="payment-test">{{ __('hata::payments.test_mark') }}</flux:badge>
    @endif
</span>
