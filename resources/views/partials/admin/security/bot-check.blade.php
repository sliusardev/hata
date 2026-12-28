{{-- The check for robots as a visitor sees it, on the State page (a Placeholder): a wrong site key shows here first. --}}
<div class="space-y-3" data-test="bot-check-preview">
    <flux:text>{{ __('hata::security.bot_check.preview') }}</flux:text>
    <div class="max-w-sm">{{ app(Hata\Contracts\BotCheck::class)->widget('preview') }}</div>
</div>
