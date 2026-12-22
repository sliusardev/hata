{{--
    A list of checkboxes (Hata\Forms\Components\CheckboxList). Receives $field, $model (`data.<name>`, a list of the
    checked values), $readOnly, $fieldLabel, $optionLabel, $record (null on a create form), $context and $locale (a
    translatable() list's language). The options are read once per render (one query for a relationship field), in
    their groups (CheckboxList::getOptionGroups(): a nested options() array is a group, drawn as a framed block with its
    label); a fixed option's label and a group's label are translated (or read by $optionLabel), a related record's
    printed as it is. An option disableOptionWhen() disables is drawn disabled, with its description (descriptions())
    under it; columns() lays the options out in a grid. bulkToggleable() adds "Select all" and "Clear all", above the
    list or per group, which ask the server (InteractsWithActions::toggleCheckboxListOptions(), with the form's state
    root: the page's or a mounted action's) to check or uncheck only the options that are not disabled. All the groups are one checkbox group bound to $model.
--}}
@php
    $record ??= null;
    $context ??= null;
    $optionGroups = $field->getOptionGroups($record, $context);
    // array_replace, not array_merge: the keys are the options' values (a related record's integer key among them)
    $checkboxOptions = array_replace([], ...array_map(fn (array $group): array => $group['options'], $optionGroups));
    $disabledOptions = $readOnly ? [] : $field->disabledValues($checkboxOptions, $record, $context);
    $optionDescriptions = $field->getDescriptions($record, $context);
    $translatesLabels = ! $field->isRelationship();
    $grouped = collect($optionGroups)->contains(fn (array $group): bool => $group['label'] !== null);
    $toggleLocale = $field->isTranslatable ? ($locale ?? null) : null;
    // the form's state root: the page's own (`data`) or a mounted action's, whose form holds this field
    $toggleForm = isset($form) ? $form->getStatePath() : Hata\Forms\Form::STATE_PATH;
    // a content record's form has no server toggle: there "Select all" is Flux's own (no option is disabled there)
    $serverToggle = method_exists($this, 'toggleCheckboxListOptions');
    $bulk = $field->isBulkToggleable && ! $readOnly && $serverToggle;
    $label = fn (string $text): string => $translatesLabels ? (isset($optionLabel) ? $optionLabel($text) : __($text)) : $text;
@endphp
@if ($checkboxOptions === [])
    <flux:field>
        @unless ($field->isLabelHidden)<flux:label>{{ $fieldLabel ?? $field->labelText() }}</flux:label>@endunless
        <flux:text>{{ __($field->emptyLabel) }}</flux:text>
    </flux:field>
@else
    <flux:checkbox.group wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :disabled="$readOnly" @class(['space-y-4' => $grouped, $field->gridClasses() => ! $grouped]) data-test="checkbox-list">
        @if ($field->isBulkToggleable && ! $readOnly && ! $serverToggle && count($checkboxOptions) > 1)
            <flux:checkbox.all :label="__('hata::forms.checkbox_list.all')" class="col-span-full" data-test="checkbox-list-all" />
        @endif
        @if ($bulk && ! $grouped && count($checkboxOptions) > 1)
            <div class="col-span-full flex gap-1" data-test="checkbox-list-bulk">
                <flux:button size="xs" variant="ghost" wire:click="toggleCheckboxListOptions({{ Illuminate\Support\Js::from($field->name) }}, true, null, {{ Illuminate\Support\Js::from($toggleLocale) }}, {{ Illuminate\Support\Js::from($toggleForm) }})" data-test="checkbox-list-all">{{ __('hata::forms.checkbox_list.all') }}</flux:button>
                <flux:button size="xs" variant="ghost" wire:click="toggleCheckboxListOptions({{ Illuminate\Support\Js::from($field->name) }}, false, null, {{ Illuminate\Support\Js::from($toggleLocale) }}, {{ Illuminate\Support\Js::from($toggleForm) }})" data-test="checkbox-list-none">{{ __('hata::forms.checkbox_list.none') }}</flux:button>
            </div>
        @endif
        @foreach ($optionGroups as $groupIndex => $optionGroup)
            @if ($grouped)
                <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="{{ $model }}-group-{{ $groupIndex }}" data-test="checkbox-list-group-{{ $groupIndex }}">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        @if ($optionGroup['label'] !== null)
                            <flux:heading>{{ $label($optionGroup['label']) }}</flux:heading>
                        @endif
                        @if ($bulk && count($optionGroup['options']) > 0)
                            <div class="flex gap-1">
                                <flux:button size="xs" variant="ghost" wire:click="toggleCheckboxListOptions({{ Illuminate\Support\Js::from($field->name) }}, true, {{ $groupIndex }}, {{ Illuminate\Support\Js::from($toggleLocale) }}, {{ Illuminate\Support\Js::from($toggleForm) }})" data-test="checkbox-list-all-{{ $groupIndex }}">{{ __('hata::forms.checkbox_list.all') }}</flux:button>
                                <flux:button size="xs" variant="ghost" wire:click="toggleCheckboxListOptions({{ Illuminate\Support\Js::from($field->name) }}, false, {{ $groupIndex }}, {{ Illuminate\Support\Js::from($toggleLocale) }}, {{ Illuminate\Support\Js::from($toggleForm) }})" data-test="checkbox-list-none-{{ $groupIndex }}">{{ __('hata::forms.checkbox_list.none') }}</flux:button>
                            </div>
                        @endif
                    </div>
                    <div class="{{ $field->gridClasses() ?: 'space-y-3' }}">
            @endif
            @foreach ($optionGroup['options'] as $optionValue => $optionText)
                <flux:checkbox
                    wire:key="{{ $model }}-{{ $optionValue }}"
                    :value="(string) $optionValue"
                    :label="$label($optionText)"
                    :description="isset($optionDescriptions[$optionValue]) ? __($optionDescriptions[$optionValue]) : null"
                    :disabled="$readOnly || in_array((string) $optionValue, $disabledOptions, true)"
                />
            @endforeach
            @if ($grouped)
                    </div>
                </div>
            @endif
        @endforeach
    </flux:checkbox.group>
@endif
@include('hata::partials.admin.content.fields.bare-error')
