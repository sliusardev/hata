<?php

namespace Hata\Actions;

use Hata\Forms\Components\Field;
use Hata\Forms\Form;
use Illuminate\Database\Eloquent\Model;

/**
 * What a field action's context (`['placement' => 'field', 'form' => …, 'path' => …]`) names, as the component finds
 * it at its current state: the bound form, the field (a list's own field for a list's path), the record the form
 * edits, whether the field's control is read-only, and the field's built-in actions (a list's row actions).
 *
 * @internal the action runner
 */
final readonly class FieldTarget
{
    /**
     * @param  array<string, Action>  $builtIns
     */
    public function __construct(
        public Form $form,
        public Field $field,
        public ?Model $record,
        public bool $readOnly,
        public array $builtIns = [],
    ) {}
}
