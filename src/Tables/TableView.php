<?php

namespace Hata\Tables;

use Closure;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Tables\Columns\Layout\Stack;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * The table of a list of records, ready to draw: `{{ $this->table }}` in a Hata page's view (its default view and a
 * view of its own) and in a resource's list (`InteractsWithTable`), as `{{ $this->form }}` draws a page's form. It
 * holds what `partials/admin/lists/table` draws (the search field, the filters, the records with their row actions,
 * the bulk bar, the confirmation dialogs, pagination and the empty state; with `contentGrid()` the cards and the sort
 * select instead of the rows and the header) and draws it with the component that built
 * it as `$this`, so it is drawn only while that component renders. Built on each read; the records are the
 * component's own page of them, read once per request.
 */
final readonly class TableView implements Htmlable
{
    /**
     * @param  list<TableColumn>  $columns
     * @param  LengthAwarePaginator<int, Model>  $records
     * @param  string  $sortBy  the active sort's column key, empty for none
     * @param  'asc'|'desc'  $direction
     * @param  bool  $selectable  the checkbox column, select-all and the bulk bar
     * @param  bool  $searchable  a search field bound to the component's `search`
     * @param  (Closure(Model): ?string)|null  $rowUrl  the first column's link
     * @param  (Closure(Model): string)|null  $rowLabel  names a row's checkbox
     * @param  string|null  $rowBelow  a view drawn under the first column's value (a translatable resource's chips)
     * @param  bool  $filtered  the empty state offers to clear the search and filters
     * @param  bool  $emptyTrash  "Empty the trash" at the end of the search row (a resource's Trash tab)
     * @param  (Closure(Model): (string|array<array-key, mixed>|null))|null  $recordClasses  a row's own classes
     * @param  ContentGrid|null  $grid  the card grid (`contentGrid()`); null draws the table
     * @param  Stack|null  $layout  the card's arrangement (`table()` with `Stack`/`Split`); null: a column per line
     * @param  array<int|string, int>|null  $depths  each row's depth in a tree by key, indenting its first column; null: none
     * @param  bool  $treeOrder  "Tree order" in the toolbar, back to a tree's order from a sorted column (the page's `resetSort`)
     * @param  Htmlable|null  $emptyActions  drawn in the empty state, under its text (a group's create control while it has no record yet)
     * @param  bool  $framed  the records in a card of their own; false draws them bare, inside a card already there (a table widget's)
     * @param  Htmlable|null  $toolbarActions  drawn at the right end of the search and filters row (a relation manager's header actions)
     */
    public function __construct(
        public array $columns,
        public LengthAwarePaginator $records,
        public ListContext $context,
        public string $sortBy,
        public string $direction,
        public string $emptyHeading,
        public string $emptyText,
        public string $emptyIcon = 'inbox',
        public bool $selectable = false,
        public bool $searchable = false,
        public ?Closure $rowUrl = null,
        public ?Closure $rowLabel = null,
        public ?string $rowBelow = null,
        public bool $filtered = false,
        public bool $emptyTrash = false,
        public ?Closure $recordClasses = null,
        public ?ContentGrid $grid = null,
        public ?Stack $layout = null,
        public ?array $depths = null,
        public bool $treeOrder = false,
        public ?Htmlable $emptyActions = null,
        public bool $framed = true,
        public ?Htmlable $toolbarActions = null,
    ) {}

    public function toHtml(): string
    {
        return view('hata::partials.admin.lists.table', get_object_vars($this))->render();
    }
}
