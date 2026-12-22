<?php

namespace Hata\Pages;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\ActionList;
use Hata\Actions\Contracts\HasActions;
use Hata\Actions\SaveAction;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Forms\Schema;
use Hata\Livewire\Admin\Concerns\HasFormExtensions;
use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Livewire\Admin\Concerns\HasListTabs;
use Hata\Livewire\Admin\Concerns\WithRecordTable;
use Hata\Pages\Concerns\GuardsPage;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Translation\HasTranslationPrefix;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\Layout\Component as LayoutComponent;
use Hata\Tables\Concerns\InteractsWithTable;
use Hata\Tables\ContentGrid;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Record;
use Hata\Tables\Tab;
use Hata\Tables\TableView;
use Hata\Tables\TabSet;
use Hata\Widgets\Concerns\DrawsPageWidgets;
use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\Widget;
use Hata\Widgets\WidgetEntry;
use Hata\Widgets\WidgetGrid;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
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
 * table of a model's records `$model`, `table()`, `filters()`, `getEloquentQuery()`, `defaultSort()` and `perPage()`
 * (or, for records that are not rows, `records()`: an array Hata filters, sorts, pages and wraps in `Hata\Tables\Record`);
 * its name is `title()` (Filament's page `$title`), where a resource has `modelLabel()`. Without a `render()` of its
 * own the page draws the shared page header, its form when `form()` has fields, and, when `table()` has columns, the
 * shared table with its filters, as a resource's list does. The registry compiles `table()` and `filters()` into the
 * list registries under `pages.<key>` (`target()`) when the page registers, and the table reads them from there
 * (`HasListExtensions`), so a module extends a page's table with `Hata::columns('pages.<key>')` as it does a list's.
 * The table is drawn by `{{ $this->table }}` (`InteractsWithTable`, a `TableView`), as the form by `{{ $this->form }}`.
 * Its tabs (`getTabs()`, `getDefaultActiveTab()`, `$automaticTabs`; `HasListTabs`) are a resource's list's, over the
 * built-in All; a table of `records()` reads the open tab in `$this->activeTab`.
 * A page with a view of its own overrides `render()`; `<x-hata::admin.page-header>`, `{{ $this->table }}`,
 * `{{ $this->form }}`, and `<x-hata::admin.table>` with `tableRecords()` (any query) are there for it.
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
 * @property-read TableView $table
 */
#[Layout('hata::layouts.app')]
abstract class Page extends Component implements HasActions, HasPageWidgets
{
    use DrawsPageWidgets;
    use GuardsPage;
    use HasFormExtensions;
    use HasListExtensions;
    use HasListTabs;
    use HasTranslationPrefix;
    use InteractsWithForm {
        __get as protected formProperty;
    }
    use InteractsWithPanel;
    use InteractsWithTable;
    use WithRecordTable;

    /**
     * The model whose records `table()` shows, when the page has a table of a query; for a table of `records()`,
     * unset (a plain `Hata\Tables\Record`) or a `Record` subclass with `$casts` and accessors.
     *
     * @var class-string<Model>
     */
    public static string $model;

    /**
     * Whether the table's tabs start from the built-in All (`getTabs()` changes it); false makes `getTabs()` the
     * whole list.
     */
    protected static bool $automaticTabs = true;

    /**
     * The page of records `getTableRecords()` read in this request, until `forgetList()`. Not public: never in the state.
     *
     * @var LengthAwarePaginator<int, Model>|null
     */
    private ?LengthAwarePaginator $tableRecordsPage = null;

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
     * The target of the page's table in the list registries: `pages.<key>`.
     */
    final public function target(): string
    {
        return 'pages.'.$this->key();
    }

    /**
     * The key of one of the page's lines: `hata_pages.<key>.<line>` in the site's lang files, or the package's
     * `<namespace>pages.<key>.<line>` (`translationPrefix()`).
     */
    final public function translationKey(string $line): string
    {
        return "{$this->translationGroup('pages')}.{$this->key()}.{$line}";
    }

    /**
     * The site's `hata_pages.<key>.label`: the menu item, the header and the title.
     */
    public function title(): string
    {
        return (string) __($this->translationKey('label'));
    }

    /**
     * The label of the page's menu item (Filament's `getNavigationLabel()`): its `title()` by default.
     */
    public function navigationLabel(): string
    {
        return $this->title();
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
     * The cluster the page is a tab of (a `Hata\Pages\Cluster` class), or null (the default) for a page of its own.
     * In a cluster the page is served at `<admin>/<cluster key>/<slug()>`; its route name stays `admin.pages.<key>`.
     * In a cluster with its own `Cluster::path()` it is at `<cluster path>/<slug()>`, named `<cluster key>.<slug()>`.
     *
     * @return class-string<Cluster>|null
     */
    public function cluster(): ?string
    {
        return null;
    }

    /**
     * The page's segment under its cluster: lowercase letters, digits and hyphens, unique in the cluster. By default
     * its key.
     */
    public function slug(): string
    {
        return $this->key();
    }

    /**
     * Middleware of the page's route besides the admin's (or its cluster's) own, such as `password.confirm`
     * (Filament's name). Read once, when the routes register.
     *
     * @return list<string>
     */
    public function routeMiddleware(): array
    {
        return [];
    }

    /**
     * The key of the menu item the page's item is nested under, if any.
     */
    public function navigationParentItem(): ?string
    {
        return null;
    }

    /**
     * Whether the page has anything to open (`Resource::isAvailable()`'s sense): false takes its tab out of its cluster. Asked
     * of the registry's instance, without a request of the page's own.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Whether the page has a menu item (Filament's name): false keeps it out of the menu, while its route and its
     * permission stay, for a page opened from another one. Read when the menu is built; a page in a cluster is a tab
     * of its cluster's entry and has no item of its own either way.
     */
    public function shouldRegisterNavigation(): bool
    {
        return true;
    }

    /**
     * Route name patterns (`routeIs()`, full names such as `admin.media.*`) on which the page's menu item is current
     * besides its own route and the routes named under it: a page's further screens registered elsewhere. None by
     * default. Read when the menu is built.
     *
     * @return list<string>
     */
    public function navigationActiveRoutes(): array
    {
        return [];
    }

    /**
     * The ability a user needs besides `admin.access`: by default `<key>.view`, which Hata registers as the page's
     * own permission group, labelled by the site's `hata_permissions` lines. Another ability must be registered by its
     * owner; a `Closure(HataUser): bool` decides alone (no gate, so a super admin too: a page that is not there for
     * anyone, such as Positions without an active block type); null opens the page to every user of the admin.
     *
     * @return string|(Closure(HataUser): bool)|null
     */
    public function permission(): string|Closure|null
    {
        return "{$this->key()}.view";
    }

    /**
     * The columns of the page's table of `$model`'s records; none (the default) draws no table. A column's label is
     * the site's `hata_pages.<key>.fields.<name>` unless it sets one. With `contentGrid()`, layout components
     * (`Stack`, `Split`) arrange the columns in the card.
     *
     * @return list<Column|LayoutComponent>
     */
    public function table(): array
    {
        return [];
    }

    /**
     * The table as a card grid (Filament's `contentGrid()`): columns per breakpoint (`['md' => 2, 'xl' => 3]`; `sm`,
     * `md`, `lg`, `xl`, `2xl`, 1 to 12; one column below the first), or `'cards'`, cards of a fixed width
     * (`cardWidth()`) as many as fit. Null (the default) draws the table.
     *
     * @return array<string, int>|string|null
     */
    public function contentGrid(): array|string|null
    {
        return null;
    }

    /**
     * The width of a `'cards'` grid's card (`'18rem'`: a number with rem, px, em or ch); null takes the panel's
     * `hata.panel.card_width`.
     */
    public function cardWidth(): ?string
    {
        return null;
    }

    /**
     * The fields, sections and tabs of the page's form; none (the default) draws no form. A field's label is the site's
     * `hata_pages.<key>.fields.<name>` unless it sets one; a `Section`'s heading and a `Tab`'s label are their keys, translated. A page with
     * a form has a public `save()`, which reads `$this->form->getState()`. Read on the page's own requests only.
     *
     * @return list<Field|Container>
     */
    public function form(): array
    {
        return [];
    }

    /**
     * The components the page's form is built of: `form()`. A base page checks or narrows them first (`SettingsPage`).
     *
     * @return list<mixed>
     */
    protected function formComponents(): array
    {
        return $this->form();
    }

    /**
     * Whether the page has a form with at least one field.
     */
    public function hasForm(): bool
    {
        return $this->form->fields() !== [];
    }

    /**
     * A page with a form saves only through its Save (`formSaveAction()`): a 403 when the form has none, or it is
     * hidden, refused or disabled; "Save and go" only a plain one. The page's own `save()` is asked from the browser's
     * call (`HataServiceProvider`); a page without a form keeps its `save()` as it is.
     */
    public function guardFormSave(bool $andGo = false): void
    {
        if (! $this->hasForm()) {
            return;
        }

        $save = $this->formSaveAction();

        abort_if($andGo && ($save->hasModal() || $save->hasHooks()), 403);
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
     * The actions on one record of the table (Filament's `recordActions()`), in the "⋮" menu unless drawn inline
     * (`button()`, `link()`, `iconButton()`) or grouped (`ActionGroup`): `Action::make('approve')->action(fn (Model
     * $record) => …)`. Labelled by the site's `hata_pages.<key>.actions.<name>` unless they set one. Built on the live
     * page for each request, so their closures read and set its state; run by the page's runner
     * (`InteractsWithActions`), which finds the record through the table's own query. A module adds, changes or
     * removes them with `Hata::recordActions('pages.<key>')`.
     *
     * @return array<array-key, mixed> an override map (`ActionList::compile()`); a page has no built-in one
     */
    public function recordActions(): array
    {
        return [];
    }

    /**
     * The actions beside the table's search and filters (Filament's `toolbarActions()`), as `recordActions()` with no
     * record; a module's `Hata::toolbarActions('pages.<key>')`.
     *
     * @return array<array-key, mixed>
     */
    public function toolbarActions(): array
    {
        return [];
    }

    /**
     * The actions in the page's header (Filament's `getHeaderActions()`), before Save; a module's
     * `Hata::headerActions('pages.<key>')`.
     *
     * @return array<array-key, mixed>
     */
    public function getHeaderActions(): array
    {
        return [];
    }

    /**
     * The actions under the page's form, beside Save (Filament's `getFormActions()`): an override map over Hata's
     * `save` (the form's submit): `'save' => false` drops it, a closure changes it, an unkeyed `Action::make(…)` adds
     * one. A module's `Hata::formActions('pages.<key>')`. Drawn only when the page has a form.
     *
     * @return array<array-key, mixed>
     */
    public function getFormActions(): array
    {
        return [];
    }

    /**
     * @return list<Action|ActionGroup>
     */
    protected function listActions(string $placement): array
    {
        $map = match ($placement) {
            'record' => $this->recordActions(),
            'toolbar' => $this->toolbarActions(),
            default => null,
        };

        return $map === null ? [] : $this->compileActions($placement, $map);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    protected function otherPlacementActions(string $placement, array $context): array
    {
        return match ($placement) {
            'header' => $this->compileActions('header', $this->getHeaderActions()),
            // a read-only form has no bar, and nothing of it runs
            'form' => $this->hasForm() && ! $this->formReadOnly() ? $this->compileActions('form', $this->getFormActions(), ['save' => SaveAction::make()], ['save']) : [],
            default => [],
        };
    }

    /**
     * One placement's actions: the page's map, then a module's registries for `pages.<key>`.
     *
     * @param  array<array-key, mixed>  $map
     * @param  array<string, Action>  $base  Hata's built-ins of the placement
     * @param  list<string>  $known
     * @return list<Action|ActionGroup>
     */
    private function compileActions(string $placement, array $map, array $base = [], array $known = []): array
    {
        $key = $this->key();

        return ActionList::compile($base, $map, $placement, [$this->target()], "the page [{$key}]", $this->translationKey('actions'), known: $known)->all();
    }

    /**
     * The table's tabs (Filament's `getTabs()`), as a resource's list's: an override map over the built-in All, keyed
     * by tab key (`false` drops it, a `Closure(Tab): ?Tab` changes it, a `Tab` adds one); `$automaticTabs = false`
     * makes the map the whole list. A table of `getEloquentQuery()` narrows by `modifyQueryUsing()`; a table of
     * `records()` reads the open tab's key in `$this->activeTab`, and its tabs take no `badge()` without a value (no
     * query to count in). A module changes them with `Hata::tabs('pages.<key>')`.
     *
     * @return array<string, false|Closure(Tab): (Tab|null|void)|Tab>
     */
    public function getTabs(): array
    {
        return [];
    }

    /**
     * The key of the tab the table opens on (Filament's name); null (or a key the table lacks) opens the first.
     */
    public function getDefaultActiveTab(): ?string
    {
        return null;
    }

    /**
     * The heading of the table's empty state while nothing is searched or filtered (Filament's `emptyStateHeading()`):
     * a text or a translation key; null (the default) for Hata's "Nothing to show". A search or filter that finds
     * nothing keeps its own text.
     */
    public function emptyStateHeading(): ?string
    {
        return null;
    }

    /**
     * The text under the empty state's heading (Filament's `emptyStateDescription()`), as `emptyStateHeading()`.
     */
    public function emptyStateDescription(): ?string
    {
        return null;
    }

    /**
     * The empty state's icon, a Flux icon name (Filament's `emptyStateIcon()`); null (the default) for an inbox.
     */
    public function emptyStateIcon(): ?string
    {
        return null;
    }

    /**
     * The classes of a row of the table (Filament's `recordClasses()`): a `Closure(Model): string|array|null` (an
     * array as Blade's `@class` takes it), called per row on the live page, so `$this` is the page serving the request;
     * null (the default) adds none. A site's classes must exist in its own CSS.
     *
     * @return (Closure(Model): (string|array<array-key, mixed>|null))|null
     */
    public function recordClasses(): ?Closure
    {
        return null;
    }

    /**
     * The records of the page's table when they do not come from a query (files on disk, a manifest, an external
     * API), as in Filament: an array (or a `Collection`) keyed by the record's key, each value the record's attributes.
     * Hata filters it (`filters()`), sorts it (the chosen sortable column, else `defaultSort()`, else the array's own
     * order; nulls last, ties by key) and slices the page (`perPage()`), then wraps only that page's rows in `$model`
     * (`Hata\Tables\Record` by default), so columns, filters and actions read a `Model` as they do from a query. A
     * paginator means the page did it all itself (it reads `$this->sort`, `$this->dir`, `$this->filters`,
     * `$this->getPage()`): its items are only wrapped. Null (the default) reads `getEloquentQuery()`.
     *
     * @return array<array-key, array<string, mixed>>|Collection<array-key, array<string, mixed>>|LengthAwarePaginator<array-key, array<string, mixed>>|null
     */
    public function records(): array|Collection|LengthAwarePaginator|null
    {
        return null;
    }

    /**
     * Whether the page's class declares `records()`, so its table shows records that do not come from a query.
     */
    final public function declaresRecords(): bool
    {
        return (new ReflectionMethod($this, 'records'))->getDeclaringClass()->getName() !== self::class;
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
     * The table's order while no sortable column is chosen: [column, direction], by default the newest first; null
     * keeps the query's own order, and on a page with `records()` (the default there) the array's own order.
     *
     * @return array{0: string, 1: 'asc'|'desc'}|null
     */
    public function defaultSort(): ?array
    {
        return $this->declaresRecords() ? null : [$this->newModel()->getKeyName(), 'desc'];
    }

    /**
     * The table's sort while none is chosen: `defaultSort()` when the page has a table.
     *
     * @return array{0: string, 1: string}|null
     */
    public function tableDefaultSort(): ?array
    {
        return $this->listColumns === [] ? null : $this->defaultSort();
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
     * view of its own wraps its markup in `<x-hata::admin.content :width="$this->contentWidth()">`): the page's own
     * `maxContentWidth()`/`contentAlignment()`, else its cluster's, else the panel's, else `$natural`.
     */
    final public function contentWidth(string $natural = 'full'): ContentWidth
    {
        return ContentWidth::resolve($this->target(), $this->maxContentWidth(), $this->contentAlignment(), $natural, "The page [{$this->key()}]", $this->registeredEntry()?->cluster);
    }

    /**
     * The width the page's default view has by its nature: a form with a side column 7xl, another form 3xl, else
     * full. A cluster's tab bar above the page takes the page's width from it; a page with a view of its own whose
     * area is narrower overrides it, so the bar lines up with the page.
     */
    protected function naturalContentWidth(): string
    {
        if (! $this->hasForm()) {
            return 'full';
        }

        return $this->form->groups('side') !== [] ? '7xl' : '3xl';
    }

    /**
     * The panel the page is served in: the current panel when the page appears in it, else the first panel, in config
     * order, it appears in; for a page that appears in none (not registered, or in a cluster with a path of its own)
     * the current panel, else the admin.
     */
    protected function pagePanel(): Panel
    {
        $panels = app(Panels::class);

        return $panels->resolve(app(Pages::class)->panelsOf($this->key()))
            ?? app(CurrentPanel::class)->get()
            ?? $panels->admin();
    }

    /**
     * A page of a cluster with a path of its own is outside every panel (`InteractsWithPanel`).
     */
    protected function servedInPanel(): bool
    {
        return $this->registeredEntry()?->underAdmin() ?? true;
    }

    /**
     * The page's entry in the registry (a `modify()` of it applied), or null while the page is not registered.
     */
    protected function registeredEntry(): ?PageEntry
    {
        $entry = app(Pages::class)->find($this->key());

        return $entry !== null && $entry->class === static::class ? $entry : null;
    }

    public function perPage(): int
    {
        return 25;
    }

    /**
     * The widgets over the page's content, under its header (Filament's name): widget classes (`Widget::key()` names
     * them) or entries (`WidgetEntry`), each told the table's active filters as `tableFilters`. A module adds its own
     * with `Hata::widgets('pages.<key>')`. None by default: no grid is drawn.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getHeaderWidgets(): array
    {
        return [];
    }

    /**
     * The widgets under the page's content, as `getHeaderWidgets()`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getFooterWidgets(): array
    {
        return [];
    }

    /**
     * The columns of the header widgets' grid: a number (from `lg`) or per breakpoint (`sm`…`2xl`, 1 to 12).
     *
     * @return int|array<string, int>
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The columns of the footer widgets' grid, as `getHeaderWidgetsColumns()`.
     *
     * @return int|array<string, int>
     */
    public function getFooterWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The grids of the header and footer widgets the signed-in user sees (the page's own, then those registered for
     * `pages.<key>`), each null when it draws none. Code only; the table's filters are read only when there is one.
     * Drawn by the shared header and central area (`HasPageWidgets`), whatever view the page has.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    protected function widgetGrids(): array
    {
        $user = Auth::user();

        return app(PageWidgets::class)->grids(
            $user instanceof HataUser ? $user : null,
            $this->target(),
            $this->getHeaderWidgets(),
            $this->getFooterWidgets(),
            $this->getHeaderWidgetsColumns(),
            $this->getFooterWidgetsColumns(),
            fn (): array => ['tableFilters' => $this->activeListFilters()],
        );
    }

    public function newModel(): Model
    {
        $class = $this->recordClass();

        return new $class;
    }

    /**
     * The class of the table's records: `$model`, else, on a page that declares `records()`, `Hata\Tables\Record`.
     *
     * @return class-string<Model>
     *
     * @throws LogicException when the page sets no `$model` and declares no `records()`
     */
    public function recordClass(): string
    {
        if (isset(static::$model)) {
            return static::$model;
        }

        if ($this->declaresRecords()) {
            return Record::class;
        }

        throw new LogicException('The page ['.static::class.'] has no records: set $model or declare records().');
    }

    /**
     * Whether the user may open the page: access to its panel (the gate `hata.panel`, for the admin `admin.access`;
     * unless the page's cluster does not require it, `Cluster::requiresAdminAccess()`) and the page's permission as
     * registered (a `modify()` of its entry applies), or access to the current panel (else the admin) and its own
     * `permission()` while the page is not registered.
     */
    public function allows(HataUser $user): bool
    {
        $entry = $this->registeredEntry();

        if (($entry?->cluster?->requiresAdminAccess() ?? true) && ! Gate::forUser($user)->allows('hata.panel', $this->pagePanel())) {
            return false;
        }

        if ($entry !== null) {
            return app(Pages::class)->allows($user, $entry);
        }

        $permission = $this->permission();

        return match (true) {
            $permission === null => true,
            $permission instanceof Closure => (bool) $permission($user),
            default => Gate::forUser($user)->allows($permission),
        };
    }

    /**
     * A page of the table's records, read once per request (until `forgetList()`). Of `$model`: `getEloquentQuery()`,
     * the filters that hold one of their options, the columns' eager loads and the chosen sort or `defaultSort()`;
     * the page query, the count and one query per eager load, whatever the number of rows; a relation filter's
     * options add one query. Of `records()`: its array filtered, sorted and sliced (`tableRecordsFrom()`), or its
     * paginator, and only the page's rows wrapped in `recordClass()`; no query.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function getTableRecords(): LengthAwarePaginator
    {
        if ($this->tableRecordsPage !== null) {
            return $this->tableRecordsPage;
        }

        $records = $this->records();

        if ($records === null) {
            $query = $this->recordQuery();
            $this->applyFilters($query);

            return $this->tableRecordsPage = $this->tableRecords($query, $this->listColumns, $this->perPage(), $this->defaultSort());
        }

        $class = $this->arrayRecordClass();

        if ($records instanceof LengthAwarePaginator) {
            return $this->tableRecordsPage = $this->wrapPaginator($records, $class);
        }

        $filters = [];

        foreach ($this->listFilters as $filter) {
            $filters[$filter->key] = $filter;
        }

        $active = [];

        foreach ($this->activeListFilters() as $key => $value) {
            $active[] = [$filters[$key], $value];
        }

        return $this->tableRecordsPage = $this->tableRecordsFrom($records, $this->listColumns, $this->perPage(), $this->defaultSort(), $active, $class);
    }

    /**
     * Whether a filter narrows the table.
     */
    public function isFiltered(): bool
    {
        return $this->hasListFilterValue();
    }

    public function clearFilters(): void
    {
        $this->clearListFilters();
        $this->selected = [];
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
        $form = Form::make($this->formComponents(), FormPlace::Page, "the page [{$key}]")->labelsUsing(...$this->formLabels());

        self::ensurePlaceholdersShowSomething($form);

        if ($form->fields() !== [] && ! (method_exists($this, 'save') && (new ReflectionMethod($this, 'save'))->isPublic())) {
            throw new LogicException("The page [{$key}] declares a form but no public save() method.");
        }

        return $form;
    }

    /**
     * The target of the form cards (`Hata::formCards()`) the page's form draws, each in the card frame (top before the
     * form's cards, main after them, side in the side column, or after main when the form has none), or null (the
     * default) for none: no registry lookup then. A page that names one fills the cards in its `mount()`
     * (`mountExtensions()`), validates them with its form in `save()` (`validateWithCards()`) and saves them inside
     * its transaction (`saveExtensions()`), as the account's Profile page does for `profile`; `formCardRecord()` is
     * the record they are filled from and shown with.
     */
    public function formCardTarget(): ?string
    {
        return null;
    }

    /**
     * The record the form cards are filled from, saved into and shown with (an information card's `$record`): none
     * by default; the account's Profile page gives the signed-in user.
     */
    protected function formCardRecord(): ?Model
    {
        return null;
    }

    /**
     * The form cards the signed-in user sees on the page's form: none without a `formCardTarget()`.
     *
     * @return list<FormCard>
     */
    #[Computed]
    public function formCards(): array
    {
        return $this->formCardTarget() === null ? [] : app(FormCards::class)->for($this->formContext());
    }

    /**
     * Refuses a `Placeholder` of the form that shows nothing.
     *
     * @throws InvalidArgumentException
     */
    protected static function ensurePlaceholdersShowSomething(Form $form): void
    {
        foreach ($form->fields() as $field) {
            if ($field instanceof Placeholder) {
                $field->ensureShowsSomething();
            }
        }
    }

    /**
     * How the form names its fields and its `Placeholder`s' headings (`Form::labelsUsing()`): the field's own
     * `label()`, else the site's `hata_pages.<key>.fields.<name>` (a relationship field's relation as its name,
     * `ResourceForm::labelName()`, for a page whose form is a resource's form), a group's `label` line for a list
     * whose items are named under it; and that key (`Form::labelKeyFor()`).
     *
     * @return array{0: Closure(Field): string, 1: Closure(Placeholder): ?string, 2: Closure(Field): string}
     */
    protected function formLabels(): array
    {
        $labelKey = fn (Field $field): string => $field->labelKey ?? $this->translationKey('fields.'.ResourceForm::labelName($field));

        return [
            fn (Field $field): string => VendorTranslations::fieldLabel($labelKey($field)),
            function (Placeholder $field): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = $this->translationKey("fields.{$field->name}");

                return Lang::has($line) ? VendorTranslations::label($line) : null;
            },
            $labelKey,
        ];
    }

    /**
     * What the form's `Placeholder` views and cards are told: the target (`formCardTarget()`, else `pages.<key>`), no
     * type, the signed-in user, not a create form.
     */
    protected function formContext(): FormContext
    {
        $user = Auth::user();

        return new FormContext($this->formCardTarget() ?? 'pages.'.$this->key(), null, $user instanceof HataUser ? $user : null, false);
    }

    /**
     * "Save and go" lands on the page itself when the address it was given is not this site's.
     */
    protected function formUrl(): string
    {
        $entry = $this->registeredEntry();

        return $entry !== null ? $entry->url() : $this->pagePanel()->route('pages.'.$this->key());
    }

    /**
     * `$this->table` (`InteractsWithTable`) and `$this->form` (`InteractsWithForm`): one `__get` for both traits.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        return $property === 'table' ? $this->tableView() : $this->formProperty($property);
    }

    /**
     * The page's table: its columns (`pages.<key>`), this request's page of records, the sort, its filters'
     * empty state and `recordClasses()`.
     *
     * @throws LogicException when the page's table has no columns
     */
    protected function makeTableView(): TableView
    {
        $columns = $this->listColumns;

        if ($columns === []) {
            throw new LogicException("The page [{$this->key()}] has no table: table() declares no columns.");
        }

        $records = $this->getTableRecords();
        [$sortBy, $direction] = $this->tableSort($columns, $this->defaultSort());
        $filtered = $this->isFiltered();

        return new TableView(
            columns: $columns,
            records: $records,
            context: $this->listContext(),
            sortBy: $sortBy,
            direction: $direction,
            emptyHeading: (string) ($filtered ? __('hata::resources.list.no_results.title') : VendorTranslations::label($this->emptyStateHeading() ?? 'hata::resources.table.empty.title')),
            emptyText: (string) ($filtered ? __('hata::resources.list.no_results.description') : VendorTranslations::label($this->emptyStateDescription() ?? 'hata::resources.table.empty.description')),
            emptyIcon: $filtered ? 'magnifying-glass' : ($this->emptyStateIcon() ?? 'inbox'),
            filtered: $filtered,
            recordClasses: $this->recordClasses(),
            grid: ContentGrid::for($this),
            layout: app(Pages::class)->layout($this->key()),
        );
    }

    /**
     * The shared page header, the form when `form()` has fields and, when `table()` has columns, the shared table.
     */
    public function render(): View
    {
        return view('hata::partials.admin.page');
    }

    protected function listContext(): ListContext
    {
        return new ListContext($this->target(), null, $this->openTabKey(), trash: $this->inTrashTab());
    }

    /**
     * The table's tabs: the built-in All (not counted on a table of `records()`) changed by `getTabs()` and a
     * module's `Hata::tabs('pages.<key>')`; none for a page without a table.
     *
     * @return array<string, Tab>
     *
     * @throws LogicException when a tab of a `records()` table counts its records (`badge()` with no argument), a trash
     *                        tab is on records without a trash, or the form's tabs keep theirs under `?tab=`
     */
    protected function makeListTabs(): array
    {
        $user = Auth::user();

        // the compiled columns, not `listColumns`: those ask the list's context, which names the open tab
        if (! $user instanceof HataUser || app(TableColumns::class)->resolve($this->target())->all() === []) {
            return [];
        }

        $arrayRecords = $this->declaresRecords();
        $tabs = TabSet::resolve(TabSet::defaults(counted: ! $arrayRecords), $this->getTabs(), static::$automaticTabs, $this->target(), $user);
        TabSet::ensureTrashIsKept($tabs, ! $arrayRecords && isset(class_uses_recursive($this->recordClass())[SoftDeletes::class]), $this->target());

        foreach ($arrayRecords ? $tabs : [] as $key => $tab) {
            if ($tab->countsAsBadge()) {
                throw new LogicException("The page [{$this->key()}] shows records(), so its tab [{$key}] cannot count its records: badge() with no argument needs a query. Give badge() a value or a closure.");
            }
        }

        if (count($tabs) > 1) {
            $this->ensureFormTabsKeepOffTab();
        }

        return $tabs;
    }

    /**
     * The table's tab bar keeps the open tab under `?tab=`: a form's `Tabs` persisted under the same key would
     * overwrite it in the address.
     *
     * @throws LogicException naming the page and the form's tabs
     */
    private function ensureFormTabsKeepOffTab(): void
    {
        foreach (Schema::containers($this->formComponents()) as $component) {
            if ($component instanceof Tabs && $component->queryKey === 'tab') {
                throw new LogicException("The page [{$this->key()}] has table tabs, which keep the open tab under the query string key [tab], and its form's tabs [{$component->displayName()}] keep theirs under the same key. Give the form's tabs another key: persistTabInQueryString('…').");
            }
        }
    }

    protected function defaultActiveTab(): ?string
    {
        return $this->getDefaultActiveTab();
    }

    /**
     * The counts of the tabs whose badge is their count, by key, with the table's filters (not those that narrow the
     * rows only): one query; none without a tab bar or on a table of `records()`.
     *
     * @return array<string, int>
     */
    public function tabCounts(): array
    {
        return $this->declaresRecords() ? [] : $this->countTabs(fn (Tab $tab): Builder => $this->applyFilters($tab->applyTo($this->scopedQuery()), rows: false));
    }

    /**
     * The page's base query (`getEloquentQuery()`, its scopes) narrowed by the current panel
     * (`Panel::scopeRecordQuery()`; as it is outside the panels) and the open tab: what its table and its row actions
     * may reach.
     *
     * @return Builder<Model>
     */
    final protected function recordQuery(): Builder
    {
        $query = $this->scopedQuery();

        return $this->openTab()?->applyTo($query) ?? $query;
    }

    /**
     * The page's base query narrowed by the current panel, in every tab.
     *
     * @return Builder<Model>
     */
    private function scopedQuery(): Builder
    {
        $query = $this->getEloquentQuery();

        return app(CurrentPanel::class)->get()?->scopeRecordQuery($query, $this) ?? $query;
    }

    /**
     * One record of the table by its key. Of `records()`: the row of that key in the whole array (not only the
     * filtered page), or in the current page of a paginator it returns, wrapped; null when it is not there.
     */
    protected function findListRecord(int|string $key): ?Model
    {
        $records = $this->records();

        if ($records === null) {
            $query = $this->recordQuery();

            return static::keyFits($query->getModel(), $key) ? $query->whereKey($key)->first() : null;
        }

        $rows = match (true) {
            $records instanceof LengthAwarePaginator => $records->items(),
            $records instanceof Collection => $records->all(),
            default => $records,
        };

        if (! array_key_exists($key, $rows) || ! is_array($rows[$key])) {
            return null;
        }

        return Record::fromArrays([$key => $rows[$key]], $this->arrayRecordClass())->first();
    }

    /**
     * The class an array page wraps its rows in: `recordClass()`, which `Pages` checks is a `Record`.
     *
     * @return class-string<Record>
     */
    private function arrayRecordClass(): string
    {
        $class = $this->recordClass();

        if (! is_a($class, Record::class, true)) {
            throw new LogicException("The page [{$this->key()}] shows records(), so its \$model must be a subclass of ".Record::class.", [{$class}] given.");
        }

        return $class;
    }

    /**
     * A paginator `records()` returned, its items wrapped: its total, page size and page kept.
     *
     * @param  LengthAwarePaginator<array-key, array<string, mixed>>  $records
     * @param  class-string<Record>  $class
     * @return LengthAwarePaginator<int, Model>
     */
    private function wrapPaginator(LengthAwarePaginator $records, string $class): LengthAwarePaginator
    {
        /** @var array<array-key, array<string, mixed>> $items */
        $items = $records->items();

        /** @var Paginator<int, Model> $paginator */
        $paginator = new Paginator(Record::fromArrays($items, $class), $records->total(), $records->perPage(), $records->currentPage(), [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);

        return $paginator;
    }

    protected function forgetList(): void
    {
        $this->tableRecordsPage = null;

        // The action emptied the page the table was on: show the last one that still has rows.
        if ($this->getPage() > 1 && $this->getTableRecords()->isEmpty()) {
            $this->setPage(max(1, $this->getTableRecords()->lastPage()));
            $this->tableRecordsPage = null;
        }
    }

    /**
     * The page's own guard (`GuardsPage`), again before a registered action runs.
     */
    protected function authorizeList(): void
    {
        $this->bootGuardsPage();
    }
}
