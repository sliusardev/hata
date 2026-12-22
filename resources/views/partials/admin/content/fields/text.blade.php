{{--
    A one-line text field. Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input;
    $suffixActions (the field's `suffixAction()`s, as the runner shows them) are drawn inside the input, at its end.
    A password() input is masked (with a show button when revealable()); a confirmed() one adds a second input bound
    to `<model>_confirmation`. The autocomplete hint is the field's getAutocomplete() (new-password for a password by
    default); the second input of a confirmed password is always new-password. A new password (autocomplete
    new-password) carries the site's password policy as the `passwordrules` hint (Password::defaults()).
--}}
@php
    $isPassword = $field->isPassword ?? false;
    $autocomplete = method_exists($field, 'getAutocomplete') ? $field->getAutocomplete() : null;
    $passwordRules = $isPassword && $autocomplete === 'new-password' ? Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() : null;
    $inputType = $isPassword ? 'password' : match ($field->format ?? null) { 'email' => 'email', 'url' => 'url', default => 'text' };
    $inputLabel = $fieldLabel ?? $field->labelText();
    $revealable = $isPassword && ($field->isRevealable ?? false);
    $confirmationLabel = ($field->isConfirmed ?? false) ? __('hata::forms.confirmation', ['label' => $inputLabel]) : null;
    $maxLength = $field->maxLength ?? 255;
@endphp
@if ($field->isConfirmed ?? false)
<div class="space-y-6">
@endif
@if (($suffixActions ?? []) !== [])
<flux:input wire:model="{{ $model }}" :type="$inputType" :label="$field->isLabelHidden ? null : $inputLabel" :aria-label="$field->isLabelHidden ? $inputLabel : null" :description-trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" :viewable="$revealable" :autocomplete="$autocomplete" :passwordrules="$passwordRules" :maxlength="$maxLength">
    <x-slot name="iconTrailing">
        <div class="-me-1 flex items-center gap-0.5" data-test="field-suffix-actions">
            @foreach ($suffixActions as $suffixAction)
                <x-hata::actions.button :action="$suffixAction" :context="$fieldActionContext" size="sm" data-test="field-action-{{ $suffixAction->getName() }}" />
            @endforeach
        </div>
    </x-slot>
</flux:input>
@else
<flux:input wire:model="{{ $model }}" :type="$inputType" :label="$field->isLabelHidden ? null : $inputLabel" :aria-label="$field->isLabelHidden ? $inputLabel : null" :description-trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" :viewable="$revealable" :autocomplete="$autocomplete" :passwordrules="$passwordRules" :maxlength="$maxLength" />
@endif
@if ($field->isConfirmed ?? false)
    <flux:input wire:model="{{ $model }}_confirmation" :type="$inputType" :label="$confirmationLabel" :disabled="$readOnly" :viewable="$revealable" :autocomplete="$isPassword ? 'new-password' : null" :passwordrules="$passwordRules" :maxlength="$maxLength" data-test="confirmation-input" />
</div>
@endif
@include('hata::partials.admin.content.fields.bare-error')
