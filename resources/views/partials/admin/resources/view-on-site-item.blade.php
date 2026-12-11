{{-- The row action `view` of a resource's list (Hata\Support\Resources\ViewOnSite::forRow()): "View on site" for a public record, the language-off note in a switched-off language. Receives `record`, `context` and `action`. --}}
@php($viewOnSite = $context->resource !== null ? Hata\Support\Resources\ViewOnSite::forRow($context->resource, $record) : null)
@if ($viewOnSite?->url !== null)
    <x-hata::admin.view-on-site-item :url="$viewOnSite->url" :language-on="$viewOnSite->languageOn" :test="'view-record-'.$record->getKey()" :note-test="'language-off-note-'.$record->getKey()" />
@endif
