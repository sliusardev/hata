{{--
    "View on site" in a list row's "⋮" menu, shared by the content list and a resource's: the item to the record's
    page in a new tab, or, when its language is switched off, the note saying so in its place. The caller shows it
    for a public record only.

    `url`, `language-on` (false: the note), `test` and `note-test` (the `data-test` of the item and the note).
--}}
@props([
    'url',
    'languageOn' => true,
    'test' => 'view-on-site',
    'noteTest' => 'language-off-note',
])

@if ($languageOn)
    <flux:menu.item icon="arrow-top-right-on-square" :href="$url" target="_blank" data-test="{{ $test }}">{{ __('hata::content.list.actions.view') }}</flux:menu.item>
@else
    <p class="max-w-60 px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="{{ $noteTest }}">{{ __('hata::content.form.language_off') }}</p>
@endif
