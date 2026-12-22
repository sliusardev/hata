{{-- A form's address, for the `action` of an HTML form (a Placeholder of FormResource). Receives $record, saved. --}}
<div class="flex flex-wrap gap-2 sm:flex-nowrap">
    <flux:input readonly :value="$record->url()" :aria-label="__('hata::inbox.forms.fields.address')" class="min-w-0 flex-1" x-on:focus="$event.target.select()" data-test="form-address" />
    <x-hata::admin.copy-button :text="$record->url()" :label="__('hata::common.copy.action')" size="base" />
</div>
