<?php

namespace Hata\Pages;

use Hata\Contracts\HataUser;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Livewire\Admin\Concerns\WithRecordTable;
use Hata\Pages\Concerns\GuardsPage;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Columns\Column;
use Hata\Tables\Filters\Filter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use LogicException;
use ReflectionMethod;

/**
 * A page of the admin that is not a model's list and form (a report, a tool, a screen of numbers): a site's or a
 * module's full-page Livewire component. A site writes one class per page (`app/Hata/Pages`, `hata:page`) and lists
 * it in `config/hata.php` → `pages`; a module adds its own with `Hata::pages()->add()`. Hata gives it the route
 * `<admin>/<key>` (named `admin.pages.<key>`), a menu item and, by default, the permission `<key>.view`.
 *
 * It is declared as a resource is (`Hata\Resources\Resource`), with the same methods and meanings: `key()`,
 * `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `navigationParentItem()`, `permission()`, and for a
 * table of a model's records `$model`, `table()`, `filters()`, `getEloquentQuery()`, `defaultSort()` and `perPage()`;
 * its name is `title()` (Filament's page `$title`), where a resource has `modelLabel()`. Without a `render()` of its
 * own the page draws the shared page header, its form when `form()` has fields, and, when `table()` has columns, the
 * shared table with its filters, as a resource's list does. A page with a view of its own overrides `render()`;
 * `<x-hata::admin.page-header>`, `<x-hata::admin.table>`, `tableRecords()` (any query) and `{{ $this->form }}` are
 * there for it.
 *
 * A page with a form declares it as a resource does (`form()`: fields and sections, labels from the site's
 * `hata_pages.<key>.fields.<name>`) and handles it as a Filament page does: its state is `data`, `mount()` may
 * `$this->form->fill($model or $array)` (the defaults otherwise), and its public `save()` reads
 * `$this->form->getState()` (validated, cleaned, ready to store) and stores it where it likes
 * (`$this->form->recordMediaUsages()` for a model). The form (`InteractsWithForm`) is built on the page's own
 * requests only, never when the page registers.
 *
 * The base declares the layout (Livewire reads a parent's `#[Layout]`); its trait `GuardsPage` authorizes every
 * request of the page (its first load and each Livewire update) and sets the title from `title()` through Livewire's
 * trait hooks, so a page's own `boot()` or `rendering()` neither skips nor replaces them. The registry reads the
 * declaration from an instance it makes once, as `Resources` does.
 *
 * @property-read Form $form
 * @property-read LengthAwarePaginator<int, Model> $records
 * @property-read list<TableFilter> $listFilters
 * @property-read array<string, array<array-key, string>> $listFilterOptions
 */
#[Layout('hata::layouts.app')]
abstract class Page extends Component
{
    use GuardsPage;
    use InteractsWithForm;
    use WithRecordTable;

    /**
     * The model whose records `table()` shows, when the page has a table.
     *
     * @var class-string<Model>
     */
    public static string $model;

    /**
     * The values of the table's filters, by filter key; only a value that is one of a filter's options counts.
     *
     * @var array<string, mixed>
     */
    #[Url(as: 'filter', except: [])]
    public array $filters = [];

    /**
     * The page's address segment under the admin, its registry key and its permission group: lowercase letters,
     * digits and hyphens. By default from the class name: `ReportsPage` → `reports`, `SalesSummaryPage` →
     * `sales-summary`.
     */
    public function key(): string
    {
        return Str::kebab(Str::beforeLast(class_basename(static::class), 'Page'));
    }

    /**
     * The site's `hata_pages.<key>.label`: the menu item, the header and the title.
     */
    public function title(): string
    {
        return (string) __("hata_pages.{$this->key()}.label");
    }

    public function navigationIcon(): string
    {
        return 'document-chart-bar';
    }

    public function navigationGroup(): string
    {
        return 'data';
    }

    public function navigationSort(): int
    {
        return 100;
    }

    /**
     * The key of the menu item the page's item is nested under, if any.
     */
    public function navigationParentItem(): ?string
    {
        return null;
    }

    /**
     * The ability a user needs besides `admin.access`: by default `<key>.view`, which Hata registers as the page's
     * own permission group, labelled by the site's `hata_permissions` lines. Another ability must be registered by its
     * owner; null opens the page to every user of the admin.
     */
    public function permission(): ?string
    {
        return "{$this->key()}.view";
    }

    /**
     * The columns of the page's table of `$model`'s records; none (the default) draws no table. A column's label is
     * the site's `hata_pages.<key>.fields.<name>` unless it sets one.
     *
     * @return list<Column>
     */
    public function table(): array
    {
        return [];
    }

    /**
     * The fields and sections of the page's form; none (the default) draws no form. A field's label is the site's
     * `hata_pages.<key>.fields.<name>` unless it sets one; a `Section`'s heading is its key, translated. A page with
     * a form has a public `save()`, which reads `$this->form->getState()`. Read on the page's own requests only.
     *
     * @return list<Field|Section>
     */
    public function form(): array
    {
        return [];
    }

    /**
     * Whether the page has a form with at least one field.
     */
    public function hasForm(): bool
    {
        return $this->form->fields() !== [];
    }

    /**
     * The filters of the table, drawn as selects above it. A filter's label is the site's `hata_pages.<key>.fields.<name>`
     * unless it sets one.
     *
     * @return list<Filter>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * The table's base query: the model's query by default; a page adds scopes, conditions and eager loads with
     * `parent::getEloquentQuery()->where(...)`.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        return $this->newModel()->newQuery();
    }

    /**
     * The table's order while no sortable column is chosen: [column, direction].
     *
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    public function defaultSort(): array
    {
        return [$this->newModel()->getKeyName(), 'desc'];
    }

    /**
     * The table's sort while none is chosen: `defaultSort()` when the page has a table.
     *
     * @return array{0: string, 1: string}|null
     */
    public function tableDefaultSort(): ?array
    {
        return $this->table() === [] ? null : $this->defaultSort();
    }

    /**
     * The width of the page's central area: `'full'` or a size (`'3xl'`, `'4xl'`, `'5xl'`, `'6xl'`, `'7xl'`,
     * `'screen-2xl'`). Null takes the panel's (`hata.panel.max_content_width`), else full.
     */
    public function maxContentWidth(): ?string
    {
        return null;
    }

    /**
     * The alignment of the page's central area: `'left'` or `'center'`. Null takes the panel's
     * (`hata.panel.content_alignment`, left by default).
     */
    public function contentAlignment(): ?string
    {
        return null;
    }

    /**
     * The page's resolved width and alignment, for `<x-hata::admin.content>` (the default view draws it; a page with a
     * view of its own wraps its markup in `<x-hata::admin.content :width="$this->contentWidth()">`).
     */
    final public function contentWidth(string $natural = 'full'): ContentWidth
    {
        return ContentWidth::resolve('pages.'.$this->key(), $this->maxContentWidth(), $this->contentAlignment(), $natural, "The page [{$this->key()}]");
    }

    public function perPage(): int
    {
        return 25;
    }

    public function newModel(): Model
    {
        return new static::$model;
    }

    /**
     * Whether the user may open the page: `admin.access` and the page's permission as registered (a `modify()` of
     * its entry applies), or its own `permission()` while the page is not registered.
     */
    public function allows(HataUser $user): bool
    {
        if (! Gate::forUser($user)->allows('admin.access')) {
            return false;
        }

        $pages = app(Pages::class);
        $entry = $pages->find($this->key());

        if ($entry !== null && $entry->class === static::class) {
            return $pages->allows($user, $entry);
        }

        $permission = $this->permission();

        return $permission === null || Gate::forUser($user)->allows($permission);
    }

    /**
     * A page of `$model`'s records for `table()`: `getEloquentQuery()`, the filters that hold one of their options, the columns'
     * eager loads and the chosen sort or `defaultSort()`. The page query, the count and one query per eager load,
     * whatever the number of rows; a relation filter's options add one query.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $query = $this->getEloquentQuery();
        $filters = [];

        foreach ($this->listFilters as $filter) {
            $filters[$filter->key] = $filter;
        }

        foreach ($this->activeFilters() as $key => $value) {
            ($filters[$key]->apply)($query, $value);
        }

        return $this->tableRecords($query, $this->tableColumns(), $this->perPage(), $this->defaultSort());
    }

    /**
     * The table's columns as the shared table draws them, labelled by the page.
     *
     * @return list<TableColumn>
     */
    public function tableColumns(): array
    {
        return array_map(
            fn (Column $column, int $index) => $column->toTableColumn($this, ($index + 1) * 10),
            $this->table(),
            array_keys($this->table()),
        );
    }

    /**
     * The table's filters, as the shared filter selects draw them (`partials/admin/lists/filters`).
     *
     * @return list<TableFilter>
     */
    #[Computed]
    public function listFilters(): array
    {
        return array_map(
            fn (Filter $filter, int $index): TableFilter => $filter->toTableFilter($this, ($index + 1) * 10),
            $this->filters(),
            array_keys($this->filters()),
        );
    }

    /**
     * The options of every filter, by filter key; each filter's closure runs once per render.
     *
     * @return array<string, array<array-key, string>>
     */
    #[Computed]
    public function listFilterOptions(): array
    {
        $options = [];
        $context = new ListContext('pages.'.$this->key(), null);

        foreach ($this->listFilters as $filter) {
            $options[$filter->key] = ($filter->options)($context);
        }

        return $options;
    }

    /**
     * Whether a filter narrows the table.
     */
    public function isFiltered(): bool
    {
        return $this->activeFilters() !== [];
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->filters = [];
        $this->resetPage();
    }

    /**
     * The page's form, labelled by the site's `hata_pages.<key>.fields.<name>` (a `Placeholder` gets a heading only
     * when that line exists).
     *
     * @throws LogicException when the form has a field and the page no public `save()`
     * @throws InvalidArgumentException when a `Placeholder` shows nothing, or a field uses what a page form does not
     *                                  apply (`Field::problemIn()`: shared, translatable, unique, searchable, a
     *                                  relationship field, a link)
     */
    protected function makeForm(): Form
    {
        $key = $this->key();
        $form = Form::make($this->form(), FormPlace::Page, "the page [{$key}]")->labelsUsing(
            fn (Field $field): string => VendorTranslations::label($field->labelKey ?? "hata_pages.{$key}.fields.{$field->name}"),
            function (Placeholder $field) use ($key): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = "hata_pages.{$key}.fields.{$field->name}";

                return Lang::has($line) ? VendorTranslations::label($line) : null;
            },
        );

        foreach ($form->fields() as $field) {
            if ($field instanceof Placeholder) {
                $field->ensureShowsSomething();
            }
        }

        if ($form->fields() !== [] && ! (method_exists($this, 'save') && (new ReflectionMethod($this, 'save'))->isPublic())) {
            throw new LogicException("The page [{$key}] declares a form but no public save() method.");
        }

        return $form;
    }

    /**
     * What the form's `Placeholder` views are told: the target `pages.<key>`, no type, the signed-in user, not a create form.
     */
    protected function formContext(): FormContext
    {
        $user = Auth::user();

        return new FormContext('pages.'.$this->key(), null, $user instanceof HataUser ? $user : null, false);
    }

    /**
     * "Save and go" lands on the page itself when the address it was given is not this site's.
     */
    protected function formUrl(): string
    {
        return route('admin.pages.'.$this->key());
    }

    /**
     * The shared page header, the form when `form()` has fields and, when `table()` has columns, the shared table.
     */
    public function render(): View
    {
        return view('hata::partials.admin.page');
    }

    /**
     * The value of every filter that holds one of its options, by filter key: a forged, unknown key or a value that
     * is not an option counts for nothing.
     *
     * @return array<string, string>
     */
    private function activeFilters(): array
    {
        $active = [];

        foreach ($this->listFilters as $filter) {
            $value = $this->filters[$filter->key] ?? '';

            if (is_string($value) && $value !== '' && array_key_exists($value, $this->listFilterOptions[$filter->key])) {
                $active[$filter->key] = $value;
            }
        }

        return $active;
    }
}
