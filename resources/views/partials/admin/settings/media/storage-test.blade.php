{{--
    Site settings → Media (a Placeholder of MediaSettingsPage, in the S3 card): "Test connection" with the values in
    the form, saved or not, and its last result (`storageTest`, cleared when a connection field changes).
--}}
<div class="space-y-4">
    @if ($this->storageTest !== null)
        <flux:callout
            :icon="$this->storageTest['ok'] ? 'check-circle' : 'exclamation-triangle'"
            :variant="$this->storageTest['ok'] ? 'success' : 'danger'"
            data-test="storage-test-result"
        >
            <flux:callout.text>{{ $this->storageTest['message'] }}</flux:callout.text>
        </flux:callout>
    @endif

    <flux:button type="button" variant="ghost" icon="signal" wire:click="testStorageConnection" data-test="test-storage-button">
        {{ __('hata::site_settings.media.storage.test') }}
    </flux:button>
</div>
