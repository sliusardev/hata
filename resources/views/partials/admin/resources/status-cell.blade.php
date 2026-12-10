{{--
    The `status` column of a publishing resource's list (a `Publishable` model): the record's state as a badge,
    Published green, Scheduled blue, Draft grey, as content's list shows it. Receives $record; reads nothing.
--}}
@php
    $recordState = $record->state();
    $recordStateKey = strtolower($recordState->name);
@endphp
<flux:badge
    size="sm"
    :color="match ($recordState) { Hata\Enums\EntryState::Published => 'green', Hata\Enums\EntryState::Scheduled => 'sky', default => 'zinc' }"
    data-test="record-state-{{ $record->getKey() }}"
    data-state="{{ $recordStateKey }}"
>{{ __('hata::content.list.state.'.$recordStateKey) }}</flux:badge>
