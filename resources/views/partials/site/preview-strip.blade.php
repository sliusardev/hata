{{--
    The strip over a page only an editor sees: a draft, a scheduled record, or any page of a language that is switched
    off; a content record's and a resource record's alike. Reads the page's $previewNote (its words, ready, null for a
    page every visitor sees: Hata\Support\PublicSite\PreviewNote) and $editUrl. Makes no query.
--}}
@if (($previewNote ?? null) !== null)
    <x-hata::site.strip test="preview-strip" modifier="draft">
        <p>
            <span class="font-semibold">{{ $previewNote }}</span>
            <span class="text-amber-800 dark:text-amber-300">· {{ __('hata::content.public.preview_note') }}</span>
        </p>
        @if (($editUrl ?? null) !== null)
            <a href="{{ $editUrl }}" class="font-medium underline underline-offset-2">{{ __('hata::content.public.edit') }}</a>
        @endif
    </x-hata::site.strip>
@endif
