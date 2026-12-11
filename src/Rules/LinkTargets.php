<?php

namespace Hata\Rules;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Content\ContentType;
use Hata\Forms\Components\Link;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Support\Content\ContentTypes;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

/**
 * The target of a link that leads to a record: an `entry` link's group (on `….group`), and a `record` link's resource
 * (on `….resource`: one with public pages, in memory) and record (on `….record`). One instance serves every link of
 * a validation: the first check loads every target of the data in one query per kind of target (the groups, then the
 * records of each resource), so a menu of many items costs one query per resource it links, not one per item.
 *
 * - A group holds a record of a registered routable type (never a block), switched off or in the trash too, so
 *   switching a type off or trashing a page never makes a menu that links it unsavable (the public side leaves such
 *   an item out).
 * - A record is one of a resource with public pages (`Link::linkableResources()`), found by the resource's
 *   `getEloquentQuery()`, in the trash too; a link to a resource that is not one fails on `….resource` only.
 */
class LinkTargets implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * The targets known to be valid (`MenuLink::targetKey()`); null until the first check.
     *
     * @var array<int|string, true>|null
     */
    private ?array $valid = null;

    /**
     * The resources a link may name, read once per validation.
     *
     * @var array<string, resource>|null
     */
    private ?array $linkable = null;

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
        if (Str::endsWith($attribute, '.resource')) {
            if (! is_string($value) || ! isset($this->linkable()[$value])) {
                $fail('hata::content.form.link.resource_invalid')->translate();
            }

            return;
        }

        if (Str::endsWith($attribute, '.record')) {
            $this->validateRecord(Str::beforeLast($attribute, '.record'), $fail);

            return;
        }

        $group = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;

        if ($group < 1 || ! isset($this->validTargets()[$group])) {
            $fail('hata::content.form.link.entry_invalid')->translate();
        }
    }

    /**
     * @return array<string, resource>
     */
    private function linkable(): array
    {
        return $this->linkable ??= Link::linkableResources();
    }

    private function validateRecord(string $linkAttribute, Closure $fail): void
    {
        $value = data_get($this->data, $linkAttribute);
        $resource = is_array($value) ? ($value['resource'] ?? null) : null;

        // a resource that may not be linked is reported on `….resource`
        if (! is_string($resource) || ! isset($this->linkable()[$resource])) {
            return;
        }

        $link = MenuLink::from($value);

        if ($link === null || ! isset($this->validTargets()[(string) $link->targetKey()])) {
            $fail('hata::content.form.link.record_invalid')->translate();
        }
    }

    /**
     * @return array<int|string, true>
     */
    private function validTargets(): array
    {
        if ($this->valid !== null) {
            return $this->valid;
        }

        $links = $this->linksIn($this->data);

        // a union, not a spread: a spread would renumber the groups' integer keys
        return $this->valid = $this->validGroups(MenuLink::groups($links)) + $this->validRecords(MenuLink::records($links));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function validGroups(array $ids): array
    {
        $types = array_map(fn (ContentType $type): string => $type->key(), app(ContentTypes::class)->registeredRoutable());

        if ($ids === [] || $types === []) {
            return [];
        }

        $found = Entry::query()->withTrashed()
            ->whereIn('entry_group_id', $ids)
            ->whereIn('type', $types)
            ->distinct()
            ->pluck('entry_group_id')
            ->map(intval(...))
            ->all();

        return array_fill_keys($found, true);
    }

    /**
     * @param  array<string, list<int|string>>  $records  resource key => record keys
     * @return array<string, true>
     */
    private function validRecords(array $records): array
    {
        $valid = [];
        $resources = $this->linkable();

        foreach ($records as $key => $ids) {
            $resource = $resources[$key] ?? null;

            if ($resource === null) {
                continue;
            }

            $query = $resource->getEloquentQuery();
            $model = $query->getModel();

            if ($resource->trashes()) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            foreach ($query->whereKey($ids)->pluck($model->getQualifiedKeyName()) as $id) {
                $valid[MenuLink::recordKey($key, $id)] = true;
            }
        }

        return $valid;
    }

    /**
     * Every link anywhere in the data.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<MenuLink>
     */
    private function linksIn(array $data): array
    {
        $links = [];

        if (in_array($data['kind'] ?? null, [MenuLink::KIND_ENTRY, MenuLink::KIND_RECORD], true) && ($link = MenuLink::from($data)) !== null) {
            $links[] = $link;
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $links = [...$links, ...$this->linksIn($value)];
            }
        }

        return $links;
    }
}
