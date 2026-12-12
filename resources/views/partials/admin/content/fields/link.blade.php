{{--
    One link of a content type (`Link`; a slide's link in a repeater's row). Receives $field, $model (the form property),
    $readOnly and $locale, and $fieldLabel (null in a repeater's row: the field's own label). Drawn with the link editor
    of the menu items.
--}}
<div class="space-y-2" role="group" aria-label="{{ $fieldLabel ?? $field->labelText() }}" data-test="field-link-{{ $field->name }}">
    @unless ($field->isLabelHidden)<flux:label>{{ $fieldLabel ?? $field->labelText() }}</flux:label>@endunless
    @include('hata::partials.admin.content.fields.link-editor', [
        'model' => $model,
        'readOnly' => $readOnly,
        'locale' => $locale ?? app(Hata\Support\Localization\ContentLocales::class)->defaultCode(),
        'optional' => ! $field->isRequired,
    ])
    <flux:error :name="$model" />
    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
</div>
