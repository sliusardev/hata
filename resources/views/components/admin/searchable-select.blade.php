{{--
    A search field for the dropdown of the one <flux:select> in its slot (decision 98; resources/js/searchable-select.js).
    `:searchable`: true forces it, false leaves the native select alone (nothing but this wrapper is drawn), null (the
    default) gives it to a select of more than Select::SEARCH_THRESHOLD options, decided in the browser from the
    options the select holds. The select keeps its wire:model, its handlers and its look; a transparent button lies
    over it and opens the list. Classes on the wrapper size it where the select sat in a row (a filter's width).
    `:search`: a form field's name makes the list the page's search results for it (Select::getSearchResultsUsing(),
    one Livewire call per pause in typing, InteractsWithActions::searchFormSelect()) instead of the select's options;
    `:search-form` is the state root of the form that holds the field (`data`, or a mounted action's
    `mountedActionsData.<n>`).
--}}
@props(['searchable' => null, 'search' => null, 'searchForm' => 'data'])

@php
    $searchMode = match ($searchable) {
        true => 'on',
        false => 'off',
        default => 'auto',
    };
@endphp

@if ($searchable === false)
    <div {{ $attributes }} data-searchable="off">{{ $slot }}</div>
@else
    <div {{ $attributes->class('relative') }} data-searchable="{{ $searchMode }}">
        {{ $slot }}

        {{-- Beside the select, not around it: the select's own expressions are evaluated without this component's names. --}}
        <div
            x-data="searchableSelect({ searchable: {{ $searchable ? 'true' : 'null' }}, threshold: {{ Hata\Forms\Components\Select::SEARCH_THRESHOLD }}, search: @js($search), form: @js($searchForm), texts: { search: @js(__('hata::forms.search')), nothingFound: @js(__('hata::forms.nothing_found')), searching: @js($search !== null ? __('hata::forms.searching') : '') } })"
            x-id="['hata-searchable-list']"
            x-on:focusout="onFocusOut($event)"
            wire:ignore
        >
            {{-- Drawn in the browser only while the search is on: the page's HTML holds no control of its own here. --}}
            <template x-if="active">
                <div>
                    <button
                        type="button"
                        x-ref="trigger"
                        x-bind:style="box"
                        x-bind:disabled="disabled"
                        x-bind:aria-expanded="open"
                        x-bind:aria-controls="$id('hata-searchable-list')"
                        x-bind:aria-label="[name, chosenLabel].filter(Boolean).join(': ')"
                        x-bind:aria-invalid="invalid ? 'true' : null"
                        x-bind:aria-describedby="describedBy"
                        x-on:click="open ? close() : show()"
                        x-on:keydown="onTriggerKey($event)"
                        aria-haspopup="listbox"
                        class="absolute cursor-pointer bg-transparent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-default"
                        data-test="searchable-trigger"
                    ></button>

                    <div
                        x-ref="panel"
                        popover="manual"
                        x-bind:style="panel"
                        x-on:mousedown="$event.target === $refs.search || $event.preventDefault()"
                        class="fixed m-0 overflow-hidden rounded-lg border border-zinc-200 bg-white p-0 text-zinc-800 shadow-lg [inset:auto] dark:border-zinc-600 dark:bg-zinc-700 dark:text-white"
                    >
                        <div class="border-b border-zinc-200 p-1.5 dark:border-zinc-600">
                            <input
                                type="text"
                                x-ref="search"
                                x-model="term"
                                x-on:input="onInput()"
                                x-on:keydown="onSearchKey($event)"
                                x-bind:placeholder="texts.search"
                                x-bind:aria-label="texts.search"
                                x-bind:aria-controls="$id('hata-searchable-list')"
                                x-bind:aria-activedescendant="filtered.length ? $id('hata-searchable-list') + '-' + highlighted : null"
                                role="combobox"
                                aria-autocomplete="list"
                                aria-expanded="true"
                                autocomplete="off"
                                spellcheck="false"
                                class="block w-full rounded-md border-0 bg-transparent px-2 py-1.5 text-sm text-zinc-800 placeholder-zinc-400 outline-none focus:bg-zinc-50 dark:text-white dark:focus:bg-white/5"
                                data-test="searchable-search"
                            >
                        </div>

                        <ul
                            x-ref="list"
                            x-bind:id="$id('hata-searchable-list')"
                            role="listbox"
                            class="max-h-(--list-max) overflow-y-auto overscroll-contain p-1"
                        >
                            <template x-for="(option, index) in filtered" x-bind:key="option.value">
                                <li
                                    x-bind:id="$id('hata-searchable-list') + '-' + index"
                                    x-bind:aria-selected="option.value === value"
                                    x-bind:aria-disabled="option.disabled"
                                    x-bind:data-highlighted="index === highlighted"
                                    x-bind:class="{
                                        'bg-zinc-100 dark:bg-white/10': index === highlighted,
                                        'opacity-50': option.disabled,
                                    }"
                                    x-on:click="choose(option)"
                                    x-on:mousemove="highlighted = index"
                                    role="option"
                                    class="flex cursor-pointer items-center gap-2 rounded-md py-1.5 ps-2 pe-3 text-sm"
                                >
                                    <span class="flex size-4 shrink-0 items-center justify-center">
                                        <flux:icon.check variant="micro" x-show="option.value === value" />
                                    </span>
                                    <span class="truncate" x-text="option.label"></span>
                                </li>
                            </template>
                        </ul>

                        <p x-show="filtered.length === 0" class="px-3 pt-2 pb-3 text-sm text-zinc-500 dark:text-zinc-400" x-text="loading ? texts.searching : texts.nothingFound"></p>
                    </div>
                </div>
            </template>
        </div>
    </div>
@endif
