{{--
    "View on site" in a list row's "⋮" menu, shared by the content list and a resource's: the item to the record's
    page (in a new tab by default), or, when its language is switched off, the note saying so in its place. The caller
    shows it for a public record only.

    `url`, `language-on` (false: the note), `label` and `icon` (content's "View on site" and arrow by default; a
    resource's row action passes its own, so a site's modify() applies), `new-tab`, `test` and `note-test` (the
    `data-test` of the item and the note). Other attributes (a `wire:key`) go on the item or the note.
--}}
@props([
    'url',
    'languageOn' => true,
    'label' => null,
    'icon' => 'arrow-top-right-on-square',
    'newTab' => true,
    'test' => 'view-on-site',
    'noteTest' => 'language-off-note',
])

@if ($languageOn)
    <flux:menu.item :icon="$icon" :href="$url" :target="$newTab ? '_blank' : null" data-test="{{ $test }}" {{ $attributes }}>{{ $label ?? __('hata::content.list.actions.view') }}</flux:menu.item>
@else
    <p {{ $attributes->class('max-w-60 px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-400') }} data-test="{{ $noteTest }}">{{ __('hata::content.form.language_off') }}</p>
@endif
