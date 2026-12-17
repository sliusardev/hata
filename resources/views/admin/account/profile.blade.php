{{--
    The account's Profile page (Hata\Livewire\Account\ProfilePage): the shared page header with Save, the page's form
    (the name and address section with the `profile` form cards around it, partials/admin/forms/form), then the
    delete-account card.
--}}
<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()" :description="__('hata::settings.profile.description')">
        <x-slot:actions>
            <flux:button type="submit" form="page-form" variant="primary" wire:loading.attr="disabled" wire:target="save" data-test="save-page">{{ __('hata::forms.save') }}</flux:button>
        </x-slot:actions>
    </x-hata::admin.page-header>

    {{ $this->form }}

    <livewire:hata::settings.delete-user-form />
</x-hata::admin.content>
