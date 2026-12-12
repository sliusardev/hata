{{--
    The Media tab of Site settings (Hata\Livewire\Admin\Settings\MediaSettingsPage): the shared page (header and form),
    then the dialog that asks before a save moves where existing s3 files are looked up ("Save anyway" saves again).
--}}
<div>
    @include('hata::partials.admin.page')

    <x-hata::confirm-modal
        wire:model.self="showS3ChangeModal"
        :heading="__('hata::site_settings.media.storage.change_heading')"
        :confirm-label="__('hata::site_settings.media.storage.change_confirm')"
        confirm-action="confirmS3Change"
    >
        {{ __('hata::site_settings.media.storage.change_body') }}
    </x-hata::confirm-modal>
</div>
