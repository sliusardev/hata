{{--
    The strip over a page only an editor sees: a draft, a scheduled record, or any page of a language that is switched
    off; a content record's and a resource record's alike. Receives $preview, $languageOff, $editUrl, $state (the
    record's EntryState, null for a record that is not published or drafted) and $publishedAt (its moment when
    scheduled).
--}}
@if ($preview)
    <x-hata::site.strip test="preview-strip" modifier="draft">
        <p>
            <span class="font-semibold">
                @if ($languageOff && ($state ?? Hata\Enums\EntryState::Published) === Hata\Enums\EntryState::Published)
                    {{ __('hata::content.public.language_off') }}
                @elseif (($state ?? null) === Hata\Enums\EntryState::Scheduled)
                    {{ __('hata::content.public.scheduled', ['date' => $publishedAt->tz(config('hata.panel.timezone'))->isoFormat('LLL')]) }}
                @else
                    {{ __('hata::content.public.draft') }}
                @endif
            </span>
            <span class="text-amber-800 dark:text-amber-300">· {{ __('hata::content.public.preview_note') }}</span>
        </p>
        @if ($editUrl !== null)
            <a href="{{ $editUrl }}" class="font-medium underline underline-offset-2">{{ __('hata::content.public.edit') }}</a>
        @endif
    </x-hata::site.strip>
@endif
