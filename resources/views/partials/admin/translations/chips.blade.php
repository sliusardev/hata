{{--
    The languages of one record's group as a line of codes, each a link: a list's row and a form's header.

    Receives:
    - $slots   list<Hata\Support\Admin\Translations\TranslationSlot>, one per language of the site, built by the page
               (content: Hata\Support\Content\EntryTranslationSlots); no query is made here.

    The record's own language is filled dark (not a link), green is published, amber a draft or scheduled, struck
    through in the trash (a translation without an `editUrl`, one the user may not open, is not a link), dashed with "+" a language to create (its empty form; a plain dashed code without the
    right to). A switched-off language is dimmed. Each chip carries `data-state` (`this`, `published`, `draft`,
    `trashed`, `missing`; a scheduled translation is `draft`).
--}}
@php
    $chip = 'inline-flex h-5 min-w-7 items-center justify-center rounded px-1 text-[11px] font-semibold uppercase leading-none transition-colors';
@endphp

<span class="flex flex-wrap items-center gap-1" data-test="translation-chips">
    @foreach ($slots as $slot)
        @php
            $code = $slot->language->code;
            $native = $slot->language->native;
            $dim = $slot->active ? '' : 'opacity-50';
        @endphp

        @if ($slot->state === 'this')
            <span class="{{ $chip }} {{ $dim }} bg-zinc-800 text-white dark:bg-white dark:text-zinc-900" title="{{ __('hata::content.grid.this', ['language' => $native]) }}" aria-current="true" data-test="chip-{{ $code }}" data-state="this">{{ $code }}</span>
        @elseif ($slot->isLive())
            @php
                $published = $slot->state === 'published';
                $tag = $slot->editUrl !== null ? 'a' : 'span';
            @endphp
            <{{ $tag }}
                @if ($slot->editUrl !== null) href="{{ $slot->editUrl }}" wire:navigate @endif
                title="{{ __('hata::content.grid.'.$slot->state, ['language' => $native]) }} — {{ $slot->title ?? __('hata::content.translations.hidden') }}"
                @class([$chip, $dim, 'bg-green-50 text-green-700 dark:bg-green-500/15 dark:text-green-300' => $published, 'hover:bg-green-100 dark:hover:bg-green-500/25' => $published && $tag === 'a', 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' => ! $published, 'hover:bg-amber-100 dark:hover:bg-amber-500/25' => ! $published && $tag === 'a'])
                data-test="chip-{{ $code }}" data-state="{{ $published ? 'published' : 'draft' }}"
            >{{ $code }}</{{ $tag }}>
        @elseif ($slot->state === 'trashed')
            @php $tag = $slot->editUrl !== null ? 'a' : 'span'; @endphp
            <{{ $tag }}
                @if ($slot->editUrl !== null) href="{{ $slot->editUrl }}" wire:navigate @endif
                title="{{ __('hata::content.grid.trashed', ['language' => $native]) }}{{ $slot->title !== null ? ' — '.$slot->title : '' }}"
                @class([$chip, $dim, 'bg-zinc-100 text-zinc-400 line-through dark:bg-white/5 dark:text-zinc-500', 'hover:bg-zinc-200 dark:hover:bg-white/10' => $tag === 'a'])
                data-test="chip-{{ $code }}" data-state="trashed"
            >{{ $code }}</{{ $tag }}>
        @elseif ($slot->createUrl !== null)
            <a
                href="{{ $slot->createUrl }}"
                wire:navigate
                title="{{ __('hata::content.grid.missing', ['language' => $native]) }}"
                class="{{ $chip }} {{ $dim }} border border-dashed border-zinc-300 text-zinc-400 hover:border-zinc-500 hover:text-zinc-700 dark:border-zinc-600 dark:text-zinc-500 dark:hover:border-zinc-400 dark:hover:text-zinc-200"
                data-test="chip-{{ $code }}" data-state="missing"
            >+{{ $code }}</a>
        @else
            <span class="{{ $chip }} {{ $dim }} border border-dashed border-zinc-300 text-zinc-400 dark:border-zinc-600 dark:text-zinc-500" title="{{ __('hata::content.grid.none', ['language' => $native]) }}" data-test="chip-{{ $code }}" data-state="missing">{{ $code }}</span>
        @endif
    @endforeach
</span>
