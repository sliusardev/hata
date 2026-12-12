{{--
    A resource's belongs-to field (Hata\Forms\Components\Relationships\BelongsToSelect). Receives $field, $model (`data.<foreign key>`),
    $readOnly and $fieldLabel; the hint is drawn below the input (and, for a field following the record's language
    with no record in it yet, a note saying so with a link to create one: `relatedEmptyHint()`), and the field's placeholder names the empty choice. Select or dialog is decided once when the page opens ($this->relatedSearches()). Up to
    BelongsToSelect::SELECT_LIMIT choices: a native select ordered by the title attribute,
    with an empty choice unless the field is required, its dropdown searching as the field's searchable() says. With more: the chosen record's name on a button that opens a
    dialog searching them ($wire.searchRelated, 300 ms after the last key), and a clear button unless required.
    A field that files the record under a parent on the public site (`addressParentKeys()`) carries each choice's
    path (`data-path` inside `data-address-parent`; a dialog's choice sends `address-parent`), so the Address card's
    prefix follows it in the browser.
--}}
@if (! $this->relatedSearches($field))
    @php
        $relatedChoices = $this->relatedOptions($field);
        $relatedPaths = $this->relatedPaths($field);
        $addressParent = in_array($field->name, $this->addressParentKeys(), true);
    @endphp
    <div @if ($addressParent) data-address-parent="{{ $field->name }}" @endif>
    <x-hata::admin.searchable-select :searchable="$field->searchableOptions">
        <flux:select
            wire:model="{{ $model }}"
            :label="$field->isLabelHidden ? null : $fieldLabel" :aria-label="$field->isLabelHidden ? $fieldLabel : null"
            :description:trailing="$field->getHelperText()"
            :disabled="$readOnly"
            :placeholder="$field->isRequired ? ($field->getPlaceholder() ?? __('hata::resources.belongs_to.choose')) : null"
            class="max-w-sm"
            data-test="belongs-to-select"
        >
            @unless ($field->isRequired)
                <flux:select.option value="">{{ $field->getPlaceholder() ?? __('hata::resources.belongs_to.none') }}</flux:select.option>
            @endunless
            @foreach ($relatedChoices as $choiceKey => $choiceLabel)
                @if ($addressParent)
                    <flux:select.option :value="$choiceKey" wire:key="{{ $model }}-{{ $choiceKey }}" :data-path="$relatedPaths[$choiceKey] ?? ''">{{ $choiceLabel }}</flux:select.option>
                @else
                    <flux:select.option :value="$choiceKey" wire:key="{{ $model }}-{{ $choiceKey }}">{{ $choiceLabel }}</flux:select.option>
                @endif
            @endforeach
        </flux:select>
    </x-hata::admin.searchable-select>
    </div>
    @if (($emptyHint = $this->relatedEmptyHint($field)) !== null)
        <p class="mt-2 flex max-w-xl gap-1.5 text-sm text-zinc-600 dark:text-zinc-400" data-test="belongs-to-empty-{{ $field->name }}">
            <flux:icon.information-circle variant="mini" class="mt-px size-4 shrink-0 text-amber-500" />
            <span>
                {{ $emptyHint['text'] }}
                @if ($emptyHint['url'] !== null)
                    <a href="{{ $emptyHint['url'] }}" wire:navigate class="font-medium text-zinc-900 underline underline-offset-2 hover:no-underline dark:text-white">{{ __('hata::resources.belongs_to.create_first') }}</a>
                @endif
            </span>
        </p>
    @endif
@else
    @php
        $chosenLabel = $this->relatedLabel($field);
        $dialog = 'belongs-to-'.$field->name;
        $noneLabel = $field->getPlaceholder() ?? ($field->isRequired ? __('hata::resources.belongs_to.choose') : __('hata::resources.belongs_to.none'));
    @endphp
    <flux:field>
        @unless ($field->isLabelHidden)<flux:label>{{ $fieldLabel }}</flux:label>@endunless
        <div
            x-data="{
                label: @js($chosenLabel),
                term: '',
                results: [],
                searching: false,
                async find() {
                    this.searching = true;
                    this.results = await this.$wire.searchRelated(@js($field->relation), this.term);
                    this.searching = false;
                },
                open() {
                    this.term = '';
                    this.results = [];
                    this.find();
                    this.$flux.modal(@js($dialog)).show();
                },
                choose(row) {
                    this.$wire.$set(@js($model), String(row.id), false);
                    this.label = row.label;
                    // A parent on the public site: the Address card's prefix follows it (`adminForm`).
                    if (row.path !== undefined) {
                        this.$dispatch('address-parent', { name: @js($field->name), id: String(row.id), path: row.path });
                    }
                    this.$flux.modal(@js($dialog)).close();
                },
                clear() {
                    this.$wire.$set(@js($model), '', false);
                    this.label = null;
                },
            }"
            class="flex max-w-sm items-center gap-2"
        >
            <button
                type="button"
                x-on:click="open()"
                @disabled($readOnly)
                class="flex h-10 min-w-0 flex-1 items-center justify-between gap-2 rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white px-3 text-start text-sm text-zinc-700 shadow-xs hover:border-zinc-300 disabled:cursor-default disabled:text-zinc-500 disabled:shadow-none dark:border-white/10 dark:bg-white/10 dark:text-zinc-300 dark:disabled:bg-white/[7%]"
                data-test="belongs-to-trigger"
            >
                <span class="truncate" x-bind:class="label === null && 'text-zinc-400'" x-text="label ?? @js($noneLabel)" data-test="belongs-to-chosen">{{ $chosenLabel ?? $noneLabel }}</span>
                <flux:icon.magnifying-glass variant="micro" class="shrink-0 text-zinc-400" />
            </button>
            @unless ($field->isRequired || $readOnly)
                <flux:button type="button" variant="ghost" size="sm" icon="x-mark" x-show="label !== null" x-on:click="clear()" :aria-label="__('hata::resources.belongs_to.clear')" data-test="belongs-to-clear" />
            @endunless

            @unless ($readOnly)
                <flux:modal :name="$dialog" class="w-full max-w-lg" data-test="belongs-to-dialog">
                    <div class="space-y-5">
                        <flux:heading size="lg">{{ __('hata::resources.belongs_to.dialog_title', ['label' => $fieldLabel]) }}</flux:heading>

                        <flux:input x-model="term" x-on:input.debounce.300ms="find()" x-on:keydown.enter.prevent icon="magnifying-glass" :placeholder="__('hata::resources.belongs_to.search')" data-test="belongs-to-search" />

                        <div class="max-h-80 space-y-1 overflow-y-auto" x-bind:class="searching && 'opacity-60'">
                            <template x-for="row in results" x-bind:key="row.id">
                                <button type="button" x-on:click="choose(row)" class="flex w-full items-center rounded-lg px-3 py-2 text-start text-sm font-medium text-zinc-900 hover:bg-zinc-100 dark:text-white dark:hover:bg-white/10">
                                    <span class="truncate" x-text="row.label"></span>
                                </button>
                            </template>
                            <flux:text x-show="! searching && results.length === 0" x-cloak class="px-3 py-6 text-center text-sm">{{ __('hata::resources.belongs_to.not_found') }}</flux:text>
                        </div>

                        <flux:text x-show="results.length >= {{ Hata\Forms\Components\Relationships\BelongsToSelect::SEARCH_LIMIT }}" x-cloak class="text-xs">{{ __('hata::resources.belongs_to.more', ['count' => Hata\Forms\Components\Relationships\BelongsToSelect::SEARCH_LIMIT]) }}</flux:text>

                        <div class="flex justify-end">
                            <flux:modal.close>
                                <flux:button type="button" variant="outline">{{ __('hata::common.actions.cancel') }}</flux:button>
                            </flux:modal.close>
                        </div>
                    </div>
                </flux:modal>
            @endunless
        </div>
        <flux:error :name="$model" />
        @if ($field->getHelperText() !== null)
            <flux:description>{{ $field->getHelperText() }}</flux:description>
        @endif
    </flux:field>
@endif
