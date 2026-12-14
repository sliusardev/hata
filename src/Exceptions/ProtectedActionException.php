<?php

namespace Hata\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Thrown by actions when a protection rule forbids an operation (e.g. deleting the last
 * super admin). The message is translated and safe to show to the user.
 *
 * Thrown from a resource's save (a hook such as `beforeSave()` or `afterSave()`, or a `CheckboxList`'s
 * `saveRelationshipsUsing()`), it rolls the save back and `ResourceFormPage` shows it under the form field it names
 * (`$field`, the error key `data.<field>`), else as an error toast.
 */
class ProtectedActionException extends AuthorizationException
{
    /**
     * The form field the refusal is about (`roles`), shown under it; null for the whole operation.
     */
    public ?string $field = null;

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $translationKey, array $replace = [], ?string $field = null): self
    {
        $exception = new self(__($translationKey, $replace));
        $exception->field = $field;

        return $exception;
    }
}
