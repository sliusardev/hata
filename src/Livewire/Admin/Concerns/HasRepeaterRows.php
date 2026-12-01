<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Support\Content\Fields\Repeater;

/**
 * The row actions of the repeater fields of a Livewire form page: add a row, move one up or down, remove one. They
 * change only the form's state; nothing is stored before the form is saved. The browser names a field and a row
 * index, never a property path: a name that is not an editable repeater of the form, or an index outside its rows,
 * changes nothing.
 */
trait HasRepeaterRows
{
    /**
     * The form's repeater field of that name, or null when there is none or the form is read-only.
     */
    abstract protected function editableRepeater(string $name): ?Repeater;

    /**
     * The component property path of the field's value, e.g. `form.fields.slides`.
     */
    abstract protected function repeaterModel(string $name): string;

    public function addRepeaterRow(string $name): void
    {
        $field = $this->editableRepeater($name);
        $rows = $this->repeaterRows($name);

        if ($field === null || count($rows) >= $field->maxRows) {
            return;
        }

        $this->setRepeaterRows($name, [...$rows, $field->emptyRow()]);
    }

    public function removeRepeaterRow(string $name, int $index): void
    {
        $rows = $this->repeaterRows($name);

        if ($this->editableRepeater($name) === null || ! array_key_exists($index, $rows)) {
            return;
        }

        unset($rows[$index]);

        $this->setRepeaterRows($name, $rows);
    }

    /**
     * Swaps the row with its neighbour above (-1) or below (1).
     */
    public function moveRepeaterRow(string $name, int $index, int $direction): void
    {
        $rows = $this->repeaterRows($name);
        $target = $index + ($direction < 0 ? -1 : 1);

        if ($this->editableRepeater($name) === null || ! array_key_exists($index, $rows) || ! array_key_exists($target, $rows)) {
            return;
        }

        [$rows[$index], $rows[$target]] = [$rows[$target], $rows[$index]];

        $this->setRepeaterRows($name, $rows);
    }

    /**
     * @return list<mixed>
     */
    private function repeaterRows(string $name): array
    {
        $rows = data_get($this, $this->repeaterModel($name));

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Stores the rows as a list, indexed from 0 again.
     *
     * @param  array<int, mixed>  $rows
     */
    private function setRepeaterRows(string $name, array $rows): void
    {
        data_set($this, $this->repeaterModel($name), array_values($rows));
    }
}
