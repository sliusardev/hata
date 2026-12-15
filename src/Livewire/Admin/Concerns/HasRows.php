<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Form;
use Hata\Forms\RowsPath;

/**
 * The row actions of the lists of a Livewire form page (a `Repeater`'s rows, a `Builder`'s blocks, a block's
 * repeater): add an item, remove, move up or down, duplicate, fold or unfold one. The browser names a list by its path
 * from the form's state (`RowsPath`: `offices`, `fields.slides`, `content.2.items`) and an item by its index, never a
 * property path; anything that is not an editable list of the form at its current state, an index outside the list,
 * or a count over the list's limits changes nothing. The actions change only the form's state and the folded items;
 * nothing is stored before the form is saved.
 *
 * The folded items are kept by their key (`RowsField::ROW_KEY`) in `foldedRows`, out of the stored value: a folded
 * item's body is not drawn, so it mounts no editor and no picker. `Form::fill()` folds the items of a `collapsed()`
 * list and every row of a block's repeater; a new or duplicated item opens (a duplicate's nested rows folded); a
 * validation failure opens the items that hold its errors.
 */
trait HasRows
{
    /**
     * The folded items: item key => true.
     *
     * @var array<string, true>
     */
    public array $foldedRows = [];

    /**
     * The error messages the request started with, so only a new validation failure opens the items it names.
     *
     * @var array<string, mixed>|null
     */
    private ?array $rowErrorsAtHydrate = null;

    /**
     * The form whose lists the actions change.
     */
    abstract protected function rowsForm(): Form;

    /**
     * Whether the form's field holding the list refuses changes (a read-only form, a disabled or hidden field).
     */
    abstract protected function rowsReadOnly(Field $root): bool;

    /**
     * Adds an item at the end, open: a row, or for a builder a block of the kind `$type`.
     */
    public function addRow(string $path, ?string $type = null): void
    {
        $list = $this->editableRows($path);

        if ($list === null) {
            return;
        }

        $items = $this->rowItems($list);
        $item = $list->field->emptyItem($type);

        if ($item === null || ! $list->field->canAddItem($items, $item)) {
            return;
        }

        $this->putRows($list, [...$items, $item]);
    }

    public function removeRow(string $path, int $index): void
    {
        $list = $this->editableRows($path);
        $items = $list === null ? [] : $this->rowItems($list);

        if ($list === null || ! array_key_exists($index, $items)) {
            return;
        }

        foreach ([$this->rowKey($items[$index]), ...$list->field->nestedKeys([$items[$index]])] as $key) {
            unset($this->foldedRows[$key]);
        }

        unset($items[$index]);

        $this->putRows($list, $items);
    }

    /**
     * Swaps the item with its neighbour above (-1) or below (1).
     */
    public function moveRow(string $path, int $index, int $direction): void
    {
        $list = $this->editableRows($path);
        $items = $list === null ? [] : $this->rowItems($list);
        $target = $index + ($direction < 0 ? -1 : 1);

        if ($list === null || ! array_key_exists($index, $items) || ! array_key_exists($target, $items)) {
            return;
        }

        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

        $this->putRows($list, $items);
    }

    /**
     * Puts a copy of the item right after it, open, with new keys and its nested rows folded; only for a
     * `cloneable()` list under its limits.
     */
    public function cloneRow(string $path, int $index): void
    {
        $list = $this->editableRows($path);
        $items = $list === null ? [] : $this->rowItems($list);

        if ($list === null || ! $list->field->isCloneable || ! array_key_exists($index, $items)) {
            return;
        }

        $copy = $list->field->cloneItem($items[$index]);

        if (! $list->field->canAddItem($items, $copy)) {
            return;
        }

        foreach ($list->field->nestedKeys([$copy]) as $key) {
            $this->foldedRows[$key] = true;
        }

        array_splice($items, $index + 1, 0, [$copy]);

        $this->putRows($list, $items);
    }

    /**
     * Folds the item to its header, or opens it; only for a `collapsible()` list.
     */
    public function toggleRow(string $path, int $index): void
    {
        $list = $this->editableRows($path);
        $items = $list === null ? [] : $this->rowItems($list);
        $key = array_key_exists($index, $items) ? $this->rowKey($items[$index]) : '';

        if ($list === null || ! $list->field->isCollapsible || $key === '') {
            return;
        }

        if (isset($this->foldedRows[$key])) {
            unset($this->foldedRows[$key]);
        } else {
            $this->foldedRows[$key] = true;
        }
    }

    /**
     * Keeps the error messages the request starts with (trait hook; Livewire refuses `hydrate*` from the browser).
     */
    public function hydrateHasRows(): void
    {
        $this->rowErrorsAtHydrate = $this->getErrorBag()->getMessages();
    }

    /**
     * Before the form renders, after a validation failure in this request (messages other than those the request
     * started with): opens every item that holds an error, at every level. Livewire blocks only the exact `rendering`
     * from the browser, so this is reachable by a forged call: it changes nothing unless this request's own
     * validation changed the errors, and then only which items are open.
     */
    public function renderingHasRows(): void
    {
        $messages = $this->getErrorBag()->getMessages();

        if ($messages === [] || $this->foldedRows === [] || $messages === ($this->rowErrorsAtHydrate ?? [])) {
            return;
        }

        $prefix = Form::STATE_PATH.'.';
        $state = data_get($this, Form::STATE_PATH);

        foreach ($this->rowsForm()->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            foreach ($this->getErrorBag()->keys() as $error) {
                if (str_starts_with($error, $prefix.$field->name.'.')) {
                    foreach ($field->itemKeysAt(data_get($state, $field->name), substr($error, strlen($prefix.$field->name) + 1)) as $key) {
                        unset($this->foldedRows[$key]);
                    }
                }
            }
        }
    }

    /**
     * The list the path names when the form may change it, else null.
     */
    private function editableRows(string $path): ?RowsPath
    {
        $state = data_get($this, Form::STATE_PATH);
        $list = RowsPath::resolve($this->rowsForm(), is_array($state) ? $state : [], $path);

        return $list === null || $this->rowsReadOnly($list->root) ? null : $list;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rowItems(RowsPath $list): array
    {
        return $list->field->items(data_get($this, Form::STATE_PATH.'.'.$list->statePath));
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function rowKey(array $item): string
    {
        $key = $item[RowsField::ROW_KEY] ?? '';

        return is_string($key) ? $key : '';
    }

    /**
     * Stores the items as a list, indexed from 0 again.
     *
     * @param  array<int, array<array-key, mixed>>  $items
     */
    private function putRows(RowsPath $list, array $items): void
    {
        data_set($this, Form::STATE_PATH.'.'.$list->statePath, array_values($items));
    }
}
