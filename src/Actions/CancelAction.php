<?php

namespace Hata\Actions;

/**
 * Cancel (Hata's, `cancel`): a quiet link beside Save under a record's form, back where the form was opened from (the
 * list, or the parent's page when a relation manager opened it), leaving the changes unsaved (the leave dialog asks
 * first when there are any). The page gives its address.
 */
class CancelAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'cancel';
    }

    protected function setUp(): void
    {
        $this->label('hata::common.actions.cancel')
            ->button()
            ->extraAttributes(['data-test' => 'cancel-record']);
    }
}
