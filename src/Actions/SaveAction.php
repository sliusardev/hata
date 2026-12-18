<?php

namespace Hata\Actions;

use Livewire\Component;

/**
 * Save (Hata's, `save`): the form's submit button in the bar under a record's or a page's form, labelled as the
 * header's (on a publishing resource's form by what it will do: Publish, Schedule, Save draft). It submits the form it
 * sits in (the browser's submit, with the form's own unsaved-changes state); run through the runner it calls the
 * same `save()`. A site changes its label, icon or colour, or drops it (`'save' =>
 * false`), as any built-in.
 */
class SaveAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'save';
    }

    protected function setUp(): void
    {
        $this->label('hata::forms.save')
            ->color('primary')
            ->button()
            ->action(function (Component $livewire): void {
                if (method_exists($livewire, 'save')) {
                    $livewire->save();
                }
            })
            ->extraAttributes(['data-test' => 'save-bar-button']);
    }
}
