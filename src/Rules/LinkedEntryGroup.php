<?php

namespace Hata\Rules;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Models\Entry;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The group of an `entry` link: a group holding a record of a registered routable type (never a block), switched off
 * or in the trash too, so switching a type off or trashing a page never makes a menu that links it unsavable (the
 * public side leaves such an item out). One
 * instance serves every link of a validation: the first check loads every linked group of the data in one query, so
 * a menu of many items costs one query, not one per item.
 */
class LinkedEntryGroup implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * The groups known to be valid, by id; null until the first check.
     *
     * @var array<int, true>|null
     */
    private ?array $valid = null;

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $group = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;

        if ($group < 1 || ! isset($this->validGroups()[$group])) {
            $fail('hata::content.form.link.entry_invalid')->translate();
        }
    }

    /**
     * @return array<int, true>
     */
    private function validGroups(): array
    {
        if ($this->valid !== null) {
            return $this->valid;
        }

        $ids = array_values(array_unique($this->linkedGroups($this->data)));
        $types = array_map(fn (ContentType $type): string => $type->key(), app(ContentTypes::class)->registeredRoutable());

        if ($ids === [] || $types === []) {
            return $this->valid = [];
        }

        $found = Entry::query()->withTrashed()
            ->whereIn('entry_group_id', $ids)
            ->whereIn('type', $types)
            ->distinct()
            ->pluck('entry_group_id')
            ->map(intval(...))
            ->all();

        return $this->valid = array_fill_keys($found, true);
    }

    /**
     * The groups of every `entry` link anywhere in the data.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<int>
     */
    private function linkedGroups(array $data): array
    {
        $ids = [];

        if (($data['kind'] ?? null) === MenuLink::KIND_ENTRY && ($link = MenuLink::from($data)) !== null) {
            $ids[] = (int) $link->group;
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $ids = [...$ids, ...$this->linkedGroups($value)];
            }
        }

        return $ids;
    }
}
