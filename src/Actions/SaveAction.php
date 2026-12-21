<?php

namespace Hata\Actions;

use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Save (Hata's, `save`): the form's submit button in the bar under a record's or a page's form, labelled as the
 * header's (on a publishing resource's form by what it will do: Publish, Schedule, Save draft). It submits the form it
 * sits in (the browser's submit, with the form's own unsaved-changes state), as Enter and Ctrl/Cmd+S do. It is
 * enforced: the page's `save()` and "Save and go" find it first and refuse with a 403 when the form has none
 * (`'save' => false`) or it is hidden, refused (`authorize()`) or disabled. A plain Save submits straight to `save()`
 * (one request); one with a modal (`requiresConfirmation()`, `schema()`) or hooks (`before()`, `after()`) is mounted
 * through the runner instead, whose call runs its hooks around the page's `save()` (Filament's); a save that fails
 * its validation cancels it (the modal closes, `after()` does not run, the errors show on the page's fields). A site
 * changes its label, icon, colour, confirmation or hooks, or drops it, as any built-in.
 */
class SaveAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'save';
    }

    protected function setUp(): void
    {
        $this->color('primary')
            ->button()
            ->action(function (Component $livewire, Action $action): void {
                try {
                    if (method_exists($livewire, 'save')) {
                        $livewire->save();
                    }
                } catch (ValidationException $exception) {
                    // as Livewire shows a failed submit: on the page's own fields
                    $livewire->setErrorBag($exception->validator->errors());

                    if (method_exists($livewire, 'exceptionInteractsWithForm')) {
                        $livewire->exceptionInteractsWithForm($exception);
                    }
                }

                // refused by the form's validation: nothing after the save runs, and the modal closes on the errors
                if ($livewire->getErrorBag()->isNotEmpty()) {
                    $action->cancel();
                }
            })
            ->extraAttributes(['data-test' => 'save-bar-button']);
    }
}
