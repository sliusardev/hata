{{--
    "View on site" in the header of a record's edit page, shared by content's form and a resource's: the button to the
    record's page in a new tab, labelled "View on site" for a public record or "Preview" for one only an editor may
    open, and before it the note that the record's language is switched off. The caller decides what shows.

    `url` (null: no button), `public` (the label), `language-on` (false: the note), `test` and `note-test` (the
    `data-test` of the button and the note).
--}}
@props([
    'url' => null,
    'public' => false,
    'languageOn' => true,
    'test' => 'view-on-site',
    'noteTest' => 'language-off-note',
])

@unless ($languageOn)
    <flux:text class="max-w-64 text-xs" data-test="{{ $noteTest }}">{{ __('hata::content.form.language_off') }}</flux:text>
@endunless
@if ($url !== null)
    <flux:button :href="$url" target="_blank" icon:trailing="arrow-top-right-on-square" data-test="{{ $test }}">
        {{ $public ? __('hata::content.form.view') : __('hata::content.form.preview') }}
    </flux:button>
@endif
