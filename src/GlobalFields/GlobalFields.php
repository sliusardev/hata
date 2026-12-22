<?php

namespace Hata\GlobalFields;

use Closure;
use Hata\Forms\Components\Field;
use Hata\Forms\Schema;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use LogicException;
use Throwable;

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
     * Reports a field that is left out, and why.
     *
     * @internal
     */
    public function refused(string $field, string $group, string $problem): void
    {
        $this->report("The global field [{$field}] of the group [{$group}] is left out: {$problem}.");
    }

    public function name(): string
    {
        return 'global field group';
    }

    /**
     * The group's field names as its closure gives them, so `hata:admin` lists a group whose fields are refused as well.
     */
    public function describe(Entry $entry): string
    {
        try {
            $names = array_map(fn (Field $field): string => $field->name, array_filter(Schema::fields(($entry->components)()), fn (Field $field): bool => $field->holdsValue()));
        } catch (Throwable $exception) {
            return 'its fields failed: '.$exception->getMessage();
        }

        return 'fields ['.implode(', ', $names).']';
    }
}
