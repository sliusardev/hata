{{--
    A tree of menu items (`MenuItems`), up to three levels. Receives $field, $model (the form property), $readOnly and
    $locale. The items are one flat list of rows, each indented by its level with its children right after it. A row
    is a bar (the drag handle, the item's name and where it leads, its actions) over the editor of its label and link,
    which opens by a click on the bar; a new item and an item with an error are open. Dragging the handle lifts an
    item with its children out of the list (a copy of its bar follows the pointer, a dashed place shows where it will
    land): up and down for the place, right and left for the level (`menu-items.js`, the page's
    `placeMenuItem`). The same moves are in each row's menu, naming the items they concern. Add, move, indent, outdent
    and remove are the page's HasMenuItemsTree actions, addressed by the field's name and the item's indexes (`0.2`).
    Every row is keyed by its item's id, so inputs stay with their item when items move.
--}}
@php
    $items = array_values(array_filter((array) data_get($this, $model), is_array(...)));
    $label = $fieldLabel ?? $field->labelText();
    $count = Hata\Forms\Components\MenuItems::countItems($items);
    $maxDepth = Hata\Forms\Components\MenuItems::MAX_DEPTH;
    $canAdd = ! $readOnly && $count < $field->maxItems;
    $locale ??= app(Hata\Support\Localization\ContentLocales::class)->defaultCode();
    $listTypes = Hata\Forms\Components\Link::listTypes($locale);
    $name = $field->name;
    $rows = [];

    // What each bar says: the item's name (its label, else what it leads to), where it leads, and whether its link
    // still lacks something.
    foreach (Hata\Forms\Components\MenuItems::rows($items, $model) as $row) {
        $link = (array) ($row['item']['link'] ?? []);
        $kind = is_string($link['kind'] ?? null) ? $link['kind'] : '';
        $own = is_string($row['item']['label'] ?? null) ? trim($row['item']['label']) : '';
        $target = null;
        $leads = null;
        $incomplete = false;

        if ($kind === 'entry' || $kind === 'record') {
            $chosen = Hata\Blocks\MenuLink::from($link);
            $record = $chosen !== null ? ($this->linkTitles[$chosen->targetKey()] ?? null) : null;
            $target = $record['title'] ?? null;
            $leads = $record !== null ? ($own === '' ? $record['type'] : $record['type'].' · '.$record['title']) : __($chosen !== null ? 'hata::content.form.link.missing' : 'hata::content.form.link.not_chosen');
            $incomplete = $record === null;
        } elseif ($kind === 'home') {
            $target = __('hata::content.form.link.kinds.home');
            $leads = $own === '' ? __('hata::content.form.link.home_note') : $target;
        } elseif ($kind === 'list') {
            $type = $listTypes[$link['type'] ?? ''] ?? null;
            $target = $type?->pluralModelLabel();
            $leads = $type !== null ? __('hata::content.form.link.kinds.list').($own === '' ? '' : ' · '.$target) : __('hata::content.form.menu.no_list');
            $incomplete = $type === null;
        } elseif ($kind === 'url') {
            $url = is_string($link['url'] ?? null) ? trim($link['url']) : '';
            $target = $url !== '' ? $url : null;
            $leads = $url !== '' ? ($own === '' ? __('hata::content.form.link.kinds.url') : $url) : __('hata::content.form.menu.no_url');
            $incomplete = $url === '';
        }

        $fallback = $target ?? __('hata::content.form.menu.untitled');

        $rows[$row['path']] = [...$row, 'title' => $own !== '' ? $own : $fallback, 'fallback' => $fallback, 'leads' => $leads, 'incomplete' => $incomplete];
    }
@endphp

<div
    class="space-y-3"
    role="group"
    aria-label="{{ $label }}"
    x-data="menuItems({ name: @js($name), maxDepth: {{ $maxDepth }} })"
    x-on:menu-item-added.window="added($event.detail)"
    x-on:keydown.escape.window="cancel()"
    data-test="menu-items-{{ $name }}"
>
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.menu.count', ['count' => $count, 'max' => $field->maxItems]) }}</flux:text>
    </div>

    @if ($rows === [])
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.menu.empty') }}</flux:text>
        </div>
    @else
        @unless ($readOnly)
            <flux:text class="text-xs" data-test="menu-items-hint">{{ __('hata::content.form.menu.hint') }}</flux:text>
        @endunless

        {{-- What a drag shows: the dashed place the item will take, and the copy of its bar that follows the pointer. --}}
        <template x-ref="placeholder">
            <div class="rounded-lg border-2 border-dashed border-accent/50 bg-accent/5" aria-hidden="true"></div>
        </template>
        <template x-ref="ghost">
            <div class="pointer-events-none fixed z-50 flex rotate-1 items-center gap-2 rounded-lg border border-accent bg-white py-2 ps-2 pe-3 shadow-xl ring-4 ring-accent/15 dark:bg-zinc-800" aria-hidden="true">
                <svg class="size-4 shrink-0 text-accent" viewBox="0 0 16 16" fill="currentColor">
                    <circle cx="5.5" cy="3.5" r="1.25" /><circle cx="10.5" cy="3.5" r="1.25" />
                    <circle cx="5.5" cy="8" r="1.25" /><circle cx="10.5" cy="8" r="1.25" />
                    <circle cx="5.5" cy="12.5" r="1.25" /><circle cx="10.5" cy="12.5" r="1.25" />
                </svg>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white" data-ghost-title></div>
                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400" data-ghost-leads></div>
                </div>
                <span class="shrink-0 rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground" data-ghost-count></span>
            </div>
        </template>

        <div class="space-y-1.5" x-ref="list">
            @foreach ($rows as $path => $row)
                @php
                    $item = $row['item'];
                    $id = (string) ($item['id'] ?? $path);
                    $level = $row['level'];
                    $itemModel = $row['model'];
                    $hasChildren = array_filter((array) ($item['children'] ?? []), is_array(...)) !== [];
                    $hasError = $errors->has($itemModel.'.label') || $errors->has($itemModel.'.link.*') || $errors->has($itemModel.'.children');
                    $canIndent = ! $row['first'] && $level + Hata\Forms\Components\MenuItems::height($item) <= $maxDepth;
                @endphp

                <div
                    wire:key="{{ $name }}-item-{{ $id }}"
                    data-menu-row
                    data-id="{{ $id }}"
                    data-level="{{ $level }}"
                    class="rounded-lg border border-zinc-200 bg-white data-[dragging]:hidden dark:border-zinc-700 dark:bg-zinc-900"
                    style="margin-inline-start: {{ ($level - 1) * 1.75 }}rem"
                    data-test="menu-item-{{ $name }}-{{ $path }}"
                >
                    <div class="flex items-center gap-1 py-1.5 ps-1 pe-1.5">
                        @unless ($readOnly)
                            <button
                                type="button"
                                class="flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 active:cursor-grabbing dark:hover:bg-white/10 dark:hover:text-zinc-200"
                                x-on:pointerdown="start($event)"
                                aria-label="{{ __('hata::content.form.menu.drag') }}"
                                title="{{ __('hata::content.form.menu.drag') }}"
                                data-test="menu-item-handle"
                            >
                                <svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                    <circle cx="5.5" cy="3.5" r="1.25" /><circle cx="10.5" cy="3.5" r="1.25" />
                                    <circle cx="5.5" cy="8" r="1.25" /><circle cx="10.5" cy="8" r="1.25" />
                                    <circle cx="5.5" cy="12.5" r="1.25" /><circle cx="10.5" cy="12.5" r="1.25" />
                                </svg>
                            </button>
                        @endunless

                        <button
                            type="button"
                            @class(['min-w-0 flex-1 rounded-md py-0.5 text-start', 'ps-2' => $readOnly, 'ps-1' => ! $readOnly])
                            x-on:click="toggle(@js($id))"
                            x-bind:aria-expanded="isOpen(@js($id)) ? 'true' : 'false'"
                            data-test="menu-item-toggle"
                        >
                            <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white" data-menu-title data-fallback="{{ $row['fallback'] }}">{{ $row['title'] }}</span>
                            <span @class(['block truncate text-xs', 'text-zinc-500 dark:text-zinc-400' => ! $row['incomplete'], 'text-amber-700 dark:text-amber-400' => $row['incomplete']]) data-menu-leads data-test="menu-item-leads">{{ $row['leads'] }}</span>
                        </button>

                        @if ($hasError)
                            <flux:badge size="sm" color="red" class="shrink-0">{{ __('hata::content.form.menu.has_error') }}</flux:badge>
                        @endif

                        <flux:button size="sm" variant="ghost" icon="pencil-square" icon:variant="outline" x-on:click="toggle(@js($id))" :aria-label="__('hata::content.form.menu.edit')" :tooltip="__('hata::content.form.menu.edit')" />

                        @unless ($readOnly)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('hata::content.form.menu.actions')" data-test="menu-item-actions" />
                                <flux:menu>
                                    @if ($level < $maxDepth && $canAdd)
                                        <flux:menu.item icon="plus" wire:click="addMenuItem('{{ $name }}', '{{ $path }}')" data-test="menu-item-add-child">{{ __('hata::content.form.menu.add_child') }}</flux:menu.item>
                                        <flux:menu.separator />
                                    @endif
                                    @unless ($row['first'])
                                        <flux:menu.item icon="arrow-up" wire:click="moveMenuItem('{{ $name }}', '{{ $path }}', -1)">{{ __('hata::content.form.menu.move_up') }}</flux:menu.item>
                                    @endunless
                                    @unless ($row['last'])
                                        <flux:menu.item icon="arrow-down" wire:click="moveMenuItem('{{ $name }}', '{{ $path }}', 1)">{{ __('hata::content.form.menu.move_down') }}</flux:menu.item>
                                    @endunless
                                    @if ($canIndent)
                                        <flux:menu.item icon="arrow-right" wire:click="indentMenuItem('{{ $name }}', '{{ $path }}')">{{ __('hata::content.form.menu.indent', ['title' => Str::limit($rows[$row['above']]['title'], 30)]) }}</flux:menu.item>
                                    @endif
                                    @if ($row['parent'] !== null)
                                        <flux:menu.item icon="arrow-left" wire:click="outdentMenuItem('{{ $name }}', '{{ $path }}')">{{ __('hata::content.form.menu.outdent', ['title' => Str::limit($rows[$row['parent']]['title'], 30)]) }}</flux:menu.item>
                                    @endif
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="removeMenuItem('{{ $name }}', '{{ $path }}')">{{ $hasChildren ? __('hata::content.form.menu.remove_with_children') : __('hata::content.form.menu.remove') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endunless
                    </div>

                    <div class="space-y-4 border-t border-zinc-200 p-3 dark:border-zinc-700" x-show="isOpen(@js($id)) || {{ $hasError ? 'true' : 'false' }}" x-cloak data-test="menu-item-editor">
                        <flux:field>
                            <flux:label>{{ __('hata::content.form.menu.label') }}</flux:label>
                            <flux:input wire:model="{{ $itemModel }}.label" x-on:input="retitle($event)" size="sm" :placeholder="$row['fallback']" :disabled="$readOnly" maxlength="255" data-test="menu-item-label" />
                            <flux:description>{{ __('hata::content.form.menu.label_help') }}</flux:description>
                            <flux:error :name="$itemModel.'.label'" />
                        </flux:field>

                        <div class="space-y-2">
                            <flux:label>{{ __('hata::content.form.menu.leads_to') }}</flux:label>
                            @include('hata::partials.admin.content.fields.link-editor', ['model' => $itemModel.'.link', 'optional' => false])
                        </div>

                        @error($itemModel.'.children')
                            <flux:error :name="$itemModel.'.children'" />
                        @enderror
                    </div>
                </div>
            @endforeach

        </div>
    @endif

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if ($canAdd)
        <flux:button size="sm" icon="plus" wire:click="addMenuItem('{{ $name }}')" data-test="menu-items-{{ $name }}-add">{{ __('hata::content.form.menu.add') }}</flux:button>
    @endif
</div>
