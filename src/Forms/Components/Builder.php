<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\FormPlace;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * A list of blocks, each of a kind declared in code with its own fields (Filament's `Builder`): the parts of a landing
 * page in the order the editor chooses. Stored as `list<array{type: string, data: array}>`, each block's values
 * through its kind's fields' `toStorage()`; the form's state adds the row key to every block and nested row. A block
 * may hold a plain `Repeater` (one level of rows inside a block). A block whose kind the field no longer declares is
 * kept as it is stored (`RowsField`); an item with no `type` is no block and is dropped. The blocks belong to each
 * translation: a builder is never shared nor translatable, and sits in no item and no theme setting.
 */
class Builder extends RowsField
{
    /**
     * The kinds, by name.
     *
     * @var array<string, Block>
     */
    public array $blocks = [];

    /** The key the form reads the field's label from (`labelledUnder()`). */
    private ?string $formLabelKey = null;

    public ?string $addActionLabel = null;

    /**
     * The kinds of block the field holds; names are unique.
     *
     * @param  list<Block>  $blocks
     *
     * @throws InvalidArgumentException when a name is declared twice
     */
    public function blocks(array $blocks): static
    {
        $byName = [];

        foreach ($blocks as $block) {
            if (isset($byName[$block->name])) {
                throw new InvalidArgumentException("The block [{$block->name}] of the builder [{$this->name}] is declared twice.");
            }

            $byName[$block->name] = $block;
        }

        $this->blocks = $byName;

        return $this;
    }

    /**
     * The Add button's text (a translation key or a text); "Add a block" by default.
     */
    public function addActionLabel(string $label): static
    {
        $this->addActionLabel = $label;

        return $this;
    }

    /**
     * The kind of that name, or null when the field does not declare it.
     */
    public function block(string $type): ?Block
    {
        return $this->blocks[$type] ?? null;
    }

    /**
     * How many blocks of the kind the value holds.
     */
    public function countOf(mixed $value, string $type): int
    {
        return count(array_filter($this->items($value), fn (array $item): bool => $item['type'] === $type));
    }

    /**
     * The value's blocks: its items that are arrays with a `type`.
     *
     * @return list<array<array-key, mixed>>
     */
    public function items(mixed $value): array
    {
        return array_values(array_filter(parent::items($value), fn (array $item): bool => is_string($item['type'] ?? null) && $item['type'] !== ''));
    }

    public function fieldsOf(array $item): ?array
    {
        return is_string($item['type'] ?? null) ? $this->block($item['type'])?->fields : null;
    }

    public function dataOf(array $item): array
    {
        return is_array($item['data'] ?? null) ? $item['data'] : [];
    }

    /**
     * The block with these values in its `data`; its key and its type stay, nothing else.
     */
    public function withData(array $item, array $data): array
    {
        return [
            ...(array_key_exists(self::ROW_KEY, $item) ? [self::ROW_KEY => $item[self::ROW_KEY]] : []),
            'type' => $item['type'] ?? null,
            'data' => $data,
        ];
    }

    public function dataPathOf(int|string $index): string
    {
        return "{$index}.data";
    }

    /**
     * A new block of the kind: every field's default (else its empty value) and a new key; null for a kind the field
     * does not declare.
     */
    public function emptyItem(?string $type = null): ?array
    {
        $block = $type === null ? null : $this->block($type);

        if ($block === null) {
            return null;
        }

        $data = [];

        foreach ($block->fields as $field) {
            $data[$field->name] = $field->formValueOf(null, false);
        }

        return [self::ROW_KEY => self::newKey(), 'type' => $block->name, 'data' => $data];
    }

    /**
     * Under `maxItems()`, and under its kind's `Block::maxItems()`; never a block of an unknown kind (a copy of one).
     */
    public function canAddItem(array $items, array $item): bool
    {
        $block = is_string($item['type'] ?? null) ? $this->block($item['type']) : null;

        return $block !== null
            && parent::canAddItem($items, $item)
            && ($block->maxItems === null || $this->countOf($items, $block->name) < $block->maxItems);
    }

    /**
     * Whether the picker offers the kind next to the items (the field and the kind under their limits).
     *
     * @param  list<array<array-key, mixed>>  $items
     */
    public function canAddBlock(array $items, Block $block): bool
    {
        return $this->canAddItem($items, ['type' => $block->name]);
    }

    /**
     * The kind's label, and the block's first non-empty text value or, for a block without one, the rows of its
     * first list ("Hero · Welcome", "FAQ · 3 rows"); "Unknown block (<type>)" for a kind the field does not declare.
     */
    public function itemHeader(array $item, int $index, ?string $labelKey = null): string
    {
        $type = is_string($item['type'] ?? null) ? $item['type'] : '';
        $block = $this->block($type);

        if ($block === null) {
            return __('hata::content.form.builder.unknown', ['type' => $type]);
        }

        $data = $this->dataOf($item);
        $label = $this->blockLabel($block, $labelKey, $data);
        $text = self::firstText($block->fields, $data);

        if ($text === null) {
            foreach ($block->fields as $field) {
                if ($field instanceof RowsField) {
                    $rows = count($field->items($data[$field->name] ?? null));
                    $text = $rows > 0 ? trans_choice('hata::content.form.builder.rows', $rows) : null;

                    break;
                }
            }
        }

        return $text === null ? $label : "{$label} · {$text}";
    }

    /**
     * The kind's name in the picker and the header (`Block::labelFor()`): its `label()`, else the site's line
     * `<field's label key>.blocks.<block>.label`, else the headline of its name.
     *
     * @param  array<array-key, mixed>|null  $state
     */
    public function blockLabel(Block $block, ?string $labelKey, ?array $state = null): string
    {
        return $block->labelFor($state, $labelKey === null ? null : VendorTranslations::labelAt("{$labelKey}.blocks.{$block->name}.label"));
    }

    /**
     * The Add button's text.
     */
    public function addLabel(): string
    {
        return $this->addActionLabel === null ? __('hata::content.form.builder.add') : VendorTranslations::label($this->addActionLabel);
    }

    protected function labelPathOf(array $item): string
    {
        $type = is_string($item['type'] ?? null) ? $item['type'] : '';

        return "blocks.{$type}.fields";
    }

    public function schemaFields(): array
    {
        $fields = [];

        foreach ($this->blocks as $block) {
            $fields = [...$fields, ...$block->fields];
        }

        return $fields;
    }

    /**
     * The list's rules (an array, a list, the number of blocks, the number of each kind against its
     * `Block::maxItems()`), and per block, by its kind (`Rule::forEach()`): its `type` and each of its fields' rules
     * at `data.<name>` (a nested list's rows' included). A block of an unknown kind is not validated.
     *
     * `Rule::forEach()` stands alone as the items' rule: Laravel compiles keyed nested rules (a repeater's `*` among
     * them) only as an attribute's one rule, not inside a list.
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rulesAt(string $attribute): array
    {
        return [
            $attribute => [...$this->validationRules(), $this->kindLimitRule()],
            "{$attribute}.*" => Rule::forEach(fn (mixed $item, string $at): array => $this->blockRules($item, $at)),
        ];
    }

    /**
     * The rules of the block at `$at` (`data.content.2`) by its kind, keyed under the block; an item that is no array
     * must be one, and a kind the field does not declare has none. The fields' rules are built at the block's own path
     * and keyed back under it, so a rule naming another value (a `Link`'s `exclude_unless:<path>.kind`) names it in
     * this block.
     *
     * @return array<array-key, mixed>
     */
    private function blockRules(mixed $item, string $at): array
    {
        if (! is_array($item)) {
            return ['array'];
        }

        $block = is_string($item['type'] ?? null) ? $this->block($item['type']) : null;

        if ($block === null) {
            return [];
        }

        $rules = ['type' => ['required', 'string']];

        foreach ($block->fields as $field) {
            foreach ($field->rulesAt("{$at}.data.{$field->name}") as $attribute => $fieldRules) {
                $rules[substr($attribute, strlen($at) + 1)] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * Sets the translation key the form reads the field's label from (`Form::labelKeyFor()`), so the rules name a
     * kind by its translated label under it. `Form::rules()` sets it before asking for the rules.
     *
     * @internal
     */
    public function labelledUnder(string $key): static
    {
        $this->formLabelKey = $key;

        return $this;
    }

    /**
     * Fails when the value holds more blocks of a kind than its `Block::maxItems()`, naming the kind by its label
     * under the field's own label key where it has one (its `label()`, or a content type's field's), else by its name.
     */
    private function kindLimitRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            foreach ($this->blocks as $block) {
                if ($block->maxItems !== null && $this->countOf($value, $block->name) > $block->maxItems) {
                    $fail('hata::content.form.builder.too_many_of')->translate(['kind' => $this->blockLabel($block, $this->formLabelKey ?? $this->ownLabelKey()), 'max' => $block->maxItems]);

                    return;
                }
            }
        };
    }

    /**
     * A block holding a link (a `Link` among its fields or its repeater's rows) names the block: only a content
     * type's form edits links.
     */
    public function problemIn(FormPlace $place): ?string
    {
        if ($place === FormPlace::Resource || $place === FormPlace::Page || $place === FormPlace::RelationManager) {
            foreach ($this->blocks as $block) {
                if (array_any($block->fields, fn (Field $field): bool => $field->holdsLinks())) {
                    return "links to content records (Link, MenuItems) in its block [{$block->name}], which only a content type's form supports. Remove the link from the block.";
                }
            }
        }

        return parent::problemIn($place);
    }

    /**
     * A builder sits in no list's item: no builder in a row, a block or a block's row.
     */
    public function canSitIn(RowPlace $place): bool
    {
        return false;
    }

    public function view(): string
    {
        return 'builder';
    }
}
