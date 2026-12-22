{{--
    Under a form's list of channels (a Placeholder of FormResource): what to do when the site has none, and the way to
    their page for who may open it.
--}}
<flux:text data-test="form-channels-note">
    @if (! \Hata\Models\InboxChannel::query()->exists())
        {{ __('hata::inbox.channels.empty.text') }}
    @endif
    @can('form-channels.view')
        <flux:link :href="route('admin.form-channels.index')" wire:navigate data-test="form-channels-link">{{ __('hata::inbox.forms.channels_open') }}</flux:link>
    @endcan
</flux:text>
