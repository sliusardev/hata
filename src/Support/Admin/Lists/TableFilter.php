<?php

namespace Hata\Support\Admin\Lists;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One filter of an admin list, drawn as a select after the list's own filters. `$label` is a translation key or a
 * plain string. `$options` is a `Closure(ListContext): array<string, string>` (value => label), called once per
 * render. `$apply` is a `Closure(Builder, string): void`, called only for a value that is one of the options.
 * `$visibleIn` is a `Closure(ListContext): bool` (null: every tab). `$permission` is a string ability or a
 * `Closure(HataUser, ListContext): bool`. `$placeholder` names the choice of no value (a translation key or plain
 * text; by default "<label>: all"). `$applyToCollection` narrows a table of array records (`Page::records()`): a
 * `Closure(array<string, mixed> $row, string $value): bool` that keeps a row, called only for a value that is one of
 * the options; a filter without one cannot narrow such a table. `$persistsOnClear` keeps the filter's value when the
 * list's filters are cleared (what the list is about, as the Blocks list's Type): it does not make the list
 * "filtered". `$rowsOnly` narrows the rows shown only, as the search does: not the tabs' counts, nor what "Empty the
 * trash" empties.
 *
 * The options after `apply` are best given as named arguments.
 */
final readonly class TableFilter implements Entry
{
    use HasChanges;

    /**
     * @param  Closure(ListContext): array<array-key, string>  $options
     * @param  Closure(\Illuminate\Database\Eloquent\Builder<*>, string): mixed  $apply
     * @param  string|Closure(HataUser, ListContext): bool|null  $permission
     * @param  (Closure(array<string, mixed>, string): bool)|null  $applyToCollection
     */
    public function __construct(
        public string $key,
        public string $label,
        public Closure $options,
        public Closure $apply,
        public ?Closure $visibleIn = null,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public ?string $placeholder = null,
        public ?Closure $applyToCollection = null,
        public bool $persistsOnClear = false,
        public bool $rowsOnly = false,
    ) {}
}
