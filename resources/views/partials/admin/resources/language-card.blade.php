{{--
    The language card of a translatable resource's form (Hata\Livewire\Admin\ResourceFormPage), in the side column, on
    a site with more than one content language. Receives $card (the card's classes), $record (the saved record or
    null), $source (a new translation's source or null) and $readOnly.

    A new record of its own chooses its language among the switched-on ones (`locale`, which its relationships follow),
    but one tied to a translatable parent from its relation manager shows the parent's, fixed (`tiedLocale()`);
    a new translation shows its own, fixed; a saved record may move to a switched-on language its group lacks (the
    select of `moveChoices()`, the move happens on Save; decision 63), else shows its own, fixed. Then
    a row per other language (partials/admin/translations/rows): the translation with its state, "Unlink", or
    "Choose" and "Create" (an empty form, or a copy) for a missing one; "Unlink this record" when its group has
    another. The `locale` error of a save (the language just taken or switched off) is shown here, the card drawn open.
    The card starts folded (owner 2026-12-17), its heading showing the language and the translations' count, and is
    kept folded or open in the browser (`Resource::collapsibleSideCards()`). With $inModal (`Resource::languagePlacement()`
    `modal`, partials/admin/resources/side-modal) it is drawn in the header's flyout, without its frame or folding.
--}}
@php
    $inModal ??= false;
    $language = $this->language();
    $slots = $this->translationSlots;
    // a new record tied to a translatable parent takes the parent's language, shown fixed
    $choosing = $record === null && $source === null && ! $readOnly && $this->tiedLocale() === null;
    $moving = $record !== null ? $this->moveChoices() : [];
    $languageOff = ! app(Hata\Support\Localization\ContentLocales::class)->isActive($language->code);
    $present = collect($slots)->filter(fn ($slot) => $slot->state !== 'missing')->count();
@endphp

<x-hata::admin.collapsible-card
    :heading="__('hata::content.form.language.title')"
    :spacing="3"
    :collapsible="! $inModal && $this->resource->collapsibleSideCards()"
    collapsed
    :store-key="$this->collapseStoreKey('language')"
    :error-keys="$errors->has('locale') ? ['locale'] : []"
    :class="$inModal ? null : $card.' p-5'"
    wire:key="translations-card"
    data-test="translations-card"
>
    <x-slot:aside>
        {{-- folded, the heading still says which language the record is in, and how many translations it has --}}
        <span class="flex shrink-0 items-center gap-2" data-test="translations-card-summary">
            <span @class(['text-xs font-semibold uppercase', 'opacity-60' => $languageOff])>{{ $language->code }}</span>
            @if ($slots !== [])
                <span aria-hidden="true">·</span>
                <span class="text-xs">{{ __('hata::content.list.translations_summary', ['count' => $present, 'total' => count($slots)]) }}</span>
            @endif
        </span>
    </x-slot:aside>

    @if ($choosing)
        <div class="mb-4">
            <x-hata::admin.searchable-select>
                <flux:select wire:model.live="locale" :label="__('hata::resources.form.language.choose')" data-test="record-locale">
                    @foreach ($this->localeChoices() as $choice)
                        <flux:select.option :value="$choice->code" wire:key="locale-choice-{{ $choice->code }}" data-test="locale-choice-{{ $choice->code }}">{{ $choice->native }} ({{ strtoupper($choice->code) }})</flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
            <flux:error name="locale" />
        </div>
    @elseif ($moving !== [])
        <div class="mb-4">
            <x-hata::admin.searchable-select>
                <flux:select wire:model.live="locale" :label="__('hata::resources.translations.move')" data-test="record-locale-move">
                    @foreach ($moving as $choice)
                        <flux:select.option :value="$choice->code" wire:key="locale-move-{{ $choice->code }}" data-test="locale-move-{{ $choice->code }}">{{ $choice->native }} ({{ strtoupper($choice->code) }})</flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
            @if ($this->locale !== (string) $record->getAttribute('locale'))
                <flux:text class="mt-2 text-xs" data-test="locale-move-hint">{{ __('hata::resources.translations.move_hint') }}</flux:text>
            @endif
            <flux:error name="locale" />
        </div>
    @else
        <div class="mb-4 flex items-center gap-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-white/5" data-test="record-language">
            <span @class(['rounded bg-zinc-900 px-1.5 py-0.5 text-[11px] font-semibold text-white uppercase dark:bg-white dark:text-zinc-900', 'opacity-60' => $languageOff])>{{ $language->code }}</span>
            <span class="min-w-0 flex-1 truncate font-medium text-zinc-900 dark:text-white">{{ $language->native }}</span>
            <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">{{ $languageOff ? __('hata::content.grid.off') : __('hata::resources.form.language.this') }}</span>
        </div>
        @error('locale')
            <flux:text class="-mt-2 mb-4 text-sm text-red-600 dark:text-red-400" data-test="locale-error">{{ $message }}</flux:text>
        @enderror
    @endif

    @if ($slots !== [])
        <div class="border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:heading class="mb-3 text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">{{ __('hata::content.translations.title') }}</flux:heading>

            @include('hata::partials.admin.translations.rows', [
                'slots' => $slots,
                'copyFrom' => $record !== null ? $language : ($source !== null ? app(Hata\Support\Localization\ContentLocales::class)->language((string) $source->getAttribute('locale')) : null),
            ])

            @if ($this->canUnlinkSelf())
                <div class="mt-4 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:button size="xs" variant="subtle" icon="link-slash" x-on:click="$wire.confirmUnlink({{ Illuminate\Support\Js::from($record->getKey()) }})" data-test="unlink-translation">{{ __('hata::resources.translations.unlink_self') }}</flux:button>
                </div>
            @endif
        </div>
    @else
        <flux:text class="text-sm">{{ __('hata::resources.form.language.after_save') }}</flux:text>
    @endif
</x-hata::admin.collapsible-card>
