<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Actions\Action;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Form;
use Hata\Forms\RowsPath;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Locked;

/**
 * The row actions of the lists of a Livewire form page (a `Repeater`'s rows, a `Builder`'s blocks, a block's
 * repeater): add an item, remove, move up or down, duplicate, fold or unfold one. The browser names a list by its path
 * from the state of the form `rowsForm()` gives, under that form's root (`Form::getStatePath()`) (`RowsPath`: `offices`, `fields.slides`, `content.2.items`) and an item by its index, never a
 * property path; anything that is not an editable list of the form at its current state, an index outside the list,
 * or a count over the list's limits changes nothing (folding only needs a list that is drawn: a read-only form folds). The actions change only the form's state and the folded items;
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
     * The form's items of an unknown kind as they were stored (a builder's block whose kind the code no longer
     * declares), by item key, from the form's fill (`Form::keptRowsOf()`): a save writes these back as they are and
     * drops any other item of an unknown kind (`Form::withKeptRows()`), so the browser can move or remove such a block
     * but never make one or change one. Out of the browser's reach.
     *
     * @var array<string, array<array-key, mixed>>
     */
    #[Locked]
    public array $keptRows = [];

    /**
     * The error bag the request started with, so only a validation in this request opens the items its errors name.
     */
    private ?MessageBag $rowErrorsAtHydrate = null;

    /**
     * The messages of that bag when the request started.
     *
     * @var array<string, mixed>
     */
    private array $rowMessagesAtHydrate = [];

    /**
     * The form whose lists the actions change.
     */
    abstract protected function rowsForm(): Form;

    /**
     * Whether the form's field holding the list refuses changes (a read-only form, a disabled or hidden field).
     */
    abstract protected function rowsReadOnly(Field $root): bool;

    /**
     * Whether the form's field holding the list is hidden: its items are not drawn, so not even folded.
     */
    abstract protected function rowsHidden(Field $root): bool;

    /**
     * The row actions of a list (`add`, `delete`, `clone`, `reorder`, `collapse`), each running one of the methods
     * below; a read-only list has only `collapse`.
     *
     * @return array<string, Action>
     */
    protected function rowActions(RowsPath $list, bool $readOnly): array
    {
        return [];
    }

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
     * Swaps the item with its neighbour above (-1) or below (1): the up and down buttons.
     */
    public function moveRow(string $path, int $index, int $direction): void
    {
        $this->moveRowTo($path, $index, $index + ($direction < 0 ? -1 : 1));
    }

    /**
     * Moves the item `$from` to the place `$to`, the items between shifting by one: a drop of a drag. `$from` is the
     * item's key (`RowsField::ROW_KEY`, what a drag sends: an item another action moved since the list was drawn is
     * still the one moved) or its index (the up and down buttons). Nothing for a list that is read-only or not
     * `reorderable()`, an unknown key, or an index outside the list.
     */
    public function moveRowTo(string $path, int|string $from, int $to): void
    {
        $list = $this->editableRows($path);
        $items = $list === null ? [] : $this->rowItems($list);

        if (is_string($from)) {
            $from = array_find_key($items, fn (array $item): bool => ($item[RowsField::ROW_KEY] ?? null) === $from) ?? -1;
        }

        if ($list === null || ! $list->field->isReorderable || $from === $to || ! array_key_exists($from, $items) || ! array_key_exists($to, $items)) {
            return;
        }

        $moved = array_splice($items, $from, 1);
        array_splice($items, $to, 0, $moved);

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
     * Folds the item to its header, or opens it; only for a `collapsible()` list. Folding is what the editor sees, not
     * an edit, so a read-only form or a disabled list folds too; a hidden list does not.
     */
    public function toggleRow(string $path, int $index): void
    {
        $list = $this->resolveRows($path);
        $list = $list === null || $this->rowsHidden($list->root) ? null : $list;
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
     * Keeps the error bag the request starts with (trait hook; Livewire refuses `hydrate*` from the browser).
     */
    public function hydrateHasRows(): void
    {
        $this->rowErrorsAtHydrate = $this->getErrorBag();
        $this->rowMessagesAtHydrate = $this->rowErrorsAtHydrate->getMessages();
    }

    /**
     * Before the form renders, after a validation in this request put its errors on the page: opens every item that
     * holds an error, at every level, even one the editor folded again after an earlier failure with the same errors.
     * A validation puts a new error bag (Livewire's own on a `ValidationException`; a save's `resetErrorBag()` before
     * it adds the errors it caught) or adds to the bag; either differs from the bag the request started with. Livewire
     * blocks only the exact `rendering` from the browser, so this is reachable by a forged call: it changes nothing
     * unless this request's own validation set the errors, and then only which items are open.
     */
    public function renderingHasRows(): void
    {
        $bag = $this->getErrorBag();

        if ($bag->isEmpty() || $this->foldedRows === [] || ($bag === $this->rowErrorsAtHydrate && $bag->getMessages() === $this->rowMessagesAtHydrate)) {
            return;
        }

        $root = $this->rowsForm()->getStatePath();
        $prefix = $root.'.';
        $state = data_get($this, $root);

        foreach ($this->rowsForm()->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            foreach ($bag->keys() as $error) {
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
        $list = $this->resolveRows($path);

        return $list === null || $this->rowsReadOnly($list->root) ? null : $list;
    }

    /**
     * The list the path names at the form's current state, else null.
     */
    private function resolveRows(string $path): ?RowsPath
    {
        $state = data_get($this, $this->rowsForm()->getStatePath());

        return RowsPath::resolve($this->rowsForm(), is_array($state) ? $state : [], $path);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rowItems(RowsPath $list): array
    {
        return $list->field->items(data_get($this, $this->rowsForm()->getStatePath().'.'.$list->statePath));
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
        data_set($this, $this->rowsForm()->getStatePath().'.'.$list->statePath, array_values($items));
    }
}
