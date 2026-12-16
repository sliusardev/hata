{{-- The row action `view` of a resource's list (Hata\Support\Resources\ViewOnSite): the action's own label, icon, new tab and url (`Resource::getPublicUrl()` by default, read once), drawn only when the url is an address (the record's own resource's, `recordResource()`, on a group's list); the language-off note in its place in a switched-off language. Receives `record`, `context`, `action` and `wireKey`. --}}
@php($viewUrl = ($action->url)($record, $context))
@if ($viewUrl !== '')
    <x-hata::admin.view-on-site-item
        :url="$viewUrl"
        :language-on="$context->resource === null || Hata\Support\Resources\ViewOnSite::rowLanguageOn($context->resource->recordResource($record), $record)"
        :label="Hata\Support\Translation\VendorTranslations::label($action->label)"
        :icon="$action->icon"
        :new-tab="$action->newTab"
        :test="'view-record-'.$record->getKey()"
        :note-test="'language-off-note-'.$record->getKey()"
        wire:key="{{ $wireKey }}"
    />
@endif
