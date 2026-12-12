{{--
    A one-line text field. Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input.
    A password() input is masked (with a show button when revealable()); a confirmed() one adds a second input bound
    to `<model>_confirmation`.
--}}
@php
    $isPassword = $field->isPassword ?? false;
    $inputType = $isPassword ? 'password' : match ($field->format ?? null) { 'email' => 'email', 'url' => 'url', default => 'text' };
    $inputLabel = $fieldLabel ?? $field->labelText();
    $revealable = $isPassword && ($field->isRevealable ?? false);
    $confirmationLabel = ($field->isConfirmed ?? false) ? __('hata::forms.confirmation', ['label' => $inputLabel]) : null;
@endphp
@if ($field->isConfirmed ?? false)
<div class="space-y-6">
@endif
<flux:input wire:model="{{ $model }}" :type="$inputType" :label="$field->isLabelHidden ? null : $inputLabel" :aria-label="$field->isLabelHidden ? $inputLabel : null" :description:trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" :viewable="$revealable" :autocomplete="$isPassword ? 'new-password' : null" maxlength="255" />
@if ($field->isConfirmed ?? false)
    <flux:input wire:model="{{ $model }}_confirmation" :type="$inputType" :label="$confirmationLabel" :disabled="$readOnly" :viewable="$revealable" :autocomplete="$isPassword ? 'new-password' : null" maxlength="255" data-test="confirmation-input" />
</div>
@endif
