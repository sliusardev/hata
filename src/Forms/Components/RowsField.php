<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The core of a field whose value is an ordered list of items, each holding the values of sub-fields: a `Repeater`'s
 * rows (one set of sub-fields) and a `Builder`'s blocks (a set per kind). A subclass says which fields an item holds
 * (`fieldsOf()`), where its values are (`dataOf()`, `withData()`), what a new item is (`emptyItem()`) and how its
 * header reads (`itemHeader()`); the walks over the values here (storage, form, rules, media, links, search) go
 * through those, one level into a list a sub-field holds (a repeater in a block).
 *
 * The form's state gives every item a key (`ROW_KEY`), so the admin keeps an item's inputs with it when items are
 * added, moved or removed, and keeps which items are folded; the key is never stored. An item whose kind is unknown
 * (`fieldsOf()` null) is kept as it is stored: written back untouched, never validated, searched or walked for media
 * or links. The form's row actions (`HasRows`) add, move, remove, clone and fold items by the list's path.
 */
abstract class RowsField extends Field
{
    /**
     * The form's key of an item. Only in the form's state, never stored.
     */
    public const string ROW_KEY = '_key';

    /**
     * The names of a list's built-in row actions (`addAction()` …), in the field's action placement.
     */
    public const array ROW_ACTIONS = ['add', 'delete', 'clone', 'reorder', 'collapse'];

    public int $maxRows = 50;

    public int $minRows = 0;

    /**
     * Whether `maxItems()` was given, so `Repeater::relationship()` keeps it rather than the relation's own default.
     */
    public bool $maxRowsGiven = false;

    /**
     * Whether an item folds to its header (on by default: a folded item mounts none of its inputs).
     */
    public bool $isCollapsible = true;

    /**
     * Whether the items start folded when the form opens (a new item opens).
     */
    public bool $startsCollapsed = false;

    /**
     * Whether an item's menu offers Duplicate.
     */
    public bool $isCloneable = false;

    /**
     * Whether the items change places: a drag by the handle and the up and down buttons (on by default, as Filament's).
     */
    public bool $isReorderable = true;

    /**
     * The fields an item holds, or null when the item's kind is unknown.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<Field>|null
     */
    abstract public function fieldsOf(array $item): ?array;

    /**
     * An item's values by sub-field name (a row itself; a block's `data`).
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    abstract public function dataOf(array $item): array;

    /**
     * The item with these values in place of its own.
     *
     * @param  array<array-key, mixed>  $item
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    abstract public function withData(array $item, array $data): array;

    /**
     * A new item of the form's state, with its key; `$type` is a block's name, null for a row. Null when there is no
     * such item to add (a kind the field does not declare).
     *
     * @return array<array-key, mixed>|null
     */
    abstract public function emptyItem(?string $type = null): ?array;

    /**
     * The header of an item: its label and its first non-empty text value; `$labelKey` is the list's label key in the
     * form (`subFieldLabel()`), null where the form gives none.
     *
     * @param  array<array-key, mixed>  $item
     */
    abstract public function itemHeader(array $item, int $index, ?string $labelKey = null): string;

    /**
     * Where an item's sub-fields' labels are under the list's label key: `fields` for a row, `blocks.<type>.fields`
     * for a block.
     *
     * @param  array<array-key, mixed>  $item
     */
    abstract protected function labelPathOf(array $item): string;

    /**
     * Every field an item of any kind may hold, so the field knows whether it holds media, links or rich text without
     * a value.
     *
     * @return list<Field>
     */
    abstract public function schemaFields(): array;

    /**
     * The fewest items the field takes.
     *
     * @throws InvalidArgumentException when `$min` is below 0
     */
    public function minItems(int $min): static
    {
        $this->minRows = $min >= 0 ? $min : throw new InvalidArgumentException("The field [{$this->name}] takes minItems() of 0 or more, not {$min}.");

        return $this;
    }

    /**
     * The most items the field takes (50 unless set).
     *
     * @throws InvalidArgumentException when `$max` is below 1
     */
    public function maxItems(int $max): static
    {
        $this->maxRows = $max >= 1 ? $max : throw new InvalidArgumentException("The field [{$this->name}] takes maxItems() of 1 or more, not {$max}.");
        $this->maxRowsGiven = true;

        return $this;
    }

    /**
     * Whether an item folds to its header (on by default, unlike Filament's: a folded item mounts no editor).
     */
    public function collapsible(bool $on = true): static
    {
        $this->isCollapsible = $on;

        return $this;
    }

    /**
     * The items start folded when the form opens; a new item opens.
     */
    public function collapsed(bool $on = true): static
    {
        $this->startsCollapsed = $on;

        return $this;
    }

    /**
     * Whether the items change places (Filament's name): `false` draws no drag handle and no up and down buttons, and
     * the page refuses a move. A read-only form draws neither anyway.
     */
    public function reorderable(bool $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    /**
     * The changes of the list's row actions, by name (`addAction()` …): each a closure given the action, as an owner's
     * override map has them (`fn (Action $action) => $action->label('…')`).
     *
     * @var array<string, Closure>
     */
    public array $rowActionModifiers = [];

    /**
     * Changes the list's Add action (Filament's name): `->addAction(fn (Action $action) => $action->label('Add a slide'))`.
     */
    public function addAction(Closure $callback): static
    {
        return $this->modifyListAction('add', $callback);
    }

    /**
     * Changes an item's Remove action (Filament's name).
     */
    public function deleteAction(Closure $callback): static
    {
        return $this->modifyListAction('delete', $callback);
    }

    /**
     * Changes an item's Duplicate action (Filament's name; on a `cloneable()` list).
     */
    public function cloneAction(Closure $callback): static
    {
        return $this->modifyListAction('clone', $callback);
    }

    /**
     * Changes the move of an item, its drag and its up and down (Filament's name; on a `reorderable()` list).
     */
    public function reorderAction(Closure $callback): static
    {
        return $this->modifyListAction('reorder', $callback);
    }

    /**
     * Changes an item's fold (Filament's name; on a `collapsible()` list).
     */
    public function collapseAction(Closure $callback): static
    {
        return $this->modifyListAction('collapse', $callback);
    }

    /**
     * The row actions' changes, then the field's own actions.
     *
     * @internal the action runner
     *
     * @return array<array-key, mixed>
     */
    public function actionMap(): array
    {
        return [...$this->rowActionModifiers, ...parent::actionMap()];
    }

    private function modifyListAction(string $name, Closure $callback): static
    {
        $this->rowActionModifiers[$name] = $callback;

        return $this;
    }

    /**
     * An item's menu offers Duplicate: a copy of its values right after it.
     */
    public function cloneable(bool $on = true): static
    {
        $this->isCloneable = $on;

        return $this;
    }

    /**
     * The path of an item's values inside the list's state, from its index (`2` for a row, `2.data` for a block); `*`
     * for every item.
     */
    public function dataPathOf(int|string $index): string
    {
        return (string) $index;
    }

    /**
     * Whether the list may take the item next to its items (the list is under `maxItems()`; a subclass adds its own
     * limits).
     *
     * @param  list<array<array-key, mixed>>  $items
     * @param  array<array-key, mixed>  $item
     */
    public function canAddItem(array $items, array $item): bool
    {
        return count($items) < $this->maxRows;
    }

    /**
     * The value's items that are arrays, in order.
     *
     * @return list<array<array-key, mixed>>
     */
    public function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * A copy of a form item with a new key, its nested rows' too.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    public function cloneItem(array $item): array
    {
        $fields = $this->fieldsOf($item);

        if ($fields !== null) {
            $data = $this->dataOf($item);

            foreach ($fields as $field) {
                if ($field instanceof self && array_key_exists($field->name, $data)) {
                    $data[$field->name] = array_map($field->cloneItem(...), $field->items($data[$field->name]));
                }
            }

            $item = $this->withData($item, $data);
        }

        $item[self::ROW_KEY] = self::newKey();

        return $item;
    }

    /**
     * Every key of the value's nested rows (the rows of a block's repeaters).
     *
     * @return list<string>
     */
    public function nestedKeys(mixed $formValue): array
    {
        $keys = [];

        $this->eachNested($formValue, function (self $field, mixed $value) use (&$keys): void {
            foreach ($field->items($value) as $row) {
                if (is_string($row[self::ROW_KEY] ?? null)) {
                    $keys[] = $row[self::ROW_KEY];
                }
            }

            $keys = [...$keys, ...$field->nestedKeys($value)];
        });

        return $keys;
    }

    /**
     * The keys of the items a path inside the value runs through (`1.text`: the second item's; `2.data.items.0.answer`:
     * the third item's and the first row's of its `items`), so a validation error opens the items that hold it.
     *
     * @return list<string>
     */
    public function itemKeysAt(mixed $formValue, string $path): array
    {
        $index = explode('.', $path, 2)[0];
        $list = $this->items($formValue);

        if (! ctype_digit($index) || ! is_array($list[(int) $index] ?? null)) {
            return [];
        }

        $item = $list[(int) $index];
        $keys = is_string($item[self::ROW_KEY] ?? null) ? [$item[self::ROW_KEY]] : [];
        $prefix = $this->dataPathOf((int) $index).'.';

        if (! str_starts_with($path, $prefix)) {
            return $keys;
        }

        $rest = substr($path, strlen($prefix));
        $data = $this->dataOf($item);

        foreach ($this->fieldsOf($item) ?? [] as $field) {
            if ($field instanceof self && str_starts_with($rest, $field->name.'.')) {
                return [...$keys, ...$field->itemKeysAt($data[$field->name] ?? null, substr($rest, strlen($field->name) + 1))];
            }
        }

        return $keys;
    }

    /**
     * The list's own rules (an array, a list, the number of items), an item must be an array, and each sub-field's
     * rules in every item (`<attribute>.*.<sub>`) when every item holds the same fields. A field with a set of fields
     * per kind adds the items' rules itself.
     */
    public function rulesAt(string $attribute): array
    {
        $rules = [$attribute => $this->validationRules(), "{$attribute}.*" => ['array']];
        $path = $this->dataPathOf('*');

        foreach ($this->fieldsOf([]) ?? [] as $field) {
            $rules = [...$rules, ...$field->rulesAt("{$attribute}.{$path}.{$field->name}")];
        }

        return $rules;
    }

    protected function typeRules(): array
    {
        return ['array', 'list', ...($this->minRows > 0 ? ["min:{$this->minRows}"] : []), "max:{$this->maxRows}"];
    }

    /**
     * The label of a sub-field in an item, for its input and its validation messages: its own `label()`, else the
     * line under the list's label key `$labelKey` (`<list>.fields.<name>` for a row, `<list>.blocks.<block>.fields.<name>`
     * for a block; a group's `label` line for a list's own label), else the field's own label where the site or Hata
     * has one (`hata_content.fields.<name>`), else the headline of its name.
     *
     * @param  array<array-key, mixed>  $item
     */
    public function subFieldLabel(array $item, Field $field, ?string $labelKey): string
    {
        if ($field->labelKey !== null) {
            return $field->labelText();
        }

        $key = $this->subFieldLabelKey($item, $field, $labelKey);
        $label = $key === null ? null : VendorTranslations::labelAt($key);

        return $label ?? VendorTranslations::labelAt($field->ownLabelKey()) ?? Str::headline($field->name);
    }

    /**
     * The translation key of a sub-field's label under the list's label key (`subFieldLabel()`), where a nested list
     * reads its own items' labels; null without one.
     *
     * @param  array<array-key, mixed>  $item
     */
    public function subFieldLabelKey(array $item, Field $field, ?string $labelKey): ?string
    {
        return $field->labelKey ?? ($labelKey === null ? null : "{$labelKey}.{$this->labelPathOf($item)}.{$field->name}");
    }

    /**
     * The labels of the values of the items of a form value at `$attribute`, keyed by their attributes
     * (`<attribute>.<index>.<data path>.<name>`, a nested list's rows' too), so a validation message names the field
     * as its input does.
     *
     * @return array<string, string>
     */
    public function attributeLabelsAt(string $attribute, mixed $formValue, ?string $labelKey): array
    {
        $labels = [];

        foreach ($this->items($formValue) as $index => $item) {
            $data = $this->dataOf($item);

            foreach ($this->fieldsOf($item) ?? [] as $field) {
                $at = "{$attribute}.{$this->dataPathOf($index)}.{$field->name}";
                $labels[$at] = $this->subFieldLabel($item, $field, $labelKey);

                if ($field instanceof self) {
                    $labels = [...$labels, ...$field->attributeLabelsAt($at, $data[$field->name] ?? null, $this->subFieldLabelKey($item, $field, $labelKey))];
                }
            }
        }

        return $labels;
    }

    /**
     * Each item through its sub-fields' `toStorage()`, without its key; an item of an unknown kind as it is.
     *
     * @return list<array<array-key, mixed>>
     */
    final public function toStorage(mixed $formValue): mixed
    {
        $stored = [];

        foreach ($this->items($formValue) as $item) {
            unset($item[self::ROW_KEY]);
            $fields = $this->fieldsOf($item);

            if ($fields === null) {
                $stored[] = $item;

                continue;
            }

            $data = $this->dataOf($item);
            $values = [];

            foreach ($fields as $field) {
                $values[$field->name] = $field->toStorage($data[$field->name] ?? null);
            }

            $stored[] = $this->withData($item, $values);
        }

        return $stored;
    }

    /**
     * The items as the form binds them, each through its sub-fields' `toForm()` and with a new key; an item of an
     * unknown kind as it is stored.
     *
     * @return list<array<array-key, mixed>>
     */
    final public function toForm(mixed $stored): mixed
    {
        $form = [];

        foreach ($this->items($stored) as $item) {
            unset($item[self::ROW_KEY]);
            $fields = $this->fieldsOf($item);

            if ($fields !== null) {
                $data = $this->dataOf($item);
                $values = [];

                foreach ($fields as $field) {
                    $values[$field->name] = $field->toForm($data[$field->name] ?? null);
                }

                $item = $this->withData($item, $values);
            }

            $form[] = [self::ROW_KEY => self::newKey(), ...$item];
        }

        return $form;
    }

    /**
     * The form items with the keys of the items at the same place in `$before`, at every level: an item whose kind
     * is known in both keeps its nested rows' keys too. An item past the end of `$before` keeps its own key.
     *
     * @return list<array<array-key, mixed>>
     */
    final public function withKeysOf(mixed $formValue, mixed $before): array
    {
        $old = $this->items($before);
        $items = [];

        foreach ($this->items($formValue) as $index => $item) {
            $was = $old[$index] ?? null;

            if ($was !== null) {
                if (is_string($was[self::ROW_KEY] ?? null)) {
                    $item[self::ROW_KEY] = $was[self::ROW_KEY];
                }

                $fields = $this->fieldsOf($item);

                if ($fields !== null && $this->fieldsOf($was) !== null) {
                    $data = $this->dataOf($item);
                    $wasData = $this->dataOf($was);

                    foreach ($fields as $field) {
                        if ($field instanceof self && array_key_exists($field->name, $data)) {
                            $data[$field->name] = $field->withKeysOf($data[$field->name], $wasData[$field->name] ?? null);
                        }
                    }

                    $item = $this->withData($item, $data);
                }
            }

            $items[] = $item;
        }

        return $items;
    }

    final public function holdsMedia(): bool
    {
        return array_any($this->schemaFields(), fn (Field $field): bool => $field->holdsMedia());
    }

    final public function holdsLinks(): bool
    {
        return array_any($this->schemaFields(), fn (Field $field): bool => $field->holdsLinks());
    }

    /**
     * Whether an item may hold rich text (an editor, or a nested list holding one).
     */
    public function holdsRichText(): bool
    {
        return array_any($this->schemaFields(), fn (Field $field): bool => $field instanceof RichEditor || ($field instanceof self && $field->holdsRichText()));
    }

    final public function links(mixed $value): array
    {
        $links = [];

        $this->eachValue($value, function (Field $field, mixed $value) use (&$links): void {
            if ($field->holdsLinks()) {
                $links = [...$links, ...$field->links($value)];
            }
        });

        return $links;
    }

    /**
     * The files the items hold: their pickers' and the images of their rich text, in order, once each.
     */
    final public function mediaIds(mixed $stored): array
    {
        $ids = [];

        $this->eachValue($stored, function (Field $field, mixed $value) use (&$ids): void {
            if ($field->holdsMedia()) {
                $ids = [...$ids, ...$field->mediaIds($value)];
            }
        });

        return array_values(array_unique($ids));
    }

    /**
     * The files of the items' pickers, without the images of their rich text, in order, once each.
     *
     * @return list<int>
     */
    public function pickerMediaIds(mixed $formValue): array
    {
        $ids = [];

        $this->eachValue($formValue, function (Field $field, mixed $value) use (&$ids): void {
            $ids = [...$ids, ...match (true) {
                $field instanceof RichEditor, ! $field->holdsMedia() => [],
                $field instanceof self => $field->pickerMediaIds($value),
                default => $field->mediaIds($value),
            }];
        });

        return array_values(array_unique($ids));
    }

    /**
     * The images of the items' rich text (`BodySanitizer::mediaIds()`), in order, once each.
     *
     * @return list<int>
     */
    public function editorImageIds(mixed $formValue): array
    {
        $ids = [];
        $sanitizer = app(BodySanitizer::class);

        $this->eachValue($formValue, function (Field $field, mixed $value) use (&$ids, $sanitizer): void {
            $ids = [...$ids, ...match (true) {
                $field instanceof RichEditor => is_string($value) ? $sanitizer->mediaIds($value) : [],
                $field instanceof self => $field->editorImageIds($value),
                default => [],
            }];
        });

        return array_values(array_unique($ids));
    }

    /**
     * Every item without the file: each sub-field that holds media drops it as it would on its own; an item of an
     * unknown kind stays as it is.
     */
    final public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        if (! is_array($stored)) {
            return $stored;
        }

        return array_map(function (array $item) use ($mediaId): array {
            $fields = $this->fieldsOf($item);

            if ($fields === null) {
                return $item;
            }

            $data = $this->dataOf($item);

            foreach ($fields as $field) {
                if ($field->holdsMedia() && array_key_exists($field->name, $data)) {
                    $data[$field->name] = $field->withoutMedia($data[$field->name], $mediaId);
                }
            }

            return $this->withData($item, $data);
        }, $this->items($stored));
    }

    /**
     * The text of the items' `TextInput`, `Textarea` and `RichEditor` values (and of their nested rows'), joined by
     * spaces.
     */
    public function searchText(mixed $stored): string
    {
        $texts = [];

        $this->eachValue($stored, function (Field $field, mixed $value) use (&$texts): void {
            $text = match (true) {
                $field instanceof TextInput, $field instanceof Textarea, $field instanceof RichEditor, $field instanceof self => $field->searchText($value),
                default => '',
            };

            if ($text !== '') {
                $texts[] = $text;
            }
        });

        return implode(' ', $texts);
    }

    /**
     * A row list adds, moves and removes its items through the form's row actions.
     */
    public function holdsRows(): bool
    {
        return true;
    }

    /**
     * Items belong to each translation.
     */
    public function canBeShared(): bool
    {
        return false;
    }

    /**
     * The theme settings page has no row actions.
     */
    public function usableInThemeSettings(): bool
    {
        return false;
    }

    /**
     * A new item key.
     */
    protected static function newKey(): string
    {
        return Str::lower(Str::random(10));
    }

    /**
     * The first non-empty `TextInput` or `Textarea` value of an item's values, cut to a line; for an item without one,
     * its first non-empty `RichEditor` value without its tags (two text blocks are told apart by how they begin);
     * null when there is neither.
     *
     * @param  list<Field>  $fields
     * @param  array<array-key, mixed>  $data
     */
    protected static function firstText(array $fields, array $data): ?string
    {
        $rich = null;

        foreach ($fields as $field) {
            $value = $data[$field->name] ?? null;

            if (($field instanceof TextInput || $field instanceof Textarea) && is_scalar($value) && trim((string) $value) !== '') {
                return self::line((string) $value);
            }

            if ($rich === null && $field instanceof RichEditor && $field->searchText($value) !== '') {
                $rich = $field->searchText($value);
            }
        }

        return $rich === null ? null : self::line($rich);
    }

    /**
     * A text on one line, cut to 60 characters.
     */
    private static function line(string $text): string
    {
        return Str::limit((string) preg_replace('/\s+/u', ' ', trim($text)), 60);
    }

    /**
     * Calls `$visit` with each sub-field of every item of a known kind and its value there.
     *
     * @param  callable(Field, mixed): void  $visit
     */
    private function eachValue(mixed $value, callable $visit): void
    {
        foreach ($this->items($value) as $item) {
            $data = $this->dataOf($item);

            foreach ($this->fieldsOf($item) ?? [] as $field) {
                $visit($field, $data[$field->name] ?? null);
            }
        }
    }

    /**
     * Calls `$visit` with each nested list (a sub-field that is a list) of every item and its value there.
     *
     * @param  callable(self, mixed): void  $visit
     */
    private function eachNested(mixed $value, callable $visit): void
    {
        $this->eachValue($value, function (Field $field, mixed $value) use ($visit): void {
            if ($field instanceof self) {
                $visit($field, $value);
            }
        });
    }
}
