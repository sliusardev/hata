{{--
    The letters that could not be sent (a Placeholder of SecurityStatePage, drawn while there are any). Its buttons are the
    page's own actions `retryFailed` and `deleteFailed`.
--}}
<div class="space-y-3" data-test="failed-letters">
    <flux:text>{{ __('hata::security.failed.text') }}</flux:text>
    @include('hata::partials.admin.security.kinds', ['heading' => __('hata::security.failed.kinds'), 'kinds' => app(\Hata\Security\MailPause::class)->failed()])
    @can('security.manage')
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="arrow-path" wire:click="mountAction('retryFailed', {}, { placement: 'header' })" data-test="retry-failed">{{ __('hata::security.failed.retry') }}</flux:button>
            <flux:button size="sm" variant="danger" icon="trash" wire:click="mountAction('deleteFailed', {}, { placement: 'header' })" data-test="delete-failed">{{ __('hata::security.failed.delete') }}</flux:button>
        </div>
    @endcan
</div>
