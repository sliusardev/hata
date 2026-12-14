<?php

namespace Hata\Support\Admin\Lists;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One column of an admin list, after the fixed first column and before the "⋮" column.
 *
 * `$label` is a translation key or a plain string. `$value` is a `Closure(Model, ListContext): string|Htmlable|null`
 * (a string is escaped) or the name of a Blade view rendered with `['record' => …, 'context' => …]`. `$with` is an
 * array for `->with()` or a `Closure(Builder): void` (`withCount`, `addSelect`), applied once per page, never per
 * row. `$sort` makes the column sortable by its key: `Closure(Builder, string $direction): void`. `$visibleIn` is a
 * `Closure(ListContext): bool` (null: every tab). `$permission` is a string ability or a
 * `Closure(HataUser, ListContext): bool`. `$visibleFrom` is `md`, `lg`, `xl` or `2xl`, `$align` is `start`, `center` or `end`.
 * `$tooltip` is a `Closure(Model, ListContext): ?string`, the text shown on hovering a `Closure` value (the native
 * `title`, escaped). `$wrap` lets the cell's text wrap (a table's cells stay on one line otherwise), and `$lineClamp`
 * shows at most that many lines of a `Closure` value and hides the rest (it needs `$wrap`). `$class` holds the classes of
 * the value (a text column's `weight()`, `size()`, `color()`), and `$cover` marks an image drawn 100% wide, which spans
 * a card's top when it is the card's first component. `$heading` is a `Closure(ListContext): ?string` that names the
 * column on one list in place of `$label` (null keeps the label), asked once per list render. `$description` is a
 * `Closure(Model, ListContext): ?string`, a small muted line drawn under the value (`$descriptionPosition` `below`)
 * or above it (`above`), truncated to the cell, with no query of its own (a text column's `description()`; a
 * resource with public pages puts the record's address under its first column).
 *
 * The options after `value` are best given as named arguments.
 */
final readonly class TableColumn implements Entry
{
    use HasChanges;

    public const array VISIBLE_FROM = ['md', 'lg', 'xl', '2xl'];

    public const array ALIGNS = ['start', 'center', 'end'];

    /**
     * @param  array<int|string, mixed>|Closure  $with
     * @param  string|Closure(HataUser, ListContext): bool|null  $permission
     */
    public function __construct(
        public string $key,
        public string $label,
        public Closure|string $value,
        public array|Closure $with = [],
        public ?Closure $sort = null,
        public ?Closure $visibleIn = null,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public ?string $visibleFrom = null,
        public string $align = 'start',
        public ?Closure $tooltip = null,
        public bool $wrap = false,
        public ?int $lineClamp = null,
        public ?string $class = null,
        public bool $cover = false,
        public ?Closure $heading = null,
        public ?Closure $description = null,
        public string $descriptionPosition = 'below',
    ) {}
}
