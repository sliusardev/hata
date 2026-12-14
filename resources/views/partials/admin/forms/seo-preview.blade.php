{{--
    The search result preview (Hata\Forms\Components\SeoPreview), drawn as a Placeholder's view inside a form's Alpine
    component (`adminForm`): the address (`seoAddress()`), the title and the description, read from the form's state
    as the editor types (`seoValue()`), with no request. Receives $field and $record; the site name is the record's
    language's.
--}}
@php
    $siteName = Hata\Support\Seo\SiteName::for($record?->getAttribute('locale'));
    $titleExpression = '(seoValue('.Illuminate\Support\Js::from($field->titleField).')'
        .' || ['.($field->titleFallback !== null ? 'seoValue('.Illuminate\Support\Js::from($field->titleFallback).')' : "''").', '.Illuminate\Support\Js::from($siteName).'].filter((part) => part !== \'\').join(\' - \'))';
    $descriptionExpression = '(seoValue('.Illuminate\Support\Js::from($field->descriptionField).')'
        .($field->descriptionFallback !== null ? ' || seoValue('.Illuminate\Support\Js::from($field->descriptionFallback).')' : '')
        .' || '.Illuminate\Support\Js::from(__('hata::content.form.seo.no_description')).')';
@endphp
<div class="rounded-lg bg-zinc-50 p-4 dark:bg-white/5" aria-hidden="true" data-test="seo-preview">
    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400" x-text="seoAddress()"></div>
    <div class="mt-0.5 truncate text-base text-accent-content" x-text="{{ $titleExpression }}"></div>
    <div class="mt-0.5 line-clamp-2 text-sm text-zinc-600 dark:text-zinc-400" x-text="{{ $descriptionExpression }}"></div>
</div>
