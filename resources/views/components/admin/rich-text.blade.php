{{--
    Rich text editor (Tiptap) bound to a Livewire property:
    <x-hata::admin.rich-text wire:model="form.body" :label="__('…')" :images="$bodyImages" :locale="$entry->locale" :readonly="false"
        :buttons="$editor->allowedButtons()" :word-count="$editor->hasWordCount()" />

    - The editor writes the HTML into the property without a request (debounced, and again before any Livewire action
      of the component), '' for an empty document; it never reads the property back after loading.
    - `images`: id => current URL of every image in the body, so the editor can show them (the body stores only ids).
    - `locale`: the content language, whose alt text the media picker hands back with a chosen image.
    - `buttons`: the field's buttons (Hata\Support\Content\EditorButtons, every one by default), drawn in the fixed
      layout of EditorButtons::GROUPS; a group with none of them is left out with its separator. The editor registers
      only their extensions, so it never makes markup the server strips for the field.
    - `wordCount`: the word and character count under the editor.
    - `description`: a hint drawn below the editor (a field's `helperText()`).
    - With `table`, a second bar under the toolbar while the selection is in a table: rows, columns, the header row,
      merging and splitting cells, deleting the table.
    - The image button needs media.view and one detached media picker on the page:
      <livewire:hata::media-picker detached accept="image" />
      While the box has the focus, a selected image (or the caret in its caption) shows the image bar: alignment, width, caption, replace, remove
      and the image's alt text.
    - With `video`, a form for a YouTube or Vimeo link; a selected video shows the video bar: caption, change, remove.
    - With `details`, the insert menu adds a collapsible section (always drawn open in the editor).
    - With `source`, the HTML mode: the body as HTML in a code editor (CodeMirror, loaded on the first open); its text
      is written to the property like the editor's. Going back lists the tags the field can't hold (from
      EditorButtons::tagsFor(), the server's own list) with "Back to HTML" and "Remove and continue".
    - The editor lives in wire:ignore: a re-render of the component never resets it or takes the focus. Its menus are
      its own small popovers whose buttons keep the focus in the text (mousedown.prevent).
--}}
@props([
    'label' => null,
    'description' => null,
    'readonly' => false,
    'images' => [],
    'locale' => null,
    'buttons' => Hata\Support\Content\EditorButtons::ALL,
    'wordCount' => true,
])

@php
    $model = (string) $attributes->wire('model')->value();
    $key = 'rich-text-'.Illuminate\Support\Str::slug(str_replace('.', '-', $model));
    $labelId = $label ? $key.'-label' : null;
    $buttons = Hata\Support\Content\EditorButtons::validate($buttons);
    $has = fn (string $button): bool => in_array($button, $buttons, true);
    $canPickImages = ! $readonly && $has('attachFiles') && (auth()->user()?->can('viewAny', Hata\Models\Media::class) ?? false);
    $showCount = $wordCount && ! $readonly;
    // Each plural form with {count} for the number, keyed by the CLDR category JavaScript's Intl.PluralRules gives.
    $countForms = fn (string $key): array => collect(['one' => 1, 'few' => 2, 'many' => 5, 'other' => 5])
        ->map(fn (int $sample): string => trans_choice('hata::content.editor.count.'.$key, $sample, ['count' => '{count}']))
        ->all();
    $config = [
        'model' => $model,
        'target' => 'rich-text:'.$model,
        'id' => $key,
        'images' => collect($images)->mapWithKeys(fn ($url, $id): array => [(string) $id => (string) $url])->all(),
        'readonly' => (bool) $readonly,
        'locale' => (string) $locale,
        'labelledBy' => $labelId,
        'buttons' => $buttons,
        'wordCount' => $showCount,
        'captionPlaceholder' => __('hata::content.editor.figure.caption_placeholder'),
        'summaryPlaceholder' => __('hata::content.editor.details.placeholder'),
        // The tags the server keeps for these buttons: the HTML mode warns about any other before it is dropped.
        'allowedTags' => $has('source') ? array_keys(Hata\Support\Content\EditorButtons::tagsFor($buttons)) : [],
        'sourceLabel' => __('hata::content.editor.source.label'),
        'counts' => $showCount ? ['locale' => app()->getLocale(), 'words' => $countForms('words'), 'characters' => $countForms('characters')] : null,
    ];
    $buttonClass = 'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-sm text-zinc-600 transition-colors hover:bg-zinc-200/70 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-accent disabled:pointer-events-none disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white';
    $activeClass = 'bg-zinc-200 text-zinc-900 dark:bg-white/15 dark:text-white';
    $menuClass = 'absolute start-0 top-full z-20 mt-1 min-w-48 rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-800';
    $itemClass = 'flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-start text-sm text-zinc-700 hover:bg-zinc-100 focus-visible:bg-zinc-100 focus-visible:outline-none dark:text-zinc-200 dark:hover:bg-white/10 dark:focus-visible:bg-white/10';

    $levels = array_values(array_filter(['h2', 'h3', 'h4'], $has));
    $blockLabels = ['paragraph' => __('hata::content.editor.paragraph')] + array_intersect_key([
        'h2' => __('hata::content.editor.heading_2'),
        'h3' => __('hata::content.editor.heading_3'),
        'h4' => __('hata::content.editor.heading_4'),
    ], array_flip($levels));
    $toggle = fn (string $command, string $label, string $icon): array => ['command' => $command, 'label' => $label, 'icon' => $icon, 'toggle' => true];
    $marks = array_values(array_filter([
        $toggle('bold', __('hata::content.editor.bold'), 'bold'),
        $toggle('italic', __('hata::content.editor.italic'), 'italic'),
        $toggle('underline', __('hata::content.editor.underline'), 'underline'),
        $toggle('strike', __('hata::content.editor.strike'), 'strikethrough'),
        $toggle('subscript', __('hata::content.editor.subscript'), 'subscript'),
        $toggle('superscript', __('hata::content.editor.superscript'), 'superscript'),
        $toggle('code', __('hata::content.editor.code'), 'code-bracket'),
    ], fn (array $button): bool => $has($button['command'])));
    // Subscript, superscript and inline code are rarely used: they sit in a small "more formatting" menu after strike.
    $moreMarks = array_values(array_filter($marks, fn (array $button): bool => in_array($button['command'], ['subscript', 'superscript', 'code'], true)));
    $mainMarks = array_values(array_filter($marks, fn (array $button): bool => ! in_array($button, $moreMarks, true)));
    $lists = array_values(array_filter([
        $toggle('bulletList', __('hata::content.editor.bullet_list'), 'list-bullet'),
        $toggle('orderedList', __('hata::content.editor.ordered_list'), 'numbered-list'),
        ['command' => 'blockquote', 'label' => __('hata::content.editor.blockquote'), 'text' => '❝', 'toggle' => true],
    ], fn (array $button): bool => $has($button['command'])));
    $alignLabels = [
        'start' => __('hata::content.editor.align.start'),
        'center' => __('hata::content.editor.align.center'),
        'end' => __('hata::content.editor.align.end'),
        'justify' => __('hata::content.editor.align.justify'),
    ];
    $alignIcons = ['start' => 'text-align-start', 'center' => 'text-align-center', 'end' => 'text-align-end', 'justify' => 'text-align-justify'];
    $alignments = collect(Hata\Support\Content\EditorButtons::alignmentsFor($buttons))
        ->mapWithKeys(fn (string $alignment): array => [$alignment => ['label' => $alignLabels[$alignment], 'icon' => $alignIcons[$alignment]]])
        ->all();
    // The insert menu. A table is not offered inside a table.
    $inserts = array_values(array_filter([
        ['command' => 'table', 'label' => __('hata::content.editor.table.insert'), 'icon' => 'table-cells', 'toggle' => false, 'disabled' => 'table.active'],
        ['command' => 'horizontalRule', 'label' => __('hata::content.editor.horizontal_rule'), 'icon' => 'minus', 'toggle' => false],
        ['command' => 'codeBlock', 'label' => __('hata::content.editor.code_block'), 'icon' => 'code-bracket-square', 'toggle' => true],
        ['command' => 'details', 'label' => __('hata::content.editor.details.insert'), 'icon' => 'list-collapse', 'toggle' => false],
    ], fn (array $button): bool => $has($button['command'])));
    $clear = $has('clearFormatting') ? [['command' => 'clearFormatting', 'label' => __('hata::content.editor.clear_formatting'), 'icon' => 'remove-formatting', 'toggle' => false]] : [];
    $history = array_values(array_filter([
        ['command' => 'undo', 'label' => __('hata::content.editor.undo'), 'icon' => 'arrow-uturn-left', 'toggle' => false, 'enabled' => 'canUndo'],
        ['command' => 'redo', 'label' => __('hata::content.editor.redo'), 'icon' => 'arrow-uturn-right', 'toggle' => false, 'enabled' => 'canRedo'],
    ], fn (array $button): bool => $has($button['command'])));

    // The left side in the layout's order (EditorButtons::GROUPS); empty groups are left out, and so is their separator.
    $groups = array_filter([
        'block' => $levels !== [],
        'marks' => $marks !== [],
        'lists' => $lists !== [],
        'align' => $alignments !== [],
        'media' => $has('link') || $canPickImages || $has('video'),
        'insert' => $inserts !== [],
        'clear' => $clear !== [],
    ]);
    $hasTools = $has('source') || $has('fullscreen') || $history !== [];

    // The table bar, shown while the selection is in a table: groups of [command, label, icon, enabled-when].
    $tableGroups = $has('table') ? [
        [
            ['addRowBefore', __('hata::content.editor.table.add_row_before'), 'table-row-before', null],
            ['addRowAfter', __('hata::content.editor.table.add_row_after'), 'table-row-after', null],
            ['deleteRow', __('hata::content.editor.table.delete_row'), 'table-row-delete', 'table.canDeleteRow'],
        ],
        [
            ['addColumnBefore', __('hata::content.editor.table.add_column_before'), 'table-column-before', null],
            ['addColumnAfter', __('hata::content.editor.table.add_column_after'), 'table-column-after', null],
            ['deleteColumn', __('hata::content.editor.table.delete_column'), 'table-column-delete', 'table.canDeleteColumn'],
        ],
        [
            ['toggleHeaderRow', __('hata::content.editor.table.header_row'), 'table-header-row', null],
        ],
        [
            ['mergeCells', __('hata::content.editor.table.merge_cells'), 'table-cells-merge', 'table.canMerge'],
            ['splitCell', __('hata::content.editor.table.split_cell'), 'table-cells-split', 'table.canSplit'],
        ],
    ] : [];

    $dangerClass = str_replace(['hover:bg-zinc-200/70 hover:text-zinc-900', 'dark:hover:bg-white/10 dark:hover:text-white'], ['hover:bg-red-50 hover:text-red-600', 'dark:hover:bg-red-500/15 dark:hover:text-red-400'], $buttonClass);
    $barClass = 'flex flex-wrap items-center gap-1 border-b border-zinc-200 bg-zinc-50/60 px-2 py-1 dark:border-white/10 dark:bg-white/[0.03]';
    $barLabelClass = 'inline-flex h-8 items-center gap-1.5 ps-1.5 pe-1 text-xs font-medium text-zinc-500 dark:text-zinc-400';
    $separator = '<span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-white/10" aria-hidden="true"></span>';
    $figureAlignments = [
        'start' => [__('hata::content.editor.figure.align_start'), 'text-align-start'],
        'center' => [__('hata::content.editor.figure.align_center'), 'text-align-center'],
        'end' => [__('hata::content.editor.figure.align_end'), 'text-align-end'],
    ];
@endphp

<div {{ $attributes->whereDoesntStartWith('wire:model')->class('space-y-2') }} data-test="rich-text">
    @if ($label)
        <flux:label id="{{ $labelId }}">{{ $label }}</flux:label>
    @endif

    <div
        wire:ignore
        x-data="richText(@js($config))"
        @unless ($readonly) x-on:media-picker:picked.window="onPicked($event.detail)" x-on:entry-locale:changed.window="setLocale($event.detail.locale)" x-on:keydown.escape="onEscape($event)" @endunless
        @unless ($readonly) x-on:focusin="hasFocus = true" x-on:focusout="hasFocus = $el.contains($event.relatedTarget)" @endunless
        x-bind:class="fullscreen && 'rich-text-fullscreen'"
        @class([
            'rich-text-box rounded-lg border border-zinc-200',
            'bg-white shadow-xs dark:border-white/10 dark:bg-white/5' => ! $readonly,
            'bg-zinc-100 text-zinc-500 dark:border-white/5 dark:bg-white/[2%] dark:text-zinc-400' => $readonly,
            'border-b-zinc-300/80 has-[.ProseMirror-focused]:ring-2 has-[.ProseMirror-focused]:ring-accent has-[.ProseMirror-focused]:ring-offset-2 has-[.ProseMirror-focused]:ring-offset-accent-foreground' => ! $readonly,
            'has-[.rich-text-source:focus-within]:ring-2 has-[.rich-text-source:focus-within]:ring-accent has-[.rich-text-source:focus-within]:ring-offset-2 has-[.rich-text-source:focus-within]:ring-offset-accent-foreground' => ! $readonly && $has('source'),
        ])
        @unless ($readonly) x-bind:role="fullscreen ? 'dialog' : null" x-bind:aria-modal="fullscreen ? 'true' : null" @if ($label) x-bind:aria-labelledby="fullscreen ? @js($labelId) : null" @endif @endunless
    >
        @if (! $readonly && ($groups !== [] || $hasTools))
            <div role="toolbar" aria-label="{{ __('hata::content.editor.toolbar') }}" aria-controls="{{ $key }}" class="rich-text-toolbar flex flex-wrap items-center gap-1 rounded-t-[calc(var(--radius-lg)-1px)] border-b border-zinc-200 bg-zinc-50 px-2 py-1.5 dark:border-white/10 dark:bg-white/5">
                @foreach (array_keys($groups) as $index => $group)
                    @if ($index > 0)
                        <span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-white/10" aria-hidden="true"></span>
                    @endif

                    @switch($group)
                        @case('block')
                            <div class="relative" x-on:click.outside="menu === 'block' && closeMenu()">
                                <button
                                    type="button"
                                    x-ref="blockButton"
                                    x-on:mousedown.prevent
                                    x-on:click="openMenu('block', $event)"
                                    x-bind:class="menu === 'block' && '{{ $activeClass }}'"
                                    x-bind:aria-expanded="menu === 'block' ? 'true' : 'false'"
                                    x-bind:disabled="!ready || source"
                                    aria-haspopup="menu"
                                    aria-label="{{ __('hata::content.editor.block') }}"
                                    class="{{ $buttonClass }} min-w-30 justify-between gap-1.5 ps-2.5 pe-1.5 text-zinc-700 dark:text-zinc-200"
                                    data-test="rich-text-block"
                                >
                                    @foreach ($blockLabels as $value => $blockLabel)
                                        <span x-show="block === '{{ $value }}'" @unless ($value === 'paragraph') x-cloak @endunless>{{ $blockLabel }}</span>
                                    @endforeach
                                    <flux:icon name="chevron-down" variant="micro" class="size-3.5 opacity-60" />
                                </button>
                                <div x-ref="blockMenu" x-show="menu === 'block'" x-cloak x-transition.opacity.duration.100ms role="menu" aria-label="{{ __('hata::content.editor.block') }}" x-on:keydown.arrow-down.prevent="$focus.within($el).wrap().next()" x-on:keydown.arrow-up.prevent="$focus.within($el).wrap().previous()" class="{{ $menuClass }}" data-test="rich-text-block-menu">
                                    @foreach ($blockLabels as $value => $blockLabel)
                                        <button
                                            type="button"
                                            role="menuitemradio"
                                            x-on:mousedown.prevent
                                            x-on:click="setBlock('{{ $value }}')"
                                            x-bind:aria-checked="block === '{{ $value }}' ? 'true' : 'false'"
                                            class="{{ $itemClass }}"
                                            data-test="rich-text-block-{{ $value }}"
                                        >
                                            <span @class([
                                                'flex-1',
                                                'text-lg font-semibold' => $value === 'h2',
                                                'text-base font-semibold' => $value === 'h3',
                                                'text-sm font-semibold' => $value === 'h4',
                                            ])>{{ $blockLabel }}</span>
                                            <flux:icon name="check" variant="micro" class="size-4 text-accent-content" x-show="block === '{{ $value }}'" />
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            @break

                        @case('marks')
                        @case('lists')
                        @case('clear')
                            <div class="flex flex-wrap items-center gap-0.5">
                                @foreach (match ($group) { 'marks' => $mainMarks, 'lists' => $lists, 'clear' => $clear } as $button)
                                    <flux:tooltip :content="$button['label']">
                                        <button
                                            type="button"
                                            x-on:mousedown.prevent
                                            x-on:click="command('{{ $button['command'] }}')"
                                            @if ($button['toggle'])
                                                x-bind:class="active.{{ $button['command'] }} && '{{ $activeClass }}'"
                                                x-bind:aria-pressed="active.{{ $button['command'] }} ? 'true' : 'false'"
                                            @endif
                                            x-bind:disabled="!ready || source"
                                            aria-label="{{ $button['label'] }}"
                                            class="{{ $buttonClass }}"
                                            data-test="rich-text-{{ $button['command'] }}"
                                        >
                                            @isset($button['icon'])
                                                <flux:icon :name="$button['icon']" variant="micro" class="size-4" />
                                            @else
                                                <span class="text-base leading-none font-semibold" aria-hidden="true">{{ $button['text'] }}</span>
                                            @endisset
                                        </button>
                                    </flux:tooltip>
                                @endforeach
                                @if ($group === 'marks' && $moreMarks !== [])
                                    <div class="relative" x-on:click.outside="menu === 'more' && closeMenu()">
                                        <flux:tooltip :content="__('hata::content.editor.more_formatting')">
                                            <button
                                                type="button"
                                                x-ref="moreButton"
                                                x-on:mousedown.prevent
                                                x-on:click="openMenu('more', $event)"
                                                x-bind:class="(menu === 'more' || {{ collect($moreMarks)->map(fn (array $button): string => 'active.'.$button['command'])->implode(' || ') }}) && '{{ $activeClass }}'"
                                                x-bind:aria-expanded="menu === 'more' ? 'true' : 'false'"
                                                x-bind:disabled="!ready || source"
                                                aria-haspopup="menu"
                                                aria-label="{{ __('hata::content.editor.more_formatting') }}"
                                                class="{{ $buttonClass }} gap-0.5 pe-1"
                                                data-test="rich-text-more"
                                            >
                                                <flux:icon name="ellipsis-horizontal" variant="micro" class="size-4" />
                                                <flux:icon name="chevron-down" variant="micro" class="size-3 opacity-60" />
                                            </button>
                                        </flux:tooltip>
                                        <div x-ref="moreMenu" x-show="menu === 'more'" x-cloak x-transition.opacity.duration.100ms role="menu" aria-label="{{ __('hata::content.editor.more_formatting') }}" x-on:keydown.arrow-down.prevent="$focus.within($el).wrap().next()" x-on:keydown.arrow-up.prevent="$focus.within($el).wrap().previous()" class="{{ $menuClass }}" data-test="rich-text-more-menu">
                                            @foreach ($moreMarks as $button)
                                                <button
                                                    type="button"
                                                    role="menuitemcheckbox"
                                                    x-on:mousedown.prevent
                                                    x-on:click="menuCommand('{{ $button['command'] }}')"
                                                    x-bind:aria-checked="active.{{ $button['command'] }} ? 'true' : 'false'"
                                                    class="{{ $itemClass }}"
                                                    data-test="rich-text-{{ $button['command'] }}"
                                                >
                                                    <flux:icon :name="$button['icon']" variant="micro" class="size-4 text-zinc-500 dark:text-zinc-400" />
                                                    <span class="flex-1">{{ $button['label'] }}</span>
                                                    <flux:icon name="check" variant="micro" class="size-4 text-accent-content" x-show="active.{{ $button['command'] }}" />
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                            @break

                        @case('align')
                            <div class="relative" x-on:click.outside="menu === 'align' && closeMenu()">
                                <flux:tooltip :content="__('hata::content.editor.align.menu')">
                                    <button
                                        type="button"
                                        x-ref="alignButton"
                                        x-on:mousedown.prevent
                                        x-on:click="openMenu('align', $event)"
                                        x-bind:class="(menu === 'align' || align) && '{{ $activeClass }}'"
                                        x-bind:aria-expanded="menu === 'align' ? 'true' : 'false'"
                                        x-bind:disabled="!ready || source"
                                        aria-haspopup="menu"
                                        aria-label="{{ __('hata::content.editor.align.menu') }}"
                                        class="{{ $buttonClass }} gap-0.5 pe-1"
                                        data-test="rich-text-align"
                                    >
                                        <flux:icon name="text-align-start" variant="micro" class="size-4" x-show="!align || align === 'start'" />
                                        @foreach (['center', 'end', 'justify'] as $alignment)
                                            <flux:icon :name="$alignIcons[$alignment]" variant="micro" class="size-4" x-show="align === '{{ $alignment }}'" x-cloak />
                                        @endforeach
                                        <flux:icon name="chevron-down" variant="micro" class="size-3 opacity-60" />
                                    </button>
                                </flux:tooltip>
                                <div x-ref="alignMenu" x-show="menu === 'align'" x-cloak x-transition.opacity.duration.100ms role="menu" aria-label="{{ __('hata::content.editor.align.menu') }}" x-on:keydown.arrow-down.prevent="$focus.within($el).wrap().next()" x-on:keydown.arrow-up.prevent="$focus.within($el).wrap().previous()" class="{{ $menuClass }}" data-test="rich-text-align-menu">
                                    @foreach ($alignments as $alignment => $item)
                                        <button
                                            type="button"
                                            role="menuitemradio"
                                            x-on:mousedown.prevent
                                            x-on:click="setAlign('{{ $alignment }}')"
                                            x-bind:aria-checked="align === '{{ $alignment }}' ? 'true' : 'false'"
                                            class="{{ $itemClass }}"
                                            data-test="rich-text-align-{{ $alignment }}"
                                        >
                                            <flux:icon :name="$item['icon']" variant="micro" class="size-4 text-zinc-500 dark:text-zinc-400" />
                                            <span class="flex-1">{{ $item['label'] }}</span>
                                            <flux:icon name="check" variant="micro" class="size-4 text-accent-content" x-show="align === '{{ $alignment }}'" />
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            @break

                        @case('media')
                            <div class="flex items-center gap-0.5">
                                @if ($has('link'))
                                    <flux:tooltip :content="__('hata::content.editor.link')">
                                        <button
                                            type="button"
                                            x-on:mousedown.prevent
                                            x-on:click="openLink()"
                                            x-bind:class="(active.link || linkOpen) && '{{ $activeClass }}'"
                                            x-bind:aria-pressed="active.link ? 'true' : 'false'"
                                            x-bind:aria-expanded="linkOpen ? 'true' : 'false'"
                                            x-bind:disabled="!ready || source"
                                            aria-label="{{ __('hata::content.editor.link') }}"
                                            class="{{ $buttonClass }}"
                                            data-test="rich-text-link"
                                        >
                                            <flux:icon name="link" variant="micro" class="size-4" />
                                        </button>
                                    </flux:tooltip>
                                @endif
                                @if ($canPickImages)
                                    <flux:tooltip :content="__('hata::content.editor.image')">
                                        <button
                                            type="button"
                                            x-on:click="openImagePicker()"
                                            x-bind:disabled="!ready || source"
                                            aria-label="{{ __('hata::content.editor.image') }}"
                                            class="{{ $buttonClass }}"
                                            data-test="rich-text-image"
                                        >
                                            <flux:icon name="photo" variant="micro" class="size-4" />
                                        </button>
                                    </flux:tooltip>
                                @endif
                                @if ($has('video'))
                                    <flux:tooltip :content="__('hata::content.editor.video')">
                                        <button
                                            type="button"
                                            x-on:mousedown.prevent
                                            x-on:click="videoOpen && !videoChanging ? closeVideo() : openVideo()"
                                            x-bind:class="(videoOpen && !videoChanging) && '{{ $activeClass }}'"
                                            x-bind:aria-expanded="videoOpen && !videoChanging ? 'true' : 'false'"
                                            x-bind:disabled="!ready || source"
                                            aria-label="{{ __('hata::content.editor.video') }}"
                                            class="{{ $buttonClass }}"
                                            data-test="rich-text-video"
                                        >
                                            <flux:icon name="play-circle" variant="micro" class="size-4" />
                                        </button>
                                    </flux:tooltip>
                                @endif
                            </div>
                            @break

                        @case('insert')
                            @if (count($inserts) === 1)
                                @php($button = $inserts[0])
                                <flux:tooltip :content="$button['label']">
                                    <button
                                        type="button"
                                        x-on:mousedown.prevent
                                        x-on:click="command('{{ $button['command'] }}')"
                                        @if ($button['toggle'])
                                            x-bind:class="active.{{ $button['command'] }} && '{{ $activeClass }}'"
                                            x-bind:aria-pressed="active.{{ $button['command'] }} ? 'true' : 'false'"
                                        @endif
                                        x-bind:disabled="!ready || source{{ isset($button['disabled']) ? ' || '.$button['disabled'] : '' }}"
                                        aria-label="{{ $button['label'] }}"
                                        class="{{ $buttonClass }}"
                                        data-test="rich-text-{{ $button['command'] }}"
                                    >
                                        <flux:icon :name="$button['icon']" variant="micro" class="size-4" />
                                    </button>
                                </flux:tooltip>
                            @else
                                <div class="relative" x-on:click.outside="menu === 'insert' && closeMenu()">
                                    <flux:tooltip :content="__('hata::content.editor.insert')">
                                        <button
                                            type="button"
                                            x-ref="insertButton"
                                            x-on:mousedown.prevent
                                            x-on:click="openMenu('insert', $event)"
                                            x-bind:class="menu === 'insert' && '{{ $activeClass }}'"
                                            x-bind:aria-expanded="menu === 'insert' ? 'true' : 'false'"
                                            x-bind:disabled="!ready || source"
                                            aria-haspopup="menu"
                                            aria-label="{{ __('hata::content.editor.insert') }}"
                                            class="{{ $buttonClass }} gap-0.5 pe-1"
                                            data-test="rich-text-insert"
                                        >
                                            <flux:icon name="plus" variant="micro" class="size-4" />
                                            <flux:icon name="chevron-down" variant="micro" class="size-3 opacity-60" />
                                        </button>
                                    </flux:tooltip>
                                    <div x-ref="insertMenu" x-show="menu === 'insert'" x-cloak x-transition.opacity.duration.100ms role="menu" aria-label="{{ __('hata::content.editor.insert') }}" x-on:keydown.arrow-down.prevent="$focus.within($el).wrap().next()" x-on:keydown.arrow-up.prevent="$focus.within($el).wrap().previous()" class="{{ $menuClass }}" data-test="rich-text-insert-menu">
                                        @foreach ($inserts as $button)
                                            <button
                                                type="button"
                                                role="menuitem"
                                                x-on:mousedown.prevent
                                                x-on:click="menuCommand('{{ $button['command'] }}')"
                                                @isset($button['disabled']) x-bind:disabled="{{ $button['disabled'] }}" @endisset
                                                class="{{ $itemClass }} disabled:pointer-events-none disabled:opacity-40"
                                                data-test="rich-text-{{ $button['command'] }}"
                                            >
                                                <flux:icon :name="$button['icon']" variant="micro" class="size-4 text-zinc-500 dark:text-zinc-400" />
                                                <span class="flex-1">{{ $button['label'] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                            @break
                    @endswitch
                @endforeach

                @if ($hasTools)
                    <div class="ms-auto flex items-center gap-0.5">
                        @if ($has('source'))
                            <flux:tooltip :content="__('hata::content.editor.source.toggle')">
                                <button
                                    type="button"
                                    x-on:mousedown.prevent
                                    x-on:click="toggleSource()"
                                    x-bind:class="source && '{{ $activeClass }}'"
                                    x-bind:aria-pressed="source ? 'true' : 'false'"
                                    x-bind:disabled="!ready"
                                    aria-label="{{ __('hata::content.editor.source.toggle') }}"
                                    class="{{ $buttonClass }}"
                                    data-test="rich-text-source"
                                >
                                    <flux:icon name="code-xml" variant="micro" class="size-4" />
                                </button>
                            </flux:tooltip>
                        @endif
                        @if ($has('fullscreen'))
                            <button
                                type="button"
                                x-on:mousedown.prevent
                                x-on:click="toggleFullscreen()"
                                x-bind:class="fullscreen && '{{ $activeClass }}'"
                                x-bind:aria-pressed="fullscreen ? 'true' : 'false'"
                                x-bind:aria-label="fullscreen ? @js(__('hata::content.editor.fullscreen_exit')) : @js(__('hata::content.editor.fullscreen'))"
                                x-bind:title="fullscreen ? @js(__('hata::content.editor.fullscreen_exit')) : @js(__('hata::content.editor.fullscreen'))"
                                x-bind:disabled="!ready"
                                aria-label="{{ __('hata::content.editor.fullscreen') }}"
                                title="{{ __('hata::content.editor.fullscreen') }}"
                                class="{{ $buttonClass }}"
                                data-test="rich-text-fullscreen"
                            >
                                <flux:icon name="arrows-pointing-out" variant="micro" class="size-4" x-show="!fullscreen" />
                                <flux:icon name="arrows-pointing-in" variant="micro" class="size-4" x-show="fullscreen" x-cloak />
                            </button>
                        @endif
                        @foreach ($history as $button)
                            <flux:tooltip :content="$button['label']">
                                <button
                                    type="button"
                                    x-on:mousedown.prevent
                                    x-on:click="command('{{ $button['command'] }}')"
                                    x-bind:disabled="!ready || source || !{{ $button['enabled'] }}"
                                    aria-label="{{ $button['label'] }}"
                                    class="{{ $buttonClass }}"
                                    data-test="rich-text-{{ $button['command'] }}"
                                >
                                    <flux:icon :name="$button['icon']" variant="micro" class="size-4" />
                                </button>
                            </flux:tooltip>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if (! $readonly && $tableGroups !== [])
            <div
                x-show="table.active && !source"
                x-cloak
                role="toolbar"
                aria-label="{{ __('hata::content.editor.table.bar') }}"
                aria-controls="{{ $key }}"
                class="rich-text-table-bar flex flex-wrap items-center gap-1 border-b border-zinc-200 bg-zinc-50/60 px-2 py-1 dark:border-white/10 dark:bg-white/[0.03]"
                data-test="rich-text-table-bar"
            >
                <span class="inline-flex h-8 items-center gap-1.5 ps-1.5 pe-1 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    <flux:icon name="table-cells" variant="micro" class="size-4" />
                    {{ __('hata::content.editor.table.bar') }}
                </span>
                @foreach ($tableGroups as $tableGroup)
                    <span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-white/10" aria-hidden="true"></span>
                    <div class="flex items-center gap-0.5">
                        @foreach ($tableGroup as [$command, $commandLabel, $icon, $enabled])
                            <flux:tooltip :content="$commandLabel">
                                <button
                                    type="button"
                                    x-on:mousedown.prevent
                                    x-on:click="command('{{ $command }}')"
                                    @if ($command === 'toggleHeaderRow')
                                        x-bind:class="table.headerRow && '{{ $activeClass }}'"
                                        x-bind:aria-pressed="table.headerRow ? 'true' : 'false'"
                                    @endif
                                    x-bind:disabled="!ready{{ $enabled ? ' || !'.$enabled : '' }}"
                                    aria-label="{{ $commandLabel }}"
                                    class="{{ $buttonClass }}"
                                    data-test="rich-text-table-{{ $command }}"
                                >
                                    <flux:icon :name="$icon" variant="micro" class="size-4" />
                                </button>
                            </flux:tooltip>
                        @endforeach
                    </div>
                @endforeach
                <div class="ms-auto">
                    <flux:tooltip :content="__('hata::content.editor.table.delete_table')">
                        <button
                            type="button"
                            x-on:mousedown.prevent
                            x-on:click="command('deleteTable')"
                            x-bind:disabled="!ready"
                            aria-label="{{ __('hata::content.editor.table.delete_table') }}"
                            class="{{ $dangerClass }}"
                            data-test="rich-text-table-deleteTable"
                        >
                            <flux:icon name="trash" variant="micro" class="size-4" />
                        </button>
                    </flux:tooltip>
                </div>
            </div>
        @endif

        @if (! $readonly && $has('attachFiles'))
            {{-- The image bar: while an image is selected or the caret is in its caption. A press outside its fields keeps
                 the focus where it is, so a click on a label, a separator or the padding does not hide the bar. --}}
            <div
                x-show="imageSelected && hasFocus && !source"
                x-cloak
                role="toolbar"
                aria-label="{{ __('hata::content.editor.figure.image_bar') }}"
                aria-controls="{{ $key }}"
                class="rich-text-image-bar border-b border-zinc-200 bg-zinc-50/60 dark:border-white/10 dark:bg-white/[0.03]"
                x-on:mousedown="$event.target.closest('input, textarea, select') || $event.preventDefault()"
                data-test="rich-text-image-bar"
            >
                <div class="flex flex-wrap items-center gap-1 px-2 py-1">
                    <span class="{{ $barLabelClass }}">
                        <flux:icon name="photo" variant="micro" class="size-4" />
                        {{ __('hata::content.editor.figure.image_bar') }}
                    </span>
                    {!! $separator !!}
                    <div class="flex items-center gap-0.5">
                        @foreach ($figureAlignments as $alignment => [$alignmentLabel, $icon])
                            <flux:tooltip :content="$alignmentLabel">
                                <button
                                    type="button"
                                    x-on:mousedown.prevent
                                    x-on:click="setImage({ align: '{{ $alignment }}' })"
                                    x-bind:class="imageAlign === '{{ $alignment }}' && '{{ $activeClass }}'"
                                    x-bind:aria-pressed="imageAlign === '{{ $alignment }}' ? 'true' : 'false'"
                                    x-bind:disabled="!ready"
                                    aria-label="{{ $alignmentLabel }}"
                                    class="{{ $buttonClass }}"
                                    data-test="rich-text-image-align-{{ $alignment }}"
                                >
                                    <flux:icon :name="$icon" variant="micro" class="size-4" />
                                </button>
                            </flux:tooltip>
                        @endforeach
                    </div>
                    {!! $separator !!}
                    {{-- Text around the image, as Docs and Word offer it: break (on its own line) or wrap (beside it). --}}
                    <div role="group" aria-label="{{ __('hata::content.editor.figure.text') }}" class="flex items-center gap-0.5">
                        <flux:tooltip :content="__('hata::content.editor.figure.break')">
                            <button
                                type="button"
                                x-on:mousedown.prevent
                                x-on:click="setWrap(false)"
                                x-bind:class="!imageWrap && '{{ $activeClass }}'"
                                x-bind:aria-pressed="!imageWrap ? 'true' : 'false'"
                                x-bind:disabled="!ready"
                                aria-label="{{ __('hata::content.editor.figure.break') }}"
                                class="{{ $buttonClass }}"
                                data-test="rich-text-image-break"
                            >
                                <flux:icon name="image-break-text" variant="micro" class="size-4" />
                            </button>
                        </flux:tooltip>
                        {{-- A disabled button gets no pointer events, so its hint is on a wrapper. --}}
                        <span class="inline-flex" x-bind:title="imageAlign === 'center' ? @js(__('hata::content.editor.figure.wrap_hint')) : @js(__('hata::content.editor.figure.wrap'))">
                            <button
                                type="button"
                                x-on:mousedown.prevent
                                x-on:click="setWrap(true)"
                                x-bind:class="imageWrap && '{{ $activeClass }}'"
                                x-bind:aria-pressed="imageWrap ? 'true' : 'false'"
                                x-bind:disabled="!ready || imageAlign === 'center'"
                                aria-label="{{ __('hata::content.editor.figure.wrap') }}"
                                class="{{ $buttonClass }}"
                                data-test="rich-text-image-wrap"
                            >
                                <flux:icon name="image-wrap-text" variant="micro" class="size-4" />
                            </button>
                        </span>
                    </div>
                    {!! $separator !!}
                    <div role="group" aria-label="{{ __('hata::content.editor.figure.width') }}" class="flex items-center gap-0.5">
                        @foreach (['25', '50', '75', '100'] as $width)
                            <button
                                type="button"
                                x-on:mousedown.prevent
                                x-on:click="setImage({ width: '{{ $width }}' })"
                                x-bind:class="imageWidth === '{{ $width }}' && '{{ $activeClass }}'"
                                x-bind:aria-pressed="imageWidth === '{{ $width }}' ? 'true' : 'false'"
                                x-bind:disabled="!ready"
                                aria-label="{{ __('hata::content.editor.figure.width_value', ['value' => $width]) }}"
                                title="{{ __('hata::content.editor.figure.width_value', ['value' => $width]) }}"
                                class="{{ $buttonClass }} px-2 text-xs font-medium tabular-nums"
                                data-test="rich-text-image-width-{{ $width }}"
                            >{{ $width }}%</button>
                        @endforeach
                    </div>
                    {!! $separator !!}
                    <button
                        type="button"
                        x-on:mousedown.prevent
                        x-on:click="toggleCaption()"
                        x-bind:class="figureCaption && '{{ $activeClass }}'"
                        x-bind:aria-pressed="figureCaption ? 'true' : 'false'"
                        x-bind:disabled="!ready"
                        class="{{ $buttonClass }} gap-1.5 px-2"
                        data-test="rich-text-image-caption"
                    >
                        <flux:icon name="chat-bubble-bottom-center-text" variant="micro" class="size-4" />
                        <span class="text-xs font-medium">{{ __('hata::content.editor.figure.caption') }}</span>
                    </button>
                    <div class="ms-auto flex items-center gap-0.5">
                        @if ($canPickImages)
                            <flux:tooltip :content="__('hata::content.editor.figure.replace')">
                                <button
                                    type="button"
                                    x-on:click="replaceImage()"
                                    x-bind:disabled="!ready"
                                    aria-label="{{ __('hata::content.editor.figure.replace') }}"
                                    class="{{ $buttonClass }}"
                                    data-test="rich-text-image-replace"
                                >
                                    <flux:icon name="arrow-path" variant="micro" class="size-4" />
                                </button>
                            </flux:tooltip>
                        @endif
                        <flux:tooltip :content="__('hata::content.editor.figure.remove_image')">
                            <button
                                type="button"
                                x-on:mousedown.prevent
                                x-on:click="removeFigure()"
                                x-bind:disabled="!ready"
                                aria-label="{{ __('hata::content.editor.figure.remove_image') }}"
                                class="{{ $dangerClass }}"
                                data-test="rich-text-image-remove"
                            >
                                <flux:icon name="trash" variant="micro" class="size-4" />
                            </button>
                        </flux:tooltip>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-zinc-200/70 px-3 py-2 dark:border-white/5" data-test="rich-text-alt">
                    <flux:label for="{{ $key }}-alt" class="shrink-0">{{ __('hata::content.editor.image_alt.label') }}</flux:label>
                    <div class="min-w-0 flex-1 basis-56">
                        <flux:input
                            id="{{ $key }}-alt"
                            x-model="imageAlt"
                            x-on:input="updateAlt()"
                            x-on:keydown.enter.prevent
                            size="sm"
                            :placeholder="__('hata::content.editor.image_alt.placeholder')"
                        />
                    </div>
                </div>
            </div>
        @endif

        @if (! $readonly && $has('video'))
            {{-- The video bar: while a video is selected or the caret is in its caption. --}}
            <div
                x-show="videoSelected && hasFocus && !videoOpen && !source"
                x-cloak
                role="toolbar"
                aria-label="{{ __('hata::content.editor.figure.video_bar') }}"
                aria-controls="{{ $key }}"
                class="rich-text-video-bar {{ $barClass }}"
                x-on:mousedown="$event.target.closest('input, textarea, select') || $event.preventDefault()"
                data-test="rich-text-video-bar"
            >
                <span class="{{ $barLabelClass }}">
                    <flux:icon name="play-circle" variant="micro" class="size-4" />
                    {{ __('hata::content.editor.figure.video_bar') }}
                </span>
                {!! $separator !!}
                <button
                    type="button"
                    x-on:mousedown.prevent
                    x-on:click="toggleCaption()"
                    x-bind:class="figureCaption && '{{ $activeClass }}'"
                    x-bind:aria-pressed="figureCaption ? 'true' : 'false'"
                    x-bind:disabled="!ready"
                    class="{{ $buttonClass }} gap-1.5 px-2"
                    data-test="rich-text-video-caption"
                >
                    <flux:icon name="chat-bubble-bottom-center-text" variant="micro" class="size-4" />
                    <span class="text-xs font-medium">{{ __('hata::content.editor.figure.caption') }}</span>
                </button>
                <div class="ms-auto flex items-center gap-0.5">
                    <flux:tooltip :content="__('hata::content.editor.figure.change_video')">
                        <button
                            type="button"
                            x-on:mousedown.prevent
                            x-on:click="openVideo(true)"
                            x-bind:disabled="!ready"
                            aria-label="{{ __('hata::content.editor.figure.change_video') }}"
                            class="{{ $buttonClass }}"
                            data-test="rich-text-video-change"
                        >
                            <flux:icon name="pencil-square" variant="micro" class="size-4" />
                        </button>
                    </flux:tooltip>
                    <flux:tooltip :content="__('hata::content.editor.figure.remove_video')">
                        <button
                            type="button"
                            x-on:mousedown.prevent
                            x-on:click="removeFigure()"
                            x-bind:disabled="!ready"
                            aria-label="{{ __('hata::content.editor.figure.remove_video') }}"
                            class="{{ $dangerClass }}"
                            data-test="rich-text-video-remove"
                        >
                            <flux:icon name="trash" variant="micro" class="size-4" />
                        </button>
                    </flux:tooltip>
                </div>
            </div>

            {{-- The video form. Not a <form>: the editor sits inside the page's form. --}}
            <div
                x-show="videoOpen"
                x-cloak
                role="group"
                aria-label="{{ __('hata::content.editor.video') }}"
                x-on:keydown.escape.prevent.stop="closeVideo()"
                class="flex flex-wrap items-start gap-3 border-b border-zinc-200 bg-zinc-50/60 px-3 py-3 dark:border-white/10 dark:bg-white/[0.03]"
                data-test="rich-text-video-form"
            >
                <div class="grid min-w-0 flex-1 basis-72 gap-1.5">
                    <flux:label for="{{ $key }}-video">{{ __('hata::content.editor.video_form.address') }}</flux:label>
                    <flux:input
                        id="{{ $key }}-video"
                        x-ref="videoInput"
                        x-model="videoUrl"
                        x-on:input="videoInvalid = false"
                        x-on:keydown.enter.prevent="applyVideo()"
                        x-bind:aria-invalid="videoInvalid ? 'true' : null"
                        size="sm"
                        inputmode="url"
                        :placeholder="__('hata::content.editor.video_form.placeholder')"
                        autocomplete="off"
                    />
                    <p x-show="videoInvalid" x-cloak class="text-sm text-red-600 dark:text-red-400" role="alert">{{ __('hata::content.editor.video_form.invalid') }}</p>
                    <p x-show="!videoInvalid" class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::content.editor.video_form.privacy') }}</p>
                </div>
                <div class="flex items-center gap-2 sm:mt-6">
                    <flux:button type="button" size="sm" variant="ghost" x-on:click="closeVideo()">{{ __('hata::content.editor.video_form.cancel') }}</flux:button>
                    <flux:button type="button" size="sm" variant="primary" x-on:click="applyVideo()" data-test="rich-text-video-apply">
                        <span x-show="!videoChanging">{{ __('hata::content.editor.video_form.insert') }}</span>
                        <span x-show="videoChanging" x-cloak>{{ __('hata::content.editor.video_form.apply') }}</span>
                    </flux:button>
                </div>
            </div>
        @endif

        @if (! $readonly && $has('link'))
            {{-- Not a <form>: the editor sits inside the page's form, and forms can't be nested. --}}
            <div
                x-show="linkOpen"
                x-cloak
                role="group"
                aria-label="{{ __('hata::content.editor.link') }}"
                x-on:keydown.escape.prevent.stop="closeLink()"
                class="flex flex-wrap items-end gap-3 border-b border-zinc-200 bg-zinc-50/60 px-3 py-3 dark:border-white/10 dark:bg-white/[0.03]"
                data-test="rich-text-link-form"
            >
                <div class="grid min-w-0 flex-1 basis-64 gap-1.5">
                    <flux:label for="{{ $key }}-href">{{ __('hata::content.editor.link_form.address') }}</flux:label>
                    <flux:input
                        id="{{ $key }}-href"
                        x-ref="linkInput"
                        x-model="linkHref"
                        x-on:input="linkInvalid = false"
                        x-on:keydown.enter.prevent="applyLink()"
                        size="sm"
                        :placeholder="__('hata::content.editor.link_form.placeholder')"
                        autocomplete="off"
                    />
                    <p x-show="linkInvalid" x-cloak class="text-sm text-red-600 dark:text-red-400" role="alert">{{ __('hata::content.editor.link_form.invalid') }}</p>
                </div>
                <label class="inline-flex h-8 items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200">
                    <input type="checkbox" x-model="linkNewTab" x-on:keydown.enter.prevent="applyLink()" class="hata-checkbox" />
                    {{ __('hata::content.editor.link_form.new_tab') }}
                </label>
                <div class="flex items-center gap-2">
                    <flux:button type="button" size="sm" variant="ghost" x-on:click="closeLink()">{{ __('hata::content.editor.link_form.cancel') }}</flux:button>
                    <flux:button type="button" size="sm" variant="ghost" x-show="active.link" x-on:click="removeLink()">{{ __('hata::content.editor.link_form.remove') }}</flux:button>
                    <flux:button type="button" size="sm" variant="primary" x-on:click="applyLink()">{{ __('hata::content.editor.link_form.apply') }}</flux:button>
                </div>
            </div>
        @endif

        <div x-show="!ready && !failed" class="min-h-64 px-4 py-3" aria-busy="true">
            <span class="sr-only">{{ __('hata::content.editor.loading') }}</span>
            <flux:skeleton.group animate="shimmer" class="space-y-3">
                <flux:skeleton.line class="w-3/4" />
                <flux:skeleton.line />
                <flux:skeleton.line class="w-5/6" />
                <flux:skeleton.line class="w-2/3" />
            </flux:skeleton.group>
        </div>

        <p x-show="failed" x-cloak class="min-h-64 px-4 py-3 text-sm text-red-600 dark:text-red-400" role="alert">{{ __('hata::content.editor.failed') }}</p>

        <div x-ref="content" x-show="ready && !source" x-cloak class="rich-text-area"></div>

        @if (! $readonly && $has('source'))
            {{-- Going back from the HTML with tags the field can't hold: stay in the HTML, or let the editor drop them. --}}
            <div
                x-show="source && dropped.length > 0"
                x-cloak
                role="alert"
                class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-amber-200 bg-amber-50 px-3 py-3 dark:border-amber-400/20 dark:bg-amber-400/10"
                data-test="rich-text-source-dropped"
            >
                <div class="flex min-w-0 flex-1 basis-72 items-start gap-2.5">
                    <flux:icon name="exclamation-triangle" variant="micro" class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                    <div class="text-sm text-amber-900 dark:text-amber-100">
                        <p class="font-medium">{{ __('hata::content.editor.source.dropped_heading') }}</p>
                        <p class="mt-1 text-amber-800 dark:text-amber-200/90">
                            {{ __('hata::content.editor.source.dropped_text') }}
                            <span class="inline-flex flex-wrap gap-1 align-middle">
                                <template x-for="tag in dropped" x-bind:key="tag">
                                    <code class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-xs text-amber-900 dark:bg-amber-400/15 dark:text-amber-100" x-text="tag"></code>
                                </template>
                            </span>
                        </p>
                    </div>
                </div>
                <div class="ms-auto flex items-center gap-2">
                    <flux:button type="button" size="sm" variant="ghost" x-on:click="backToSource()" data-test="rich-text-source-back">{{ __('hata::content.editor.source.back') }}</flux:button>
                    <flux:button type="button" size="sm" variant="primary" x-on:click="leaveSource(true)" data-test="rich-text-source-continue">{{ __('hata::content.editor.source.continue') }}</flux:button>
                </div>
            </div>

            <div x-show="source" x-cloak class="rich-text-source" data-test="rich-text-source-area">
                <textarea
                    x-ref="sourceText"
                    x-show="!codeReady"
                    x-on:input="onSourceInput()"
                    aria-label="{{ __('hata::content.editor.source.label') }}"
                    spellcheck="false"
                    autocapitalize="off"
                    class="rich-text-source-textarea"
                ></textarea>
                <div x-ref="source" x-show="codeReady" x-cloak></div>
            </div>
        @endif

        @if ($showCount)
            <div x-show="ready && !source" x-cloak class="rich-text-count flex min-h-7 items-center justify-end rounded-b-[calc(var(--radius-lg)-1px)] border-t border-zinc-100 px-3 py-1 text-xs text-zinc-500 tabular-nums dark:border-white/5 dark:text-zinc-400" data-test="rich-text-count">
                <span x-text="countText"></span>
            </div>
        @endif
    </div>

    @if ($model !== '')
        <flux:error :name="$model" />
    @endif

    @if ($description)
        <flux:description>{{ $description }}</flux:description>
    @endif
</div>
