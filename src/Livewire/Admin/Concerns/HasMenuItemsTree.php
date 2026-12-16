<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Forms\Components\MenuItems;

/**
 * The tree actions of the menu items fields of a Livewire form page: add an item (at the top or under an item), move
 * one up or down among its siblings, indent it under the item above, outdent it next to its parent, place it anywhere
 * in the tree (what a drag ends with), remove it with its children. They change only the form's state; nothing is stored before the form is saved. The browser names a
 * field and an item by its indexes (`0.2.1`: the second child's first child of the first item), never a property
 * path: a name that is not an editable menu items field of the form, or an item that is not there, changes nothing,
 * and no action makes the tree deeper than `menuDepth()` (the field's depth, or the page's lower limit) or larger than
 * the field's `maxItems`.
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
     * Where the page draws the field's items fewer levels deep than the field allows, the limit and why: a menu block
     * whose position the theme draws `menuDepth` levels deep. Null (the default) when nothing limits the field.
     *
     * @return array{depth: int, position: string}|null
     */
    public function menuDepthLimit(MenuItems $field): ?array
    {
        return null;
    }

    /**
     * The deepest level the field's items may reach in this form: the field's depth, or the page's limit when lower.
     * Every action that deepens the tree (add, indent, place) and the save hold to it; items already deeper are kept,
     * shown flagged, and can be moved up or removed.
     */
    public function menuDepth(MenuItems $field): int
    {
        $limit = $this->menuDepthLimit($field);

        return $limit === null ? $field->getMaxDepth() : min($field->getMaxDepth(), $limit['depth']);
    }

    /**
     * Adds an empty item at the end of the top level, or of an item's children (`$parent`, not on the deepest level).
     */
    public function addMenuItem(string $name, string $parent = ''): void
    {
        $field = $this->editableMenuItems($name);
        if ($field === null) {
            return;
        }

        $path = $this->menuItemPath($parent, $field->getMaxDepth(), allowTop: true);

        if ($path === null || count($path) >= $this->menuDepth($field)) {
            return;
        }

        if (MenuItems::countItems(data_get($this, $this->menuItemsModel($name))) >= $field->maxItems) {
            return;
        }

        if ($path !== [] && ! is_array(data_get($this, $this->menuItemKey($name, $path)))) {
            return;
        }

        $listKey = $path === [] ? $this->menuItemsModel($name) : $this->menuItemKey($name, $path).'.children';

        $added = $field->emptyItem();

        data_set($this, $listKey, [...$this->menuList($listKey), $added]);

        // the editor opens the new item, which has nothing filled in yet
        $this->dispatch('menu-item-added', field: $name, id: $added['id']);
    }

    public function removeMenuItem(string $name, string $item): void
    {
        $path = $this->menuItemPathIn($name, $item);

        if ($path === null) {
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
        $path = $this->menuItemPathIn($name, $item);

        if ($path === null) {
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
     * Makes the item the last child of its sibling above, when the item and its children still fit in the field's depth.
     */
    public function indentMenuItem(string $name, string $item): void
    {
        $field = $this->editableMenuItems($name);
        $path = $field === null ? null : $this->menuItemPath($item, $field->getMaxDepth());

        if ($field === null || $path === null) {
            return;
        }

        $listKey = $this->menuSiblingsKey($name, $path);
        $list = $this->menuList($listKey);
        $index = $path[count($path) - 1];

        if ($index < 1 || ! array_key_exists($index, $list) || ! is_array($list[$index - 1] ?? null)) {
            return;
        }

        if (count($path) + MenuItems::height($list[$index]) > $this->menuDepth($field)) {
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
        $path = $this->menuItemPathIn($name, $item);

        if ($path === null || count($path) < 2) {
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
     * Puts the item of that id, with its children, among the children of the item `$parent` (the top level when
     * empty) at `$position`, counted without the moved item. What a drag ends with, so the items are named by their
     * ids: the rows the browser saw may have other indexes by now. Nothing changes when either is not there, when the
     * parent is the item or sits under it, or when the item and its children would go deeper than the field allows.
     */
    public function placeMenuItem(string $name, string $item, string $parent, int $position): void
    {
        $field = $this->editableMenuItems($name);

        if ($field === null || $item === '' || $item === $parent) {
            return;
        }

        $moved = null;
        $tree = $this->menuTreeWithout($this->menuList($this->menuItemsModel($name)), $item, $moved);

        if ($moved === null) {
            return;
        }

        // a parent inside the moved item left the tree with it, so it has no level
        $level = $parent === '' ? 0 : $this->menuItemLevel($tree, $parent);

        if ($level === null || $level + MenuItems::height($moved) > $this->menuDepth($field)) {
            return;
        }

        $placed = false;
        $tree = $this->menuTreeWith($tree, $parent, max(0, $position), $moved, $placed);

        if ($placed) {
            data_set($this, $this->menuItemsModel($name), $tree);
        }
    }

    /**
     * The tree without the item of that id, which is handed back in `$taken` (left as it was when it is not there).
     *
     * @param  list<array<array-key, mixed>>  $items
     * @param  array<array-key, mixed>|null  $taken
     * @return list<array<array-key, mixed>>
     */
    private function menuTreeWithout(array $items, string $id, ?array &$taken): array
    {
        $kept = [];

        foreach ($items as $item) {
            if ($taken === null && ($item['id'] ?? null) === $id) {
                $taken = $item;

                continue;
            }

            if ($taken === null) {
                $item['children'] = $this->menuTreeWithout($this->menuChildren($item), $id, $taken);
            }

            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * The level the item of that id sits at (1 is the top), or null when it is not in the tree.
     *
     * @param  list<array<array-key, mixed>>  $items
     */
    private function menuItemLevel(array $items, string $id, int $level = 1): ?int
    {
        foreach ($items as $item) {
            if (($item['id'] ?? null) === $id) {
                return $level;
            }

            $found = $this->menuItemLevel($this->menuChildren($item), $id, $level + 1);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The tree with an item put among the children of the item of id `$parent` (the list itself when empty) at a
     * position, the end when the position is past it. `$placed` says whether the parent was found.
     *
     * @param  list<array<array-key, mixed>>  $items
     * @param  array<array-key, mixed>  $moved
     * @return list<array<array-key, mixed>>
     */
    private function menuTreeWith(array $items, string $parent, int $position, array $moved, bool &$placed): array
    {
        if ($parent === '') {
            array_splice($items, min($position, count($items)), 0, [$moved]);
            $placed = true;

            return $items;
        }

        $tree = [];

        foreach ($items as $item) {
            if (! $placed) {
                $item['children'] = $this->menuTreeWith($this->menuChildren($item), ($item['id'] ?? null) === $parent ? '' : $parent, $position, $moved, $placed);
            }

            $tree[] = $item;
        }

        return $tree;
    }

    /**
     * An item's children that are arrays, indexed from 0.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<array<array-key, mixed>>
     */
    private function menuChildren(array $item): array
    {
        return array_values(array_filter((array) ($item['children'] ?? []), is_array(...)));
    }

    /**
     * The indexes of an item of that editable field, or null when there is no such field or the path is not one.
     *
     * @return list<int>|null
     */
    private function menuItemPathIn(string $name, string $item): ?array
    {
        $field = $this->editableMenuItems($name);

        return $field === null ? null : $this->menuItemPath($item, $field->getMaxDepth());
    }

    /**
     * The indexes of an item path such as `0.2.1` (at most `$maxDepth` of them), or null when it is not one. An empty
     * path is the top level, where `$allowTop` allows it.
     *
     * @return list<int>|null
     */
    private function menuItemPath(string $path, int $maxDepth, bool $allowTop = false): ?array
    {
        if ($path === '') {
            return $allowTop ? [] : null;
        }

        if (preg_match('/^\d{1,4}(\.\d{1,4}){0,'.($maxDepth - 1).'}$/', $path) !== 1) {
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
