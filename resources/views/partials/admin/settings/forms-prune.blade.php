{{--
    Site settings → Forms (a Placeholder of FormsSettingsPage): how many messages the next run of `hata:forms-prune` deletes
    with the saved settings, or would delete were it on, and that it needs the scheduler.
--}}
@php
    $months = max(1, (int) config('hata.forms.retention_months'));
    $isOn = config('hata.forms.prune') === true;
    $old = app(\Hata\Inbox\Messages::class)->olderThan($months)->count();
@endphp
<flux:callout icon="information-circle" :color="$isOn && $old > 0 ? 'amber' : 'zinc'" data-test="forms-prune-count">
    <flux:callout.heading>{{ trans_choice('hata::site_settings.forms.'.($isOn ? 'will_delete' : 'would_delete'), $old, ['months' => $months]) }}</flux:callout.heading>
    <flux:callout.text>{{ __('hata::site_settings.forms.cron') }}</flux:callout.text>
</flux:callout>
