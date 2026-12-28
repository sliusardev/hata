{{-- Whether the mail goes, and what waits, by kind (a Placeholder of SecurityStatePage). --}}
@php
    $mailPause = app(\Hata\Security\MailPause::class);
    $pause = $mailPause->state();
    $waiting = $mailPause->waiting();
    $since = $pause === null ? null : $pause['since']->tz(config('hata.panel.timezone'))->isoFormat('LL, LT');
    $by = $pause === null || $pause['by'] === null ? null : \Hata\Hata::userModel()::query()->whereKey($pause['by'])->first()?->name;
@endphp
<div class="space-y-3" data-test="mail-state">
    <flux:callout :color="$pause === null ? 'green' : 'red'" :icon="$pause === null ? 'check-circle' : 'pause-circle'">
        <flux:callout.heading>{{ __($pause === null ? 'hata::security.state.sending' : 'hata::security.state.paused') }}</flux:callout.heading>
        @if ($pause !== null)
            <flux:callout.text>{{ $by === null ? __('hata::security.state.since', ['time' => $since]) : __('hata::security.state.since_by', ['time' => $since, 'name' => $by]) }}</flux:callout.text>
        @endif
    </flux:callout>
    @if ($waiting !== [])
        @include('hata::partials.admin.security.kinds', ['heading' => __('hata::security.state.waiting'), 'kinds' => $waiting])
    @endif
</div>
