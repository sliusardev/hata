{{--
    The cards of one column of a form (Hata\Forms\Form), drawn inside a component that uses InteractsWithForm: each
    Section a card with its heading, the fields between sections sharing one. Receives $form and $column ('main' or
    'side'); the form's page may also pass $groups, $images, $locale, $record, $context and $card (the cards' frame),
    which are otherwise read from the component. A field's view gets $field, $model (`data.<name>`), $readOnly (the
    component's fieldReadOnly()), $images, $locale, $fieldLabel (a Placeholder's heading), $record and $context.
--}}
@php
    $groups ??= $form->groups($column);
    $images ??= $this->editorImages;
    $locale ??= $this->formLocale();
    $record ??= null;
    $context ??= null;
    $card ??= 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
@endphp
@foreach ($groups as $group)
    <div
        class="{{ $card }} p-5"
        wire:key="form-{{ $column }}-group-{{ $loop->index }}"
        @if ($group['section'] !== null) data-test="form-section-{{ Illuminate\Support\Str::slug($group['section']->labelText()) }}" @endif
    >
        @if ($group['section'] !== null)
            <flux:heading level="2" class="mb-5">{{ $group['section']->labelText() }}</flux:heading>
        @endif
        <div class="space-y-6">
            @foreach ($group['fields'] as $field)
                <div wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}">
                    @include($field->viewName(), [
                        'field' => $field,
                        'model' => Hata\Forms\Form::STATE_PATH.'.'.$field->name,
                        'readOnly' => $this->fieldReadOnly($field),
                        'images' => $images,
                        'locale' => $locale,
                        'fieldLabel' => $field instanceof Hata\Forms\Components\Placeholder ? $form->headingFor($field) : $form->labelFor($field),
                        'record' => $record,
                        'context' => $context,
                    ])
                </div>
            @endforeach
        </div>
    </div>
@endforeach
