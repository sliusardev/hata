<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Rules\LinkTargets;
use Illuminate\Support\Str;

/**
 * A tree of menu items, at most three levels deep: each an optional label (empty: the public side shows the target's
 * title) and a link (`MenuLink`: a record by its group, the home page, a type's list, a URL or a resource's record).
 * Stored as `list<array{id: string, label: ?string, link: array{kind, group?, type?, url?, resource?, record?},
 * children: list<…>}>`; `id` is a short random string made on the server when an item is added, for the admin's keys.
 * The items belong to each translation: the field is never shared, never a repeater's sub-field and never a theme
 * setting.
 */
class MenuItems extends Field
{
    /**
     * The deepest level an item may sit at (1 is the top).
     */
    public const int MAX_DEPTH = 3;

    /**
     * An item id as stored: letters, digits, `-` and `_`.
     */
    private const string ID_FORMAT = '/^[A-Za-z0-9_-]{1,32}$/';

    public int $maxItems = 200;

    /**
     * The most items the tree holds on all its levels together (200 unless set).
     */
    public function maxItems(int $max): static
    {
        $this->maxItems = max(1, $max);

        return $this;
    }

    /**
     * The tree's own rules and the number of its items, then on each of the three levels: an item is an array with an
     * id, a label and a required link, and its children are a list; an item on the third level has no children.
     */
    public function rulesAt(string $attribute): array
    {
        $targets = new LinkTargets;
        $rules = [$attribute => [...$this->validationRules(), $this->countRule()]];
        $prefix = "{$attribute}.*";

        for ($level = 1; $level <= self::MAX_DEPTH; $level++) {
            $rules[$prefix] = ['array'];
            $rules["{$prefix}.id"] = ['nullable', 'string', 'max:32'];
            $rules["{$prefix}.label"] = ['nullable', 'string', 'max:255'];
            $rules = [...$rules, ...Link::linkRules("{$prefix}.link", true, $targets)];

            if ($level < self::MAX_DEPTH) {
                $rules["{$prefix}.children"] = ['nullable', 'array', 'list'];
                $prefix .= '.children.*';
            } else {
                $rules["{$prefix}.children"] = [$this->tooDeepRule()];
            }
        }

        return $rules;
    }

    protected function typeRules(): array
    {
        return ['array', 'list'];
    }

    /**
     * @return list<array{id: string, label: string|null, link: array{kind: string, group?: int, type?: string, url?: string, resource?: string, record?: int|string}, children: list<mixed>}>
     */
    public function toStorage(mixed $formValue): mixed
    {
        $ids = [];

        return $this->storedItems($formValue, 1, $ids);
    }

    /**
     * The tree as the form binds it: every item with its id, its label as text, its link with every key and its
     * children.
     *
     * @return list<array<string, mixed>>
     */
    public function toForm(mixed $stored): mixed
    {
        return $this->formItems($stored, 1);
    }

    /**
     * A new item of the form: a new id, no label, a link to a record not chosen yet, no children.
     *
     * @return array{id: string, label: string, link: array{kind: string, group: int|null, type: string, url: string, resource: string, record: int|string|null}, children: list<mixed>}
     */
    public function emptyItem(): array
    {
        return ['id' => self::newId(), 'label' => '', 'link' => MenuLink::formValue(null, MenuLink::KIND_ENTRY), 'children' => []];
    }

    /**
     * How many items a tree holds on all its levels.
     */
    public static function countItems(mixed $items): int
    {
        $count = 0;

        foreach (self::items($items) as $item) {
            $count += 1 + self::countItems($item['children'] ?? null);
        }

        return $count;
    }

    /**
     * How many levels an item spans with its children (1 for an item without children).
     *
     * @param  array<array-key, mixed>  $item
     */
    public static function height(array $item): int
    {
        $deepest = 0;

        foreach (self::items($item['children'] ?? null) as $child) {
            $deepest = max($deepest, self::height($child));
        }

        return 1 + $deepest;
    }

    /**
     * The tree as the rows the editor draws, one after another with each item's children right after it: the item,
     * its indexes (`0.2`), its level, its form path, whether it is the first or the last of its siblings, and the
     * indexes of its parent and of the sibling above (null when there is none).
     *
     * @return list<array{item: array<array-key, mixed>, path: string, level: int, model: string, first: bool, last: bool, parent: string|null, above: string|null}>
     */
    public static function rows(mixed $items, string $model, ?string $parent = null, int $level = 1): array
    {
        $rows = [];
        $items = self::items($items);

        foreach ($items as $index => $item) {
            $path = $parent === null ? (string) $index : "{$parent}.{$index}";
            $itemModel = $level === 1 ? "{$model}.{$index}" : "{$model}.children.{$index}";

            $rows[] = [
                'item' => $item,
                'path' => $path,
                'level' => $level,
                'model' => $itemModel,
                'first' => $index === 0,
                'last' => $index === count($items) - 1,
                'parent' => $parent,
                'above' => $index === 0 ? null : ($parent === null ? (string) ($index - 1) : $parent.'.'.($index - 1)),
            ];

            if ($level < self::MAX_DEPTH) {
                $rows = [...$rows, ...self::rows($item['children'] ?? null, $itemModel, $path, $level + 1)];
            }
        }

        return $rows;
    }

    public function view(): string
    {
        return 'menu-items';
    }

    public function holdsLinks(): bool
    {
        return true;
    }

    public function links(mixed $value): array
    {
        $links = [];

        foreach (self::items($value) as $item) {
            $link = MenuLink::from($item['link'] ?? null);

            if ($link !== null) {
                $links[] = $link;
            }

            $links = [...$links, ...$this->links($item['children'] ?? null)];
        }

        return $links;
    }

    /**
     * Menu items belong to each translation.
     */
    public function canBeShared(): bool
    {
        return false;
    }

    /**
     * A tree is never a sub-field of a list.
     */
    public function canSitIn(RowPlace $place): bool
    {
        return false;
    }

    /**
     * Its rows are added, removed and moved by the form's actions.
     */
    public function holdsRows(): bool
    {
        return true;
    }

    /**
     * The theme settings page has no tree actions or record picker.
     */
    public function usableInThemeSettings(): bool
    {
        return false;
    }

    public static function newId(): string
    {
        return Str::lower(Str::random(8));
    }

    /**
     * @param  array<string, true>  $ids  the ids taken so far, so a repeated or malformed id gets a new one
     * @return list<array{id: string, label: string|null, link: array{kind: string, group?: int, type?: string, url?: string, resource?: string, record?: int|string}, children: list<mixed>}>
     */
    private function storedItems(mixed $items, int $level, array &$ids): array
    {
        $stored = [];

        foreach (self::items($items) as $item) {
            $link = MenuLink::from($item['link'] ?? null);

            if ($link === null) {
                continue;
            }

            $id = $item['id'] ?? null;

            if (! is_string($id) || preg_match(self::ID_FORMAT, $id) !== 1 || isset($ids[$id])) {
                $id = self::newId();
            }

            $ids[$id] = true;
            $label = $item['label'] ?? null;

            $stored[] = [
                'id' => $id,
                'label' => is_string($label) && trim($label) !== '' ? trim($label) : null,
                'link' => $link->toArray(),
                'children' => $level < self::MAX_DEPTH ? $this->storedItems($item['children'] ?? null, $level + 1, $ids) : [],
            ];
        }

        return $stored;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function formItems(mixed $items, int $level): array
    {
        $form = [];

        foreach (self::items($items) as $item) {
            $id = $item['id'] ?? null;
            $label = $item['label'] ?? null;

            $form[] = [
                'id' => is_string($id) && preg_match(self::ID_FORMAT, $id) === 1 ? $id : self::newId(),
                'label' => is_string($label) ? $label : '',
                'link' => MenuLink::formValue(MenuLink::from($item['link'] ?? null), MenuLink::KIND_ENTRY),
                'children' => $level < self::MAX_DEPTH ? $this->formItems($item['children'] ?? null, $level + 1) : [],
            ];
        }

        return $form;
    }

    /**
     * A list's items that are arrays, in order.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    private function countRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (self::countItems($value) > $this->maxItems) {
                $fail('hata::content.form.menu.too_many')->translate(['max' => $this->maxItems]);
            }
        };
    }

    private function tooDeepRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== []) {
                $fail('hata::content.form.menu.too_deep')->translate(['depth' => self::MAX_DEPTH]);
            }
        };
    }
}
