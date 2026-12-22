{{--
    The error under a Flux control that has neither a label nor a hint: Flux draws a control's error only together with
    one of them (its `with-field`). So a field of language tabs, whose label stands above the tabs, and a `label(false)`
    field show theirs too. Receives $field and $model; included last by the views whose control is a Flux input.
--}}
@if ($field->isLabelHidden && $field->getHelperText() === null)
    <flux:error :name="$model" />
@endif
