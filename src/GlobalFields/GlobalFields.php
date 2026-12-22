<?php

namespace Hata\GlobalFields;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use LogicException;

/**
 * The registry of the site's global fields (`Hata::globalFields()`): what a record's fields are to a page, for the whole
 * site. Declared in code, edited in Site settings → Global fields, read with `global_field()`. Hata declares none. Bound
 * as a singleton.
 *
 * @extends Registry<GlobalFieldGroup>
 */
final class GlobalFields extends Registry
{
    /**
     * `add('contacts', fn (): array => [TextInput::make('phone'), …])`, or a ready `GlobalFieldGroup`.
     */
    public function add(Entry|string $entry, ?Closure $components = null, int $order = 100, string|Closure|null $permission = null): static
    {
        if (is_string($entry)) {
            $entry = new GlobalFieldGroup($entry, $components ?? throw new LogicException("The global fields [{$entry}] need a closure that gives their fields."), $order, $permission);
        }

        return parent::add($entry);
    }

    /**
     * Reports a field name two groups declare.
     *
     * @internal
     */
    public function taken(string $field, string $group, string $owner): void
    {
        $this->report("The global field [{$field}] of the group [{$group}] is left out: the group [{$owner}] has one of that name.");
    }

    public function name(): string
    {
        return 'global field group';
    }

    public function describe(Entry $entry): string
    {
        return 'fields ['.implode(', ', array_keys(app(GlobalFieldValues::class)->fieldsOf($entry))).']';
    }
}
