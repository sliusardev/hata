<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Support\Content\Fields\MenuItems;

/**
 * The tree actions of the menu items fields of a Livewire form page: add an item (at the top or under an item), move
 * one up or down among its siblings, indent it under the item above, outdent it next to its parent, remove it with
 * its children. They change only the form's state; nothing is stored before the form is saved. The browser names a
 * field and an item by its indexes (`0.2.1`: the second child's first child of the first item), never a property
 * path: a name that is not an editable menu items field of the form, or an item that is not there, changes nothing,
 * and no action makes the tree deeper than three levels or larger than the field's maximum.
 */
trait HasMenuItemsTree
{
    /**
     * The form's menu items field of that name, or null when there is none or the form is read-only.
     */
    abstract protected function editableMenuItems(string $name): ?MenuItems;

    /**
     * The component property path of the field's value, e.g. `form.fields.items`.
     */
    abstract protected function menuItemsModel(string $name): string;

    /**
     * Adds an empty item at the end of the top level, or of an item's children (`$parent`, not on the third level).
     */
    public function addMenuItem(string $name, string $parent = ''): void
    {
        $field = $this->editableMenuItems($name);
        $path = $this->menuItemPath($parent, allowTop: true);

        if ($field === null || $path === null || count($path) >= MenuItems::MAX_DEPTH) {
            return;
        }

        if (MenuItems::countItems(data_get($this, $this->menuItemsModel($name))) >= $field->maxItems) {
            return;
        }

        if ($path !== [] && ! is_array(data_get($this, $this->menuItemKey($name, $path)))) {
            return;
        }

        $listKey = $path === [] ? $this->menuItemsModel($name) : $this->menuItemKey($name, $path).'.children';

        data_set($this, $listKey, [...$this->menuList($listKey), $field->emptyItem()]);
    }

    public function removeMenuItem(string $name, string $item): void
    {
        $path = $this->menuItemPath($item);

        if ($this->editableMenuItems($name) === null || $path === null) {
            return;
        }

        $listKey = $this->menuSiblingsKey($name, $path);
        $list = $this->menuList($listKey);
        $index = $path[count($path) - 1];

        if (! array_key_exists($index, $list)) {
            return;
        }

        unset($list[$index]);

        data_set($this, $listKey, array_values($list));
    }

    /**
     * Swaps the item with its sibling above (-1) or below (1).
     */
    public function moveMenuItem(string $name, string $item, int $direction): void
    {
        $path = $this->menuItemPath($item);

        if ($this->editableMenuItems($name) === null || $path === null) {
            return;
        }

        $listKey = $this->menuSiblingsKey($name, $path);
        $list = $this->menuList($listKey);
        $index = $path[count($path) - 1];
        $target = $index + ($direction < 0 ? -1 : 1);

        if (! array_key_exists($index, $list) || ! array_key_exists($target, $list)) {
            return;
        }

        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];

        data_set($this, $listKey, $list);
    }

    /**
     * Makes the item the last child of its sibling above, when the item and its children still fit in three levels.
     */
    public function indentMenuItem(string $name, string $item): void
    {
        $path = $this->menuItemPath($item);

        if ($this->editableMenuItems($name) === null || $path === null) {
            return;
        }

        $listKey = $this->menuSiblingsKey($name, $path);
        $list = $this->menuList($listKey);
        $index = $path[count($path) - 1];

        if ($index < 1 || ! array_key_exists($index, $list) || ! is_array($list[$index - 1] ?? null)) {
            return;
        }

        if (count($path) + MenuItems::height($list[$index]) > MenuItems::MAX_DEPTH) {
            return;
        }

        $moved = $list[$index];
        unset($list[$index]);
        $list[$index - 1]['children'] = [...array_values(array_filter((array) ($list[$index - 1]['children'] ?? []), is_array(...))), $moved];

        data_set($this, $listKey, array_values($list));
    }

    /**
     * Moves the item out of its parent's children, right after its parent.
     */
    public function outdentMenuItem(string $name, string $item): void
    {
        $path = $this->menuItemPath($item);

        if ($this->editableMenuItems($name) === null || $path === null || count($path) < 2) {
            return;
        }

        $parentPath = array_slice($path, 0, -1);
        $listKey = $this->menuSiblingsKey($name, $parentPath);
        $list = $this->menuList($listKey);
        $parentIndex = $parentPath[count($parentPath) - 1];
        $index = $path[count($path) - 1];
        $children = array_values(array_filter((array) ($list[$parentIndex]['children'] ?? []), is_array(...)));

        if (! array_key_exists($index, $children)) {
            return;
        }

        $moved = $children[$index];
        unset($children[$index]);
        $list[$parentIndex]['children'] = array_values($children);
        array_splice($list, $parentIndex + 1, 0, [$moved]);

        data_set($this, $listKey, $list);
    }

    /**
     * The indexes of an item path such as `0.2.1` (at most three), or null when it is not one. An empty path is the
     * top level, where `$allowTop` allows it.
     *
     * @return list<int>|null
     */
    private function menuItemPath(string $path, bool $allowTop = false): ?array
    {
        if ($path === '') {
            return $allowTop ? [] : null;
        }

        if (preg_match('/^\d{1,4}(\.\d{1,4}){0,'.(MenuItems::MAX_DEPTH - 1).'}$/', $path) !== 1) {
            return null;
        }

        return array_map(intval(...), explode('.', $path));
    }

    /**
     * The property path of an item, e.g. `form.fields.items.0.children.2`.
     *
     * @param  list<int>  $path
     */
    private function menuItemKey(string $name, array $path): string
    {
        $key = $this->menuItemsModel($name);

        foreach ($path as $depth => $index) {
            $key .= $depth === 0 ? ".{$index}" : ".children.{$index}";
        }

        return $key;
    }

    /**
     * The property path of the list holding an item.
     *
     * @param  list<int>  $path
     */
    private function menuSiblingsKey(string $name, array $path): string
    {
        return count($path) === 1 ? $this->menuItemsModel($name) : $this->menuItemKey($name, array_slice($path, 0, -1)).'.children';
    }

    /**
     * The items of a list in the form's state, indexed from 0.
     *
     * @return list<array<array-key, mixed>>
     */
    private function menuList(string $key): array
    {
        $list = data_get($this, $key);

        return is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
    }
}
