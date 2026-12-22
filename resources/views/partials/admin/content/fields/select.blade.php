{{--
    A choice of fixed options of a content type. Receives $field, $model (the form property) and $readOnly. Option
    labels may be translation keys; the empty choice is the field's placeholder, else "None"; the hint is drawn below;
    the dropdown searches as the field's searchable() says (decision 98). Optional: $fieldLabel (the label as shown) and
    $optionLabel (a closure translating an option's label), for a form whose labels are not the site's translations (a
    theme's settings). The options disableOptionWhen() names are drawn disabled. A select that searches on the server
    (getSearchResultsUsing()) holds only the chosen value's option, labelled by getOptionLabelUsing() (one lookup), and
    its dropdown asks the page for the rest (InteractsWithActions::searchFormSelect(), with its form's state root: the
    page's or a mounted action's); a value the options lack is drawn
    with getOptionLabelUsing()'s label (a theme template the theme lacks).
--}}
@php
    $isSelect = $field instanceof Hata\Forms\Components\Select;
    $disabledOptions = $isSelect ? $field->disabledValues($record ?? null, $context ?? null) : [];
    $remote = $isSelect && $field->searchesOnServer() && ! $field->isTranslatable ? $field->name : null;
    $drawnOptions = $isSelect && ! $field->isTranslatable && ($remote !== null || $field->optionLabelCallback !== null) ? $field->optionsFor(data_get($this, $model), $record ?? null, $context ?? null) : $field->options;
@endphp
<x-hata::admin.searchable-select :searchable="$remote !== null ? true : ($field->searchableOptions ?? null)" :search="$remote" :search-form="isset($form) ? $form->getStatePath() : Hata\Forms\Form::STATE_PATH">
    <flux:select wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :disabled="$readOnly" class="max-w-xs">
        @if ($field->hasSelectablePlaceholder ?? true)
            <flux:select.option value="">{{ (method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null) ?? __('hata::content.form.select_none') }}</flux:select.option>
        @endif
        @foreach ($drawnOptions as $value => $optionKey)
            <flux:select.option :value="$value" :disabled="in_array((string) $value, $disabledOptions, true)" wire:key="{{ $model }}-{{ $value }}">{{ ! array_key_exists($value, $field->options) ? $optionKey : (isset($optionLabel) ? $optionLabel($optionKey) : __($optionKey)) }}</flux:select.option>
        @endforeach
    </flux:select>
</x-hata::admin.searchable-select>
@include('hata::partials.admin.content.fields.bare-error')
