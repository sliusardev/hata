{{-- Recent changes (Hata\Widgets\RecentChangesWidget): Draft, or Published on a type that publishes. --}}
@if ($record->status === \Hata\Enums\EntryStatus::Draft)
    <flux:badge size="sm" color="amber" inset="top bottom">{{ __('hata::dashboard.widgets.recent_changes.draft') }}</flux:badge>
@elseif ($record->type()->supports('publication'))
    <flux:badge size="sm" color="green" inset="top bottom">{{ __('hata::dashboard.widgets.recent_changes.published') }}</flux:badge>
@endif
