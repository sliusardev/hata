<?php

namespace Hata\Outbox;

use Hata\Forms\Components\Select;
use Hata\Hata;
use Hata\Models\OutgoingSetting;
use Hata\Support\Admin\Forms\FormContext;
use Illuminate\Database\Eloquent\Model;

/**
 * The layouts of the record's own message: the options are known only with the record.
 *
 * @internal
 */
final class LayoutSelect extends Select
{
    public function resolvedFor(?Model $record = null, ?FormContext $context = null): static
    {
        $field = clone parent::resolvedFor($record, $context);
        $message = $record instanceof OutgoingSetting ? Hata::outbox()->message($record->key) : null;
        $field->options = $message === null ? [] : app(Layouts::class)->options($message);

        return $field;
    }
}
