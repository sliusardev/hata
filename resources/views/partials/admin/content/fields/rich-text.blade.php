{{--
    A rich text field of a content type, in the same editor as the body, with the field's own buttons and word count.
    Receives $field, $model (the form property), $readOnly, $images (id => url of the images the form's texts hold) and $locale (the record's language).
--}}
<x-hata::admin.rich-text wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :images="$images" :locale="$locale" :readonly="$readOnly" :buttons="$field->allowedButtons()" :word-count="$field->hasWordCount()" :description="$field->getHelperText()" />
