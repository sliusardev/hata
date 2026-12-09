{{-- The table of a list of records (ListsEntries) and its bulk bar. A row's actions follow its own type's abilities. --}}
<div class="rounded-xl border border-zinc-200 bg-white px-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40">
    <flux:table :paginate="$this->entries" pagination:class="pb-3">
        <flux:table.columns>
            @if ($selectable)
                <flux:table.column class="w-8">
                    <input type="checkbox" class="{{ $checkbox }}" x-bind:checked="allPicked()" x-effect="$el.indeterminate = somePicked()" x-on:change="pickAll($event.target.checked)" aria-label="{{ __('hata::content.list.bulk.select_all') }}" data-test="select-all" />
                </flux:table.column>
            @endif
            @if ($inTrash)
                <flux:table.column>{{ __('hata::content.list.columns.title') }}</flux:table.column>
            @else
                <flux:table.column sortable :sorted="$this->sortColumn() === 'title'" :direction="$this->sortDirection()" wire:click="sort('title')">{{ __('hata::content.list.columns.title') }}</flux:table.column>
            @endif
            @foreach ($this->listColumns as $column)
                @include('hata::partials.admin.lists.column-header', ['column' => $column, 'sortBy' => $this->sortColumn(), 'direction' => $this->sortDirection(), 'label' => $column->key === 'taxonomies' ? implode(' / ', array_map(fn ($taxonomy) => $taxonomy->pluralLabel(), $taxonomies)) : null])
            @endforeach
            <flux:table.column align="end"><span class="sr-only">{{ __('hata::content.list.columns.actions') }}</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($this->entries as $entry)
                @php
                    $state = $entry->state();
                    $depth = $indent ? $entry->depth() : 0;
                    $rowAbilities = $typeAbilities[$entry->type] ?? $abilities;
                    $rowPublishes = $publishes && $entry->type()->supports('publication');
                    $editUrl = route('admin.content.edit', ['type' => $entry->type, 'entry' => $entry->id]);
                    $thumb = $entry->image?->thumbUrl();
                    $stateColor = match ($state) {
                        Hata\Enums\EntryState::Published => 'green',
                        Hata\Enums\EntryState::Scheduled => 'sky',
                        default => 'zinc',
                    };
                    $stateLabel = __('hata::content.list.state.'.strtolower($state->name));
                @endphp
                <flux:table.row :key="$entry->id">
                    @if ($selectable)
                        <flux:table.cell class="w-8">
                            <input type="checkbox" class="{{ $checkbox }}" value="{{ $entry->id }}" x-model="$wire.selected" data-row-check aria-label="{{ __('hata::content.list.bulk.select', ['title' => $entry->title]) }}" data-test="select-entry-{{ $entry->id }}" />
                        </flux:table.cell>
                    @endif
                    <flux:table.cell>
                        <div data-depth="{{ $depth }}" data-test="entry-row-{{ $entry->id }}" class="flex min-w-0 items-center gap-3" @if ($depth > 0) style="padding-inline-start: {{ min($depth, 6) * 1.5 - 1.5 }}rem" @endif>
                            @if ($depth > 0)
                                <flux:icon.arrow-turn-down-right variant="micro" class="shrink-0 text-zinc-300 rtl:-scale-x-100 dark:text-zinc-600" />
                            @endif
                            @if ($hasImage && $thumb)
                                <img src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="size-10 shrink-0 rounded-md bg-zinc-100 object-cover dark:bg-zinc-700" />
                            @elseif ($hasImage)
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 dark:bg-zinc-700/60" title="{{ __('hata::content.list.no_image') }}">
                                    <flux:icon.photo variant="micro" class="text-zinc-300 dark:text-zinc-500" />
                                </div>
                            @endif
                            <div class="min-w-0 max-w-[14rem] sm:max-w-sm xl:max-w-md">
                                <div class="flex min-w-0 items-center gap-2">
                                    @if ($this->multilingual && ($inTrash || $locale === ''))
                                        <span @class(['shrink-0 rounded bg-zinc-100 px-1.5 py-0.5 text-[11px] font-semibold text-zinc-700 uppercase dark:bg-white/10 dark:text-zinc-200', 'opacity-60' => ! in_array($entry->locale, $activeCodes, true)]) data-test="entry-language-{{ $entry->id }}">{{ $entry->locale }}</span>
                                    @endif
                                    <a href="{{ $editUrl }}" wire:navigate class="truncate font-medium text-zinc-900 hover:underline dark:text-white" data-test="edit-entry-link-{{ $entry->id }}">{{ $entry->title }}</a>
                                    @if ($homeGroupId !== null && $entry->entry_group_id === $homeGroupId)
                                        <flux:badge size="sm" color="sky" icon="home" class="shrink-0" data-test="home-page-badge-{{ $entry->id }}">{{ __('hata::content.list.home_page') }}</flux:badge>
                                    @endif
                                    {{-- On a narrow screen the Status column is hidden, so the state sits by the title. --}}
                                    @if (! $inTrash && $rowPublishes)
                                        <flux:badge size="sm" :color="$stateColor" class="shrink-0 md:hidden">{{ $stateLabel }}</flux:badge>
                                    @endif
                                </div>
                                @if ($routable)
                                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $entry->url(false) }}</div>
                                @endif
                                @if ($showTranslations)
                                    <div class="mt-1.5" data-test="translations-{{ $entry->id }}">
                                        @include('hata::partials.admin.content.translation-chips', [
                                            'type' => $entry->type,
                                            'languages' => $this->languages,
                                            'current' => $entry->locale,
                                            'records' => $entry->groupEntries,
                                            'canCreate' => $rowAbilities['create'],
                                            'fromId' => $entry->id,
                                            'activeCodes' => $activeCodes,
                                        ])
                                    </div>
                                @endif
                                @if ($inTrash)
                                    <div class="text-xs text-zinc-500 lg:hidden dark:text-zinc-400">{{ __('hata::content.list.removed_on', ['date' => $entry->deleted_at->copy()->addDays($trashDays)->tz($timezone)->isoFormat('LL')]) }}</div>
                                @endif
                            </div>
                        </div>
                    </flux:table.cell>

                    @foreach ($this->listColumns as $column)
                        @include('hata::partials.admin.lists.column-cell', ['column' => $column, 'record' => $entry, 'context' => $listContext])
                    @endforeach

                    <flux:table.cell align="end">
                        <x-hata::admin.row-actions data-test="entry-actions-{{ $entry->id }}">
                            @if ($inTrash)
                                @if ($rowAbilities['edit'])
                                    <flux:menu.item icon="arrow-uturn-left" wire:click="restore({{ $entry->id }})" data-test="restore-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.restore') }}</flux:menu.item>
                                @endif
                                @if ($rowAbilities['delete'])
                                    <flux:menu.item variant="danger" icon="trash" wire:click="confirmDelete({{ $entry->id }})" data-test="delete-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.delete') }}</flux:menu.item>
                                @endif
                            @else
                                @if ($rowAbilities['edit'])
                                    <flux:menu.item icon="pencil-square" :href="$editUrl" wire:navigate data-test="edit-entry-menu-{{ $entry->id }}">{{ __('hata::common.actions.edit') }}</flux:menu.item>
                                @endif
                                @if ($rowAbilities['edit'] && $rowPublishes)
                                    @if ($state !== Hata\Enums\EntryState::Published)
                                        <flux:menu.item icon="eye" wire:click="setStatus({{ $entry->id }}, 'published')" data-test="publish-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.publish') }}</flux:menu.item>
                                    @endif
                                    @if ($state !== Hata\Enums\EntryState::Draft)
                                        <flux:menu.item icon="eye-slash" wire:click="setStatus({{ $entry->id }}, 'draft')" data-test="unpublish-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.unpublish') }}</flux:menu.item>
                                    @endif
                                @endif
                                @if ($routable && $entry->isPublic())
                                    @if (in_array($entry->locale, $activeCodes, true))
                                        <flux:menu.item icon="arrow-top-right-on-square" :href="$entry->url()" target="_blank" data-test="view-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.view') }}</flux:menu.item>
                                    @else
                                        <p class="max-w-60 px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="language-off-note-{{ $entry->id }}">{{ __('hata::content.form.language_off') }}</p>
                                    @endif
                                @endif
                                @if ($rowAbilities['delete'])
                                    <flux:menu.separator />
                                    <flux:menu.item variant="danger" icon="trash" wire:click="confirmTrash({{ $entry->id }})" data-test="trash-entry-{{ $entry->id }}">{{ __('hata::content.list.actions.trash') }}</flux:menu.item>
                                @endif
                            @endif
                            @if ($this->listRowActions !== [])
                                @include('hata::partials.admin.lists.row-actions', ['record' => $entry, 'context' => $listContext, 'hasOwn' => $inTrash ? ($rowAbilities['edit'] || $rowAbilities['delete']) : ($rowAbilities['edit'] || $rowAbilities['delete'] || ($routable && $entry->isPublic()))])
                            @endif
                        </x-hata::admin.row-actions>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>

{{-- Under the table and stuck to the bottom of the window, so showing it never moves the rows. --}}
@if ($selectable)
    <div x-cloak x-show="$wire.selected.length > 0" class="sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-2.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900" data-test="bulk-bar">
        <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('hata::content.list.bulk.selected') }} <span class="tabular-nums" x-text="$wire.selected.length"></span></span>

        <div class="flex flex-wrap items-center gap-2 sm:ms-auto">
            @if ($inTrash)
                @if ($abilities['edit'])
                    <flux:button size="sm" icon="arrow-uturn-left" x-on:click="$wire.restoreSelected()" data-test="bulk-restore">{{ __('hata::content.list.actions.restore') }}</flux:button>
                @endif
                @if ($abilities['delete'])
                    <flux:button size="sm" variant="danger" icon="trash" x-on:click="$wire.confirmBulk('delete')" data-test="bulk-delete">{{ __('hata::content.list.actions.delete') }}</flux:button>
                @endif
            @else
                @if ($abilities['edit'] && $publishes)
                    <flux:button size="sm" icon="eye" x-on:click="$wire.setStatusSelected('published')" data-test="bulk-publish">{{ __('hata::content.list.actions.publish') }}</flux:button>
                    <flux:button size="sm" icon="eye-slash" x-on:click="$wire.setStatusSelected('draft')" data-test="bulk-unpublish">{{ __('hata::content.list.actions.unpublish') }}</flux:button>
                @endif
                @if ($abilities['delete'])
                    <flux:button size="sm" variant="danger" icon="trash" x-on:click="$wire.confirmBulk('trash')" data-test="bulk-trash">{{ __('hata::content.list.actions.trash') }}</flux:button>
                @endif
            @endif
            @include('hata::partials.admin.lists.bulk-actions')
            <flux:button size="sm" variant="ghost" x-on:click="$wire.selected = []">{{ __('hata::content.list.bulk.clear') }}</flux:button>
        </div>
    </div>
@endif
