<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Actions\Action;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Form;
use Hata\Forms\RowsPath;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Locked;

/**
 * The row actions of the lists of a Livewire form, the page's own or a mounted action's (a `Repeater`'s rows, a `Builder`'s blocks, a block's
 * repeater): add an item, remove, move (a drag, up or down), duplicate, fold or unfold one, each an action of the
 * list's field run by the component's runner (`rowsFieldActions()`). The browser names a list by its path from the state of
 * the form (`RowsPath`: `offices`, `fields.slides`, `content.2.items`) and an item by its key, never
 * a property path; a path that is no list of the form at its current state, or a hidden one, is a 404, and so is an
 * item the list does not hold; a read-only list only folds. The actions change only the form's state and the folded
 * items; nothing is stored before the form is saved.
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
     * The row actions of a list (`RowsField::ROW_ACTIONS`), the field's built-ins in the runner's `field` placement
     * (`['placement' => 'field', 'form' => 'data'|'mountedActionsData.<n>', 'path' => <the list's path>]`): `add` (`['type' => <block kind>]` for a
     * builder), `delete`, `clone` and `collapse` (`['item' => <the item's key>]`) and `reorder` (`['item' => …,
     * 'position' => <its index after>]`: a drag's drop, up and down). A read-only list has only `collapse`; an item the
     * list does not hold is a 404, and a change past the list's limits changes nothing. Each changes only the form's
     * state and the folded items: nothing is stored before the form is saved.
     *
     * @return array<string, Action>
     */
    protected function rowsFieldActions(Form $form, RowsPath $list, bool $readOnly): array
    {
        $field = $list->field;
        $texts = $field instanceof Builder ? 'builder' : 'rows';
        $collapse = Action::make('collapse')->label('hata::content.form.rows.collapse')->icon('chevron-down')
            ->visible($field->isCollapsible)
            ->action(fn (array $arguments) => $this->toggleRowItem($form, $list, $this->rowIndexOf($form, $list, $arguments)));

        if ($readOnly) {
            return ['collapse' => $collapse];
        }

        return [
            'add' => Action::make('add')->label($field instanceof Builder ? $field->addLabel() : 'hata::content.form.rows.add')->icon('plus')
                ->action(fn (array $arguments) => $this->addRowItem($form, $list, is_string($arguments['type'] ?? null) ? $arguments['type'] : null)),
            'delete' => Action::make('delete')->label("hata::content.form.{$texts}.remove")->icon('trash')->color('danger')->requiresConfirmation(false)
                ->action(fn (array $arguments) => $this->removeRowItem($form, $list, $this->rowIndexOf($form, $list, $arguments))),
            'clone' => Action::make('clone')->label('hata::content.form.rows.duplicate')->icon('document-duplicate')
                ->visible($field->isCloneable)
                ->action(fn (array $arguments) => $this->cloneRowItem($form, $list, $this->rowIndexOf($form, $list, $arguments))),
            'reorder' => Action::make('reorder')->label('hata::content.form.rows.reorder')->icon('arrows-up-down')
                ->visible($field->isReorderable)
                ->action(fn (array $arguments) => $this->moveRowItem($form, $list, $this->rowIndexOf($form, $list, $arguments), is_int($arguments['position'] ?? null) ? $arguments['position'] : -1)),
            'collapse' => $collapse,
        ];
    }

    /**
     * The index of the item the arguments name (`item`: its key, `RowsField::ROW_KEY`), at the list's current state;
     * a 404 for one the list does not hold.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function rowIndexOf(Form $form, RowsPath $list, array $arguments): int
    {
        $item = $arguments['item'] ?? null;
        $index = is_string($item) && $item !== '' ? array_find_key($this->rowItems($form, $list), fn (array $row): bool => ($row[RowsField::ROW_KEY] ?? null) === $item) : null;

        abort_if(! is_int($index), 404);

        return $index;
    }

    /**
     * Adds an item at the end, open: a row, or for a builder a block of the kind `$type`; nothing past the limits.
     */
    private function addRowItem(Form $form, RowsPath $list, ?string $type): void
    {
        $items = $this->rowItems($form, $list);
        $item = $list->field->emptyItem($type);

        if ($item === null || ! $list->field->canAddItem($items, $item)) {
            return;
        }

        $this->putRows($form, $list, [...$items, $item]);
    }

    private function removeRowItem(Form $form, RowsPath $list, int $index): void
    {
        $items = $this->rowItems($form, $list);

        foreach ([$this->rowKey($items[$index]), ...$list->field->nestedKeys([$items[$index]])] as $key) {
            unset($this->foldedRows[$key]);
        }

        unset($items[$index]);

        $this->putRows($form, $list, $items);
    }

    /**
     * Moves the item to the place `$to`, the items between shifting by one; nothing for a place outside the list.
     */
    private function moveRowItem(Form $form, RowsPath $list, int $from, int $to): void
    {
        $items = $this->rowItems($form, $list);

        if ($from === $to || ! array_key_exists($to, $items)) {
            return;
        }

        $moved = array_splice($items, $from, 1);
        array_splice($items, $to, 0, $moved);

        $this->putRows($form, $list, $items);
    }

    /**
     * Puts a copy of the item right after it, open, with new keys and its nested rows folded; nothing past the limits.
     */
    private function cloneRowItem(Form $form, RowsPath $list, int $index): void
    {
        $items = $this->rowItems($form, $list);
        $copy = $list->field->cloneItem($items[$index]);

        if (! $list->field->canAddItem($items, $copy)) {
            return;
        }

        foreach ($list->field->nestedKeys([$copy]) as $key) {
            $this->foldedRows[$key] = true;
        }

        array_splice($items, $index + 1, 0, [$copy]);

        $this->putRows($form, $list, $items);
    }

    /**
     * Folds the item to its header, or opens it. Folding is what the editor sees, not an edit, so a read-only form or a
     * disabled list folds too.
     */
    private function toggleRowItem(Form $form, RowsPath $list, int $index): void
    {
        $key = $this->rowKey($this->rowItems($form, $list)[$index]);

        if ($key === '') {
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
     * Before `$form` renders, after a validation in this request put its errors on the page: opens every item that
     * holds an error, at every level, even one the editor folded again after an earlier failure with the same errors.
     * A validation puts a new error bag (Livewire's own on a `ValidationException`; a save's `resetErrorBag()` before
     * it adds the errors it caught) or adds to the bag; either differs from the bag the request started with. It is
     * called from `rendering<Trait>` hooks, which the browser can reach: a forged call changes nothing unless this
     * request's own validation set the errors, and then only which items are open.
     */
    private function openRowsWithErrors(Form $form): void
    {
        $bag = $this->getErrorBag();

        if ($bag->isEmpty() || $this->foldedRows === [] || ($bag === $this->rowErrorsAtHydrate && $bag->getMessages() === $this->rowMessagesAtHydrate)) {
            return;
        }

        $root = $form->getStatePath();
        $prefix = $root.'.';
        $state = data_get($this, $root);

        foreach ($form->valueFields() as $field) {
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
     * @return list<array<array-key, mixed>>
     */
    private function rowItems(Form $form, RowsPath $list): array
    {
        return $list->field->items(data_get($this, $form->getStatePath().'.'.$list->statePath));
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
    private function putRows(Form $form, RowsPath $list, array $items): void
    {
        data_set($this, $form->getStatePath().'.'.$list->statePath, array_values($items));
    }
}
