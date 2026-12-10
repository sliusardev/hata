{{--
    A record's translations on its form, a row per other language of the site (as in the language boxes of WordPress
    and Joomla): the linked record with its state, or the ways to get one.

    Receives:
    - $slots     list<Hata\Support\Admin\Translations\TranslationSlot>, one per language (the form's own, `this`,
                 is left out), built by the page; no query is made here;
    - $copyFrom  optional, the Hata\Support\Localization\Language a copy is made from (the "Copy from" label).

    A language with a live record shows its title as a link to its form, its state, and "Unlink" (`canUnlink`: calls
    the page's `confirmUnlink(<key>)`). A language without one offers "Choose" (`canChoose`: the browser event
    `choose-translation` with the `locale`, which opens the page's picker) and "Create": a small menu of "Empty form"
    (`createUrl`) and "Copy from <language>" (`copyUrl`) when both exist, a plain link when only one does. A record
    in the trash is struck through and only links to its form. A translation without an `editUrl` (one the user may
    not open, or a trashed one without a form to open) is plain text, its title or "a translation you cannot open".
--}}
@php
    $badge = 'mt-0.5 w-8 shrink-0 rounded bg-zinc-100 py-0.5 text-center text-[11px] font-semibold text-zinc-700 uppercase dark:bg-white/10 dark:text-zinc-200';
    $copyLabel = __('hata::content.translations.create_copy', ['language' => isset($copyFrom) ? $copyFrom->native : '']);
@endphp

<ul class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="translations-list">
    @foreach ($slots as $slot)
        @continue($slot->state === 'this')

        @php
            $code = $slot->language->code;
            $off = ! $slot->active;
            $createUrl = $slot->createUrl;
            $copyUrl = $slot->copyUrl;
        @endphp

        <li class="flex items-start gap-3 py-3 first:pt-0 last:pb-0" wire:key="translation-{{ $code }}" data-test="translation-row-{{ $code }}" data-state="{{ $slot->isLive() ? ucfirst($slot->state) : $slot->state }}">
            <span @class([$badge, 'opacity-60' => $off]) title="{{ $slot->language->native }}">{{ $code }}</span>

            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="truncate">{{ $slot->language->native }}</span>
                    @if ($off)
                        <span class="shrink-0">· {{ __('hata::content.grid.off') }}</span>
                    @endif
                </div>

                @if ($slot->isLive() && $slot->editUrl === null)
                    <span class="block truncate text-sm text-zinc-500 dark:text-zinc-400" data-test="translation-hidden-{{ $code }}">{{ $slot->title ?? __('hata::content.translations.hidden') }}</span>
                    <span class="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                        <span @class(['size-2 rounded-full', 'bg-green-500' => $slot->state === 'published', 'bg-amber-400' => $slot->state !== 'published'])></span>
                        {{ __('hata::content.list.state.'.$slot->state) }}
                    </span>
                @elseif ($slot->isLive())
                    <a href="{{ $slot->editUrl }}" wire:navigate class="block truncate text-sm font-medium text-zinc-900 hover:underline dark:text-white" title="{{ $slot->title }}" data-test="translation-edit-{{ $code }}">{{ $slot->title }}</a>
                    <span class="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                        <span @class(['size-2 rounded-full', 'bg-green-500' => $slot->state === 'published', 'bg-amber-400' => $slot->state !== 'published'])></span>
                        {{ __('hata::content.list.state.'.$slot->state) }}
                    </span>
                @elseif ($slot->state === 'trashed' && $slot->editUrl === null)
                    <span class="block truncate text-sm text-zinc-500 line-through dark:text-zinc-400" title="{{ $slot->title }}" data-test="translation-hidden-{{ $code }}">{{ $slot->title ?? __('hata::content.translations.hidden') }}</span>
                    <span class="mt-0.5 flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400"><flux:icon.trash variant="micro" class="size-3" />{{ __('hata::content.grid.legend.trashed') }}</span>
                @elseif ($slot->state === 'trashed')
                    <a href="{{ $slot->editUrl }}" wire:navigate class="block truncate text-sm text-zinc-500 line-through hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white" title="{{ $slot->title }}" data-test="translation-edit-{{ $code }}">{{ $slot->title }}</a>
                    <span class="mt-0.5 flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400"><flux:icon.trash variant="micro" class="size-3" />{{ __('hata::content.grid.legend.trashed') }}</span>
                @else
                    <span class="block text-sm text-zinc-400 dark:text-zinc-500">{{ __('hata::content.translations.none') }}</span>
                    @if ($slot->canChoose || $createUrl !== null || $copyUrl !== null)
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($slot->canChoose)
                                <flux:button size="xs" icon="magnifying-glass" x-on:click="Livewire.dispatch('choose-translation', { locale: @js($code) })" data-test="translation-choose-{{ $code }}">{{ __('hata::content.translations.choose') }}</flux:button>
                            @endif
                            @if ($createUrl !== null && $copyUrl !== null)
                                <flux:dropdown position="bottom" align="start">
                                    <flux:button size="xs" icon="plus" icon:trailing="chevron-down" data-test="translation-create-{{ $code }}">{{ __('hata::content.translations.create') }}</flux:button>

                                    <flux:menu>
                                        <flux:menu.item icon="document" :href="$createUrl" wire:navigate data-test="translation-create-empty-{{ $code }}">{{ __('hata::content.translations.create_empty') }}</flux:menu.item>
                                        <flux:menu.item icon="document-duplicate" :href="$copyUrl" wire:navigate data-test="translation-create-copy-{{ $code }}">{{ $copyLabel }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            @elseif ($createUrl !== null)
                                <flux:button size="xs" icon="plus" :href="$createUrl" wire:navigate data-test="translation-create-{{ $code }}">{{ __('hata::content.translations.create') }}</flux:button>
                            @elseif ($copyUrl !== null)
                                <flux:button size="xs" icon="document-duplicate" :href="$copyUrl" wire:navigate data-test="translation-create-{{ $code }}">{{ $copyLabel }}</flux:button>
                            @endif
                        </div>
                    @endif
                @endif
            </div>

            @if ($slot->isLive() && $slot->editUrl !== null)
                <div class="flex shrink-0 items-center">
                    <flux:button size="xs" variant="ghost" icon="pencil-square" :href="$slot->editUrl" wire:navigate :title="__('hata::content.translations.edit')" :aria-label="__('hata::content.translations.edit')" />
                    @if ($slot->canUnlink && $slot->key !== null)
                        <flux:button size="xs" variant="ghost" icon="link-slash" x-on:click="$wire.confirmUnlink({{ Illuminate\Support\Js::from($slot->key) }})" :title="__('hata::content.link.unlink')" :aria-label="__('hata::content.link.unlink')" data-test="translation-unlink-{{ $code }}" />
                    @endif
                </div>
            @endif
        </li>
    @endforeach
</ul>
