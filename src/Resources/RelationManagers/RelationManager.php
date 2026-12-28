<?php

namespace Hata\Resources\RelationManagers;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\Contracts\HasActions;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Livewire\Admin\Concerns\ChoosesRelatedRecords;
use Hata\Livewire\Admin\Concerns\HandlesRecordTable;
use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Livewire\Admin\Concerns\HasListTabs;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\RelationManagers\Concerns\HasRelationActions;
use Hata\Resources\RelationManagers\Concerns\HasRelationDialog;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Columns\Column;
use Hata\Tables\Concerns\InteractsWithTable;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Tab;
use Hata\Tables\TableView;
use Hata\Tables\TabSet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use LogicException;
use ReflectionMethod;

/**
 * A table of a record's related records under the record on its edit page (Filament's relation manager), listed by the
 * parent's resource in `getRelations()`. A whole manager is its relationship when the related model has a resource:
 *
 *     class EquipmentRelationManager extends RelationManager
 *     {
 *         protected static string $relationship = 'equipment';
 *     }
 *
 * Its table (columns, filters, record actions) is then the related resource's: its declared `table()`, `filters()` and
 * `recordActions()` and a module's entries on `resources.<related key>`, never Hata's generic list entries of
 * `resources.*` (Edit, Delete, the status and removal columns): the manager's own actions replace them. `table()` and
 * `filters()` declared here replace the related resource's. Everything is compiled under the manager's target
 * `relations.<resource key>.<relationship>` (`target()`), so a module adds, changes or removes its columns, filters,
 * actions and tabs there or under `relations.*`. The related resource is found by itself (`Resources::forModel()` of the
 * related model) unless `$relatedResource` names one (a content type or a group, which share `Entry`).
 *
 * The records are the relation's, narrowed by the related resource's base query (its scopes and the panel's
 * `recordQuery()`: their where constraints and removed global scopes, grouped) and then `modifyQueryUsing()`
 * (`getRelationshipQuery()`); the tab's count on the edit page applies the same constraints in its one query.
 *
 * A Livewire component of its own, mounted lazily by the edit page for the open tab only, with the parent's key and its
 * resource's key, both locked. Every request (the first and each update) reads the parent again through its resource's
 * query (404 when it is gone, outside it, or the resource does not list this manager) and checks `canViewForRecord()`
 * (403); the browser may call only the table's actions (`BrowserCalls`), and a record action's record must be in the
 * manager's query. Its search, sort, filters, page and open tab stay in its own state, out of the page's address.
 *
 * @property-read list<TableColumn> $listColumns
 * @property-read list<TableFilter> $listFilters
 * @property-read TableView $table
 * @property-read Form $form
 */
abstract class RelationManager extends Component implements HasActions
{
    use ChoosesRelatedRecords;
    use HandlesRecordTable;
    use HasListExtensions {
        actionRecord as protected listRecord;
    }
    use HasListTabs;
    use HasRelationActions;
    use HasRelationDialog, InteractsWithForm {
        HasRelationDialog::formRecord insteadof InteractsWithForm;
        HasRelationDialog::mountInteractsWithForm insteadof InteractsWithForm;
        HasRelationDialog::renderingInteractsWithForm insteadof InteractsWithForm;
        HasRelationDialog::saveAndGo insteadof InteractsWithForm;
        InteractsWithForm::__get as private formProperty;
        InteractsWithForm::renderingInteractsWithForm as private renderingForm;
    }
    use InteractsWithPanel;
    use InteractsWithTable;
    use WithoutUrlPagination;
    use WithPagination;

    /**
     * The longest search term used; a longer one is cut.
     */
    public const int SEARCH_MAX = 200;

    /**
     * The relation method on the parent model (Filament's name).
     */
    protected static string $relationship;

    /**
     * The related resource's class; null finds the resource of the related model (`Resources::forModel()`). A content
     * type or a resource group is named here, as `Resources::forModel()` finds neither.
     *
     * @var class-string<resource>|null
     */
    protected static ?string $relatedResource = null;

    /**
     * The tab's label (a translation key or a plain text); null for the related resource's `pluralModelLabel()`, else
     * the relationship made readable.
     */
    protected static ?string $title = null;

    /**
     * The tab's Flux icon; null for the related resource's `navigationIcon()`, else none.
     */
    protected static ?string $icon = null;

    /**
     * The attribute that names a related record in dialogs and pickers; null for the related resource's title.
     */
    protected static ?string $recordTitleAttribute = null;

    /**
     * Whether the tab's badge is the number of related records (read with every manager's in one query).
     */
    protected static bool $showsCount = true;

    /**
     * Whether a column or filter that points back to the parent through the inverse relation (`maker.name`, the maker
     * filter in a maker's machines) is left out: it always shows the same parent. False keeps it.
     */
    protected static bool $hidesInverseRelation = true;

    /**
     * Whether the tabs start from the built-in ones (`getTabs()` changes them); false makes `getTabs()` the whole list.
     */
    protected static bool $automaticTabs = true;

    /**
     * Where the manager creates and edits its records: `'modal'` (its dialog) or `'pages'` (the related resource's
     * pages, `?return=` back here); null (the default) lets the rules decide (`RelationManagerMode::decide()`). Pages
     * needs a related resource; a modal over translatable records is refused.
     */
    protected static ?string $mode = null;

    /**
     * False drops every built-in action (create, edit, delete, attach, …): only the ones the maps add remain.
     */
    protected static bool $automaticActions = true;

    /**
     * The key of the parent's resource.
     */
    #[Locked]
    public string $ownerResource = '';

    /**
     * The parent record's key.
     */
    #[Locked]
    public int|string $ownerKey = '';

    /**
     * The open tab's key, in the manager's own state (never the page's address).
     */
    public string $activeTab = '';

    /**
     * The filters' values, in the manager's own state (never the page's address).
     *
     * @var array<string, mixed>
     */
    public array $filters = [];

    public string $search = '';

    /**
     * The key of the column the table is sorted by (Filament's name); empty for the default order.
     */
    public string $tableSortColumn = '';

    /**
     * `asc` or `desc`.
     */
    public string $tableSortDirection = '';

    /**
     * The related resource's base query over the manager's queries, once built. Not public: never in the state.
     */
    private ?RelationQuery $relationQueryInstance = null;

    private bool $relationQueryBuilt = false;

    /**
     * The parent's resource and record, read once per request (or given by the edit page). Not public: never in the
     * state.
     */
    private ?Resource $ownerInstance = null;

    private ?Model $ownerModel = null;

    /**
     * The related resource, once looked up in a request (`relatedResource()`).
     */
    private ?Resource $relatedInstance = null;

    private bool $relatedLooked = false;

    /**
     * The manager's own columns, filters and actions, compiled once per instance. Not public: never in the state.
     *
     * @var array{columns: list<TableColumn>, filters: list<TableFilter>}|null
     */
    private ?array $compiled = null;

    /**
     * The page of records read in this request, until `forgetList()`.
     *
     * @var LengthAwarePaginator<int, Model>|null
     */
    private ?LengthAwarePaginator $tableRecordsPage = null;

    /**
     * The relation method this manager lists.
     */
    final public static function getRelationshipName(): string
    {
        return static::$relationship;
    }

    /**
     * Called before the relation is first read, with the parent's model: a manager that brings its relation with it
     * gives it to the model here (`resolveRelationUsing()`); nothing by default.
     */
    public static function prepareModel(Model $model): void {}

    /**
     * The related resource's class named in `$relatedResource`, or null to find it by the related model.
     *
     * @return class-string<resource>|null
     */
    final public static function relatedResourceClass(): ?string
    {
        return static::$relatedResource;
    }

    /**
     * Whether the manager declares its own `form()`.
     */
    final public static function declaresForm(): bool
    {
        return (new ReflectionMethod(static::class, 'form'))->getDeclaringClass()->getName() !== self::class;
    }

    /**
     * The mode `$mode` forces, or null.
     */
    final public static function forcedMode(): ?RelationManagerMode
    {
        if (static::$mode === null) {
            return null;
        }

        $mode = RelationManagerMode::tryFrom(static::$mode);

        if ($mode === null || $mode === RelationManagerMode::None) {
            throw new ResourceRegistrationException('The relation manager ['.static::class."] sets \$mode = '".static::$mode."': give 'modal' (its dialog) or 'pages' (the related resource's pages), or leave it null for the rules to decide. To have no create and no edit, drop them in getHeaderActions() ('create' => false) and recordActions() ('edit' => false).");
        }

        return $mode;
    }

    /**
     * Whether the tab's badge is the count (`$showsCount`).
     */
    final public static function showsCount(): bool
    {
        return static::$showsCount;
    }

    /**
     * A manager of the parent the edit page has read and checked already, to ask its title, badge, visibility and
     * count without a request of its own.
     *
     * @internal
     */
    final public static function forOwner(Resource $resource, Model $owner): static
    {
        $manager = app(static::class);
        $manager->ownerResource = $resource->key();
        $manager->ownerKey = $owner->getKey();
        $manager->ownerInstance = $resource;
        $manager->ownerModel = $owner;

        return $manager;
    }

    /**
     * Reads and checks the parent, and refuses forms that cannot work here (`checkForms()`): on the first request…
     */
    public function mount(): void
    {
        $this->authorizeList();
        $this->checkForms();
    }

    /**
     * …and on every update.
     */
    public function hydrate(): void
    {
        $this->authorizeList();
    }

    /**
     * An action of the parent's page changed what is listed here (it dispatches `hata-relations-refresh`): the records
     * are read again.
     */
    #[On('hata-relations-refresh')]
    public function refreshRelation(): void
    {
        $this->forgetList();
    }

    /**
     * The table's columns (`TextColumn::make('name')`, …); empty (the default) takes the related resource's.
     *
     * @return list<Column|TableColumn>
     */
    public function table(): array
    {
        return [];
    }

    /**
     * The table's filters; empty (the default) takes the related resource's.
     *
     * @return list<Filter>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * The form of a related record in the manager's slide-over; empty (the default) takes the related resource's. Refused
     * over translatable records, which their resource's pages create and edit.
     *
     * @return list<mixed>
     */
    public function form(): array
    {
        return [];
    }

    /**
     * The pivot's fields of a many-to-many relation, for attaching and editing.
     *
     * @return list<mixed>
     */
    public function pivotForm(): array
    {
        return [];
    }

    /**
     * The buttons over the manager's table (Filament's `getHeaderActions()`), an override map over its built-ins
     * (`AutomaticActions`: `create`, `attach`, and the optional `associate`): `true` turns an optional one on
     * (`'associate' => true`), `false` drops one (`'create' => false`), a closure changes one (`'create' => fn
     * (CreateAction $action) => $action->label('Add')`; it turns an optional one on too), an unkeyed
     * `Action::make('import')` adds one. A built-in keeps its permission under a closure: the closure's `authorize()`
     * narrows it, never widens it, and so does an action the closure returns instead. Their closures get the parent
     * record. A module's `Hata::headerActions('relations.<key>.<relationship>')` applies after them.
     *
     * @return array<array-key, mixed>
     */
    public function getHeaderActions(): array
    {
        return [];
    }

    /**
     * The actions on one related record (Filament's `recordActions()`), an override map over its built-ins (`edit`,
     * `delete`, `detach`, the optional `dissociate` or a many-to-many's `delete`, and in the trash tab `restore` and
     * `forceDelete`), as `getHeaderActions()`; added after them, the related resource's own unkeyed
     * `recordActions()`. A module's `Hata::recordActions(…)` on the related resource or the manager.
     *
     * @return array<array-key, mixed>
     */
    public function recordActions(): array
    {
        return [];
    }

    /**
     * The actions of the selection bar (`BulkAction` only), an override map over its built-ins (`delete`, `detach`,
     * the optional `dissociate` or a many-to-many's `delete`, and in the trash `restore` and `forceDelete`), as
     * `recordActions()`. A module's `Hata::bulkActions(…)`.
     *
     * @return array<array-key, mixed>
     */
    public function bulkActions(): array
    {
        return [];
    }

    /**
     * The manager's tabs, an override map over the built-in All (Filament's `getTabs()`; see `Resource::getTabs()`).
     *
     * @return array<string, false|Closure(Tab): (Tab|null|void)|Tab>
     */
    public function getTabs(): array
    {
        return [];
    }

    /**
     * The key of the tab the manager opens on; null (or a key it lacks) opens the first.
     */
    public function getDefaultActiveTab(): ?string
    {
        return null;
    }

    /**
     * Narrows the relation's records (Filament's `modifyQueryUsing()` on the table): applied to the list, its tabs'
     * counts and the tab's count on the edit page.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function modifyQueryUsing(Builder $query): Builder
    {
        return $query;
    }

    /**
     * The order while no sortable column is chosen; null for the related resource's `defaultSort()`, else the newest
     * first.
     *
     * @return array{0: string, 1: 'asc'|'desc'}|null
     */
    public function defaultSort(): ?array
    {
        return null;
    }

    /**
     * Records per page.
     */
    public function perPage(): int
    {
        return 10;
    }

    /**
     * The empty state's heading (a text or a translation key); null for Hata's.
     */
    public function emptyStateHeading(): ?string
    {
        return null;
    }

    /**
     * The text under the empty state's heading; null for Hata's.
     */
    public function emptyStateDescription(): ?string
    {
        return null;
    }

    /**
     * The empty state's icon; null for the tab's icon.
     */
    public function emptyStateIcon(): ?string
    {
        return null;
    }

    /**
     * Whether the manager only lists (no create, edit, delete, attach or associate): a `hasManyThrough` always is.
     */
    public function isReadOnly(): bool
    {
        return $this->relationKind() === RelationKind::HasManyThrough;
    }

    /**
     * Whether the user sees the tab (Filament's name): `view` or `edit` on the parent and, with a related resource,
     * `view` on it.
     */
    public function canViewForRecord(Model $owner, HataUser $user): bool
    {
        $resource = $this->owner();

        if (! $resource->allows('view', $user, $owner) && ! $resource->allows('edit', $user, $owner)) {
            return false;
        }

        return $this->relatedResource()?->allows('view', $user) ?? true;
    }

    /**
     * The tab's badge; null (the default) for the count when `$showsCount`, else none.
     */
    public function getBadge(Model $owner): ?string
    {
        return null;
    }

    /**
     * The tab's label: `$title`, else the site's `hata_resources.<owner key>.relations.<relationship>.label` (as the
     * manager's form fields are named under the relation first), else the related resource's `pluralModelLabel()`,
     * else the relationship made readable.
     */
    public function getTitle(): string
    {
        if (static::$title !== null) {
            return VendorTranslations::label(static::$title);
        }

        $line = $this->translationKey('label');

        if (Lang::has($line)) {
            return VendorTranslations::label($line);
        }

        return $this->relatedResource()?->pluralModelLabel() ?? Str::headline(static::$relationship);
    }

    /**
     * The key of one of the manager's lines, among its parent resource's: `hata_resources.<owner
     * key>.relations.<relationship>.<line>`, in the files the parent reads (`Resource::translationKey()`).
     */
    protected function translationKey(string $line): string
    {
        $line = 'relations.'.static::$relationship.'.'.$line;

        return app(Resources::class)->find($this->ownerResource)?->translationKey($line) ?? "hata_resources.{$this->ownerResource}.{$line}";
    }

    /**
     * The tab's icon: `$icon`, else the related resource's `navigationIcon()`, else none.
     */
    public function getIcon(): ?string
    {
        return static::$icon ?? $this->relatedResource()?->navigationIcon();
    }

    /**
     * The parent's resource: 404 when it is not there, not in the component's panel, not available, or does not list
     * this manager.
     */
    final public function owner(): Resource
    {
        if ($this->ownerInstance !== null) {
            return $this->ownerInstance;
        }

        $resources = app(Resources::class);
        $resource = $resources->find($this->ownerResource);

        abort_unless($resource !== null && ! $resource->isGroup() && in_array($this->panelId, $resources->panelsOf($resource), true) && $resource->isAvailable(), 404);
        abort_unless(in_array(static::class, RelationManagerRegistry::managersOf(app(RelationManagerRegistry::class)->for($resource, $resources)), true), 404);

        return $this->ownerInstance = $resource;
    }

    /**
     * The parent record, read through its resource's query (`recordQuery()`); 404 when it is not there.
     */
    final public function ownerRecord(): Model
    {
        if ($this->ownerModel !== null) {
            return $this->ownerModel;
        }

        $query = $this->owner()->recordQuery();

        abort_unless(static::keyFits($query->getModel(), $this->ownerKey), 404);

        return $this->ownerModel = $query->whereKey($this->ownerKey)->first() ?? abort(404);
    }

    /**
     * The kind of the relation (no query).
     */
    final public function relationKind(): RelationKind
    {
        return RelationKind::of($this->relation()) ?? throw new LogicException('The relation manager ['.static::class.'] manages a relation of a kind no manager takes.');
    }

    /**
     * The related resource: `$relatedResource`, else the resource of the related model; null when it has none.
     */
    public function relatedResource(): ?Resource
    {
        if ($this->relatedLooked) {
            return $this->relatedInstance;
        }

        $resources = app(Resources::class);
        $named = static::$relatedResource;
        $this->relatedLooked = true;

        return $this->relatedInstance = $named !== null ? $resources->byClass($named) : $resources->forModel($this->relation()->getRelated());
    }

    /**
     * The relation's records narrowed by the related resource's base query and `modifyQueryUsing()`: the list, its
     * tabs and its actions reach nothing else.
     *
     * @return Builder<Model>
     */
    final public function getRelationshipQuery(): Builder
    {
        $relation = $this->ownerRecord()->{static::$relationship}();
        assert($relation instanceof Relation);
        /** @var Builder<Model> $query */
        $query = $relation->getQuery();

        // a pivot or a through table joins in: the rows are the related model's columns alone
        if ($this->relationKind() !== RelationKind::HasMany && $this->relationKind() !== RelationKind::MorphMany) {
            $query->select($query->getModel()->qualifyColumn('*'));
        }

        $query->with($this->relationQuery()?->eagerLoads() ?? []);

        return $this->constrain($query);
    }

    /**
     * Applies the related resource's base query (its where constraints, grouped, and the global scopes it removes) and
     * `modifyQueryUsing()` to a query of the related model: the manager's list, or the tab's count on the edit page.
     *
     * @internal
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    final public function constrain(Builder $query): Builder
    {
        return $this->modifyQueryUsing($this->relationQuery()?->constrain($query) ?? $query);
    }

    /**
     * The target of the manager's columns, filters, actions and tabs in the list registries:
     * `relations.<resource key>.<relationship>`.
     */
    final public function target(): string
    {
        return 'relations.'.$this->ownerResource.'.'.static::$relationship;
    }

    /**
     * The order while no sort is chosen: `defaultSort()`; else, with a related resource, none here (the related
     * resource orders the query itself, `applyDefaultSort()`: a content type's `date` is no column); else the newest
     * first.
     *
     * @return array{0: string, 1: string}|null
     */
    public function tableDefaultSort(): ?array
    {
        return $this->defaultSort() ?? ($this->relatedResource() === null ? [$this->relation()->getRelated()->getKeyName(), 'desc'] : null);
    }

    /**
     * Whether the related model keeps a search index (a resource's `Searchable`, or Hata's own `HasSearchIndex`).
     */
    public function searchable(): bool
    {
        $traits = class_uses_recursive($this->relation()->getRelated());

        return isset($traits[Searchable::class]) || isset($traits[HasSearchIndex::class]);
    }

    /**
     * @return list<TableColumn>
     */
    #[Computed]
    public function listColumns(): array
    {
        return app(TableColumns::class)->for($this->listUser(), $this->listContext(), $this->compiled()['columns']);
    }

    /**
     * @return list<TableFilter>
     */
    #[Computed]
    public function listFilters(): array
    {
        return app(TableFilters::class)->for($this->listUser(), $this->listContext(), $this->compiled()['filters']);
    }

    /**
     * The manager's record and bulk actions (`compiledActions()`); no toolbar ones.
     *
     * @return list<Action>
     */
    protected function listActions(string $placement): array
    {
        return in_array($placement, ['record', 'bulk'], true) ? $this->compiledActions($placement) : [];
    }

    /**
     * The header actions over the table (create, attach, associate and the manager's own).
     *
     * @param  array<string, mixed>  $context
     * @return list<Action>
     */
    protected function otherPlacementActions(string $placement, array $context): array
    {
        return $placement === 'header' ? $this->compiledActions('header') : [];
    }

    /**
     * Every action of a manager, its header's too, is given the manager's list context (its target, tab and trash).
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionListContext(array $context): ?ListContext
    {
        return $this->listContext();
    }

    /**
     * A dialog's action left the runner's stack: its form's state goes.
     */
    protected function actionUnmounted(int $index): void
    {
        $this->closeDialog();
    }

    /**
     * A header action is the parent record's; a row's, the row's (through the manager's own query).
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecord(array $context): ?Model
    {
        if (($context['placement'] ?? null) === 'header') {
            abort_if(array_key_exists('record', $context), 404);

            return $this->ownerRecord();
        }

        return $this->listRecord($context);
    }

    /**
     * This request's page of records (until `forgetList()`): the manager's query in the open tab, the filters, the
     * search, the columns' eager loads and the sort; the page query, its count and one query per eager load.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function getTableRecords(): LengthAwarePaginator
    {
        if ($this->tableRecordsPage !== null) {
            return $this->tableRecordsPage;
        }

        return $this->tableRecordsPage = $this->tableRecords($this->narrowedQuery(), $this->listColumns, $this->perPage(), $this->tableDefaultSort());
    }

    /**
     * The manager's query in the open tab with its filters and search, in the related resource's default order when it
     * has one; the chosen sort goes before it (`tableRecords()`).
     *
     * @return Builder<Model>
     */
    private function narrowedQuery(): Builder
    {
        $query = $this->applyFilters($this->recordQuery());
        $term = trim($this->search);

        if ($term !== '' && $this->searchable()) {
            $query->scopes(['search' => [$term]]);
        }

        $related = $this->relatedResource();

        if ($this->defaultSort() === null && $related !== null) {
            // the related resource orders by its default itself (a content type's `date` is no column): a chosen sort
            // goes before it
            $related->applyDefaultSort($query, $related->defaultSort()[1]);
        }

        /** @var Builder<Model> $query */
        return $query;
    }

    /**
     * The counts of the tabs whose badge is their count, with the filters (not those that narrow the rows only): one
     * query; none without a tab bar.
     *
     * @return array<string, int>
     */
    public function tabCounts(): array
    {
        return $this->countTabs(fn (Tab $tab): Builder => $this->applyFilters($tab->applyTo($this->getRelationshipQuery()), rows: false));
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * Clears the search and the filters, but those that persist on clear.
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->clearListFilters();
        $this->selected = [];
        $this->resetPage();
    }

    public function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->hasListFilterValue();
    }

    /**
     * `$this->table` (`InteractsWithTable`), `$this->form` (the dialog's, `InteractsWithForm`); every other property as
     * Livewire serves it.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        return $property === 'table' ? $this->tableView() : $this->formProperty($property);
    }

    /**
     * The table, its tab bar over it.
     */
    public function render(): View
    {
        return view('hata::partials.admin.relations.manager');
    }

    /**
     * The table's shape while the manager loads.
     */
    public function placeholder(): string
    {
        return view('hata::partials.admin.relations.loading', ['relationship' => static::$relationship])->render();
    }

    protected function makeTableView(): TableView
    {
        $columns = $this->listColumns;

        if ($columns === []) {
            throw new LogicException('The relation manager ['.static::class.'] has no table: its related model has no resource, so declare table().');
        }

        $records = $this->getTableRecords();
        [$sortBy, $direction] = $this->tableSort($columns, $this->tableDefaultSort());
        $filtered = $this->isFiltered();
        $narrowed = $this->openTab()?->narrows() ?? false;
        $context = $this->listContext();
        $headerActions = $this->headerActions();

        return new TableView(
            columns: $columns,
            records: $records,
            context: $context,
            sortBy: $sortBy,
            direction: $direction,
            emptyHeading: match (true) {
                $filtered => (string) __('hata::resources.list.no_results.title'),
                $narrowed => (string) __('hata::resources.list.empty_tab.title'),
                default => VendorTranslations::label($this->emptyStateHeading() ?? 'hata::resources.relations.empty.title'),
            },
            emptyText: match (true) {
                $filtered => (string) __('hata::resources.list.no_results.description'),
                $narrowed => (string) __('hata::resources.list.empty_tab.description'),
                default => VendorTranslations::label($this->emptyStateDescription() ?? 'hata::resources.relations.empty.description'),
            },
            emptyIcon: $filtered ? 'magnifying-glass' : ($this->emptyStateIcon() ?? $this->getIcon() ?? 'inbox'),
            selectable: $this->listHasActions('bulk'),
            searchable: $this->searchable(),
            rowUrl: $this->rowUrl(),
            rowLabel: fn (Model $record): string => $this->listRecordTitle($record),
            filtered: $filtered,
            recordClasses: $this->relatedResource()?->recordClasses(),
            toolbarActions: $headerActions === [] ? null : new HtmlString(view('hata::partials.admin.relations.header-actions', [
                'actions' => $headerActions,
            ])->render()),
        );
    }

    /**
     * The address the first column links to: the related record's edit page in the current panel with the way back
     * to this tab (`relatedPageUrl()`, as the `edit` action's), for a user it opens for (`view`); on a group, its
     * member's. None without a related resource.
     *
     * @return Closure(Model): ?string
     */
    protected function rowUrl(): Closure
    {
        $related = $this->relatedResource();
        $user = $this->listUser();

        return function (Model $record) use ($related, $user): ?string {
            $owner = $related instanceof ResourceGroup ? $related->memberFor($record) : $related;

            return $owner !== null && $owner->allows('view', $user, $record) ? $this->relatedPageUrl('edit', $record) : null;
        };
    }

    /**
     * A row named by `$recordTitleAttribute`, else the related resource's title, else its `title` or `name`.
     */
    public function listRecordTitle(Model $record): string
    {
        if (static::$recordTitleAttribute !== null) {
            $value = $record->getAttribute(static::$recordTitleAttribute);

            return is_scalar($value) && (string) $value !== '' ? (string) $value : '#'.$record->getKey();
        }

        $related = $this->relatedResource();

        if ($related === null) {
            foreach (['title', 'name'] as $attribute) {
                $value = $record->getAttribute($attribute);

                if (is_scalar($value) && (string) $value !== '') {
                    return (string) $value;
                }
            }

            return '#'.$record->getKey();
        }

        return $related->getRecordTitle($record);
    }

    protected function listContext(): ListContext
    {
        $related = $this->relatedResource();

        return new ListContext(
            $this->target(),
            $related?->contentType(),
            $this->openTabKey(),
            resource: $related,
            trash: $this->inTrashTab(),
            relation: new RelationContext($this->ownerRecord(), $this->owner(), static::$relationship),
        );
    }

    /**
     * The built-in All changed by `getTabs()` and a module's `Hata::tabs()` on the manager's target.
     *
     * @return array<string, Tab>
     */
    protected function makeListTabs(): array
    {
        // the trash tab of a related model with a trash comes with its actions (restore, delete for good)
        $trashes = $this->hasTrash();
        $tabs = TabSet::resolve(TabSet::defaults(trashes: $trashes), $this->getTabs(), static::$automaticTabs, $this->target(), $this->listUser());
        TabSet::ensureTrashIsKept($tabs, $trashes, $this->target());

        return $tabs;
    }

    protected function defaultActiveTab(): ?string
    {
        return $this->getDefaultActiveTab();
    }

    /**
     * The manager's query in the open tab: what its list and its actions reach.
     *
     * @return Builder<Model>
     */
    protected function recordQuery(): Builder
    {
        $query = $this->getRelationshipQuery();

        return $this->openTab()?->applyTo($query) ?? $query;
    }

    protected function forgetList(): void
    {
        $this->tableRecordsPage = null;

        if ($this->getPage() > 1 && $this->getTableRecords()->isEmpty()) {
            $this->setPage(max(1, $this->getTableRecords()->lastPage()));
            $this->tableRecordsPage = null;
        }
    }

    /**
     * Reads the parent again through its resource's query (404) and checks the tab's permission (403).
     */
    protected function authorizeList(): void
    {
        $this->applyPanel();
        abort_unless($this->canViewForRecord($this->ownerRecord(), $this->listUser()), 403);
    }

    protected function chosenSortColumn(): string
    {
        return $this->tableSortColumn;
    }

    protected function chosenSortDirection(): string
    {
        return $this->tableSortDirection;
    }

    protected function chooseSort(string $column, string $direction): void
    {
        $this->tableSortColumn = $column;
        $this->tableSortDirection = $direction;
        $this->selected = [];
    }

    /**
     * The relation built on the parent record when it is known, else on a new parent (its names, no query).
     *
     * @return Relation<Model, Model, mixed>
     */
    private function relation(): Relation
    {
        $owner = $this->ownerModel ?? $this->owner()->newModel();
        $relation = $owner->{static::$relationship}();
        assert($relation instanceof Relation);

        return $relation;
    }

    /**
     * The related resource's base query laid over the manager's queries (`RelationQuery`), once per instance; null
     * without a related resource.
     */
    private function relationQuery(): ?RelationQuery
    {
        if ($this->relationQueryBuilt) {
            return $this->relationQueryInstance;
        }

        $related = $this->relatedResource();
        $this->relationQueryBuilt = true;

        return $this->relationQueryInstance = $related === null ? null : new RelationQuery($related, $this->listUser(), static::class);
    }

    /**
     * The manager's own columns and filters (`RelationEntries`), once per instance.
     *
     * @return array{columns: list<TableColumn>, filters: list<TableFilter>}
     */
    private function compiled(): array
    {
        return $this->compiled ??= RelationEntries::compile($this, $this->relatedResource(), $this->relation(), $this->table(), $this->filters(), static::$hidesInverseRelation);
    }

    /**
     * For a filter of a manager without a related resource: the key that labels it.
     *
     * @internal
     */
    public function key(): string
    {
        return static::$relationship;
    }

    /**
     * For a relation filter of a manager without a related resource: a new related model.
     *
     * @internal
     */
    public function newModel(): Model
    {
        return $this->relation()->getRelated()->newInstance();
    }

    private function listUser(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
