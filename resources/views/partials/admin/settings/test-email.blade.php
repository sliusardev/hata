{{--
    Site settings → Email (a Placeholder of MailSettingsPage): "Send a test email" with its hint. It sends with the
    saved settings, not the unsaved form (MailSettingsPage::sendTestEmail()).
--}}
<div class="flex flex-wrap items-center justify-between gap-4">
    <flux:text size="sm" class="max-w-prose flex-1">{{ __('hata::site_settings.mail.send_test_hint') }}</flux:text>
    <flux:button type="button" size="sm" icon="paper-airplane" wire:click="sendTestEmail" data-test="send-test-email-button">
        {{ __('hata::site_settings.mail.send_test') }}
    </flux:button>
</div>
