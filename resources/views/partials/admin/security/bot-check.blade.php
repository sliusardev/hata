{{--
    The check for robots as a visitor sees it, on the State page (a Placeholder). Its answer is tried with the secret at once:
    a site key and a secret of two different widgets are both real, and refuse everybody together.
--}}
@php($tries = app(Hata\Contracts\BotCheck::class) instanceof Hata\Security\Turnstile && auth()->user()?->can('security.manage'))
<div class="space-y-3" data-test="bot-check-preview" @if ($tries) x-data="{ result: '' }" x-on:hata-bot-check="result = await $wire.tryBotCheck($event.detail)" @endif>
    <flux:text>{{ __('hata::security.bot_check.preview') }}</flux:text>
    <div class="max-w-sm">{{ app(Hata\Contracts\BotCheck::class)->widget('preview') }}</div>
    @if ($tries)
        <div role="status">
            <template x-if="result === 'works'">
                <flux:callout icon="check-circle" color="green" :heading="__('hata::security.bot_check.works')" data-test="bot-check-works" />
            </template>
            <template x-if="result === 'refused'">
                <flux:callout icon="exclamation-triangle" color="red" :heading="__('hata::security.bot_check.mismatch')" data-test="bot-check-refused" />
            </template>
            <template x-if="result === 'unknown'">
                <flux:callout icon="exclamation-triangle" color="amber" :heading="__('hata::security.bot_check.unknown')" data-test="bot-check-unknown" />
            </template>
        </div>
    @endif
</div>
