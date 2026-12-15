<?php

namespace Hata\Forms;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;

/**
 * A list of a form, named by the browser's row actions (`HasRows`) by its path: a list field's name (`content`,
 * `fields.slides`), or `<name>.<index>.<sub-field>` for a list held by an item of that field (a block's repeater,
 * `content.2.items`), resolved through the item's own fields (`RowsField::fieldsOf()`). Nothing else is a path: the
 * browser never names a property, and a path that is not a list of this form at this state resolves to null.
 */
final readonly class RowsPath
{
    /**
     * @param  RowsField  $field  the list's own field (a builder, a repeater, or a block's repeater)
     * @param  string  $statePath  the list's path in the form's state (`content`, `content.2.data.items`)
     * @param  Field  $root  the form's own field the list is in, whose read-only and hidden state rule the list
     */
    private function __construct(
        public RowsField $field,
        public string $statePath,
        public Field $root,
    ) {}

    /**
     * The list the path names in the form at this state, or null for anything that is not one: a field that is no
     * list, an index the list does not hold, a sub-field that is no list of that item, a path of more levels.
     *
     * @param  array<string, mixed>  $state  the form's state (a component's `data`)
     */
    public static function resolve(Form $form, array $state, string $path): ?self
    {
        foreach ($form->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            if ($path === $field->name) {
                return new self($field, $field->name, $field);
            }

            if (! str_starts_with($path, $field->name.'.') || preg_match('/^(0|[1-9][0-9]{0,8})\.([^.]+)$/', substr($path, strlen($field->name) + 1), $match) !== 1) {
                continue;
            }

            $index = (int) $match[1];
            $list = data_get($state, $field->name);
            $item = is_array($list) && array_is_list($list) ? ($list[$index] ?? null) : null;

            if (! is_array($item)) {
                return null;
            }

            foreach ($field->fieldsOf($item) ?? [] as $subField) {
                if ($subField instanceof RowsField && $subField->name === $match[2]) {
                    return new self($subField, $field->name.'.'.$field->dataPathOf($index).'.'.$subField->name, $field);
                }
            }

            return null;
        }

        return null;
    }
}
