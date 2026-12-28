<?php

namespace Hata\Resources;

use Closure;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Exports\Exporter;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Pages;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Resources\Concerns\HasAuthor;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\RelationManagers\ContentTabPosition;
use Hata\Resources\RelationManagers\RelationGroup;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\Slugs;
use Hata\Support\Resources\ResourcePage;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Resources\SharedDifferences;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Translation\HasTranslationPrefix;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\Layout\Component;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Tab;
use Hata\Widgets\Widget;
use Hata\Widgets\WidgetEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LogicException;

/**
 * One of the site's models in the admin: its list, its form, its menu item and its permissions. A site writes one
 * class per model (`app/Hata/Resources`) and lists it in `config/hata.php` → `resources`; the model needs an
 * auto-incrementing integer key. Its traits switch on translations (`Translatable`), publishing (`Publishable`) and
 * a trash (`SoftDeletes`): `isTranslatable()`, `publishes()`, `trashes()`.
 */
abstract class Resource
{
    use HasTranslationPrefix;

    /**
     * The Eloquent model the resource edits.
     *
     * @var class-string<Model>
     */
    public static string $model;

    /**
     * The class that says what the list's records look like in a file (`Hata\Exports\Exporter`); null for a list without
     * an export. Naming one adds the actions `export` over the list and for the ticked rows, and the permission
     * `<key>.export`.
     *
     * @var class-string<Exporter>|null
     */
    protected static ?string $exporter = null;

    /**
     * Whether the list starts from the built-in tabs (`getTabs()` changes them); false makes `getTabs()` the whole list.
     */
    protected static bool $automaticTabs = true;

    /**
     * The traits of the model, read once per resource instance.
     *
     * @var array<string, string>|null
     */
    private ?array $modelTraits = null;

    /**
     * The Eloquent model the resource edits (Filament's name): `$model`, read through here so a core resource can
     * resolve its model when it is asked for (`UserResource`: the site's user model).
     *
     * @return class-string<Model>
     */
    public static function getModel(): string
    {
        return static::$model;
    }

    /**
     * What kind of resource this is (`ResourceKind`): a site's own (`Site`, the default), one Hata ships (`Core`:
     * users and roles, at `<admin>/<key>`, named `admin.<key>.index|create|edit`, with Hata's own permissions, menu
     * item, model and labels; a site changes one by subclassing it, `hata.users.resource`) or a content type
     * (`Content`: at `<admin>/content/<key>`, routed, labelled and given its permissions by content).
     */
    public function kind(): ResourceKind
    {
        return ResourceKind::Site;
    }

    /**
     * The panel the resource's pages are served in: the current panel when the resource appears in it, else the first
     * panel, in config order, it appears in (the admin when it is there).
     *
     * @throws LogicException when the resource appears in no panel (it is not registered)
     */
    public function panel(): Panel
    {
        return app(Panels::class)->resolve(app(Resources::class)->panelsOf($this))
            ?? throw new LogicException('The resource ['.static::class.'] appears in no panel: register it (config/hata.php → resources, or a panel\'s resources()).');
    }

    /**
     * The name of the route of one of the resource's pages (`index`, `create`, `edit`) in the panel (`panel()` when
     * none is given): `admin.<key>.<page>` for a core resource (in the admin only), `admin.content.<page>` for a
     * content type (which takes the key as `resource`), else the panel's generic `<id>.resources.<page>` (which
     * takes the key as `resource`). A resource in a cluster (`cluster()`): `<id>.<cluster key>.<slug>.<page>`, whatever
     * its kind.
     */
    public function routeName(string $page, ?Panel $panel = null): string
    {
        $cluster = $this->clusterInstance();

        if ($cluster !== null) {
            return ($panel ?? $this->panel())->routeName("{$cluster->key()}.{$this->slug()}.{$page}");
        }

        return match ($this->kind()) {
            ResourceKind::Core => "admin.{$this->key()}.{$page}",
            ResourceKind::Content => "admin.content.{$page}",
            ResourceKind::Site => ($panel ?? $this->panel())->routeName("resources.{$page}"),
        };
    }

    /**
     * Whether the page (`index`, `create`, `edit`) has its route in the panel (`panel()` when none is given; Hata
     * registers them once every provider has booted). False in a panel the resource does not appear in, and for a
     * resource that appears in none.
     */
    public function hasPage(string $page, ?Panel $panel = null): bool
    {
        $panels = app(Resources::class)->panelsOf($this);

        if (($this->getPages()[$page] ?? null) === false) {
            return false;
        }

        if ($panels === [] || ($panel !== null && ! in_array($panel->getId(), $panels, true))) {
            return false;
        }

        return Route::has($this->routeName($page, $panel));
    }

    /**
     * The address of one of the resource's pages (Filament's name): `getUrl()`, `getUrl('create')`,
     * `getUrl('edit', ['record' => $record])`; other parameters go into the query string. A page the resource
     * replaces (`getPages()`) is at the same address. In the panel `$panel`, else `panel()`: the current panel when the
     * resource appears in it, else the first panel it appears in; built through `Panel::route()`. A resource in a
     * cluster is at `<panel path>/<cluster key>/<slug>` (`…/create`, `…/{record}/edit`).
     *
     * @param  array<string, mixed>  $parameters
     */
    public function getUrl(string $name = 'index', array $parameters = [], ?Panel $panel = null): string
    {
        $record = $parameters['record'] ?? null;

        if ($record instanceof Model) {
            $parameters['record'] = $record->getKey();
        }

        $cluster = $this->clusterInstance();

        if ($cluster !== null) {
            return ($panel ?? $this->panel())->route("{$cluster->key()}.{$this->slug()}.{$name}", $parameters);
        }

        return match ($this->kind()) {
            ResourceKind::Core => app(Panels::class)->admin()->route("{$this->key()}.{$name}", $parameters),
            ResourceKind::Content => app(Panels::class)->admin()->route("content.{$name}", ['resource' => $this->key(), ...$parameters]),
            ResourceKind::Site => ($panel ?? $this->panel())->route("resources.{$name}", ['resource' => $this->key(), ...$parameters]),
        };
    }

    /**
     * The cluster the resource is a tab of (Filament's name): its class (`Hata\Pages\Cluster`), or null (the default).
     * Its pages are then at `<panel path>/<cluster key>/<slug>` (list), `…/create` and `…/{record}/edit`, named
     * `<panel id>.<cluster key>.<slug>.index|create|edit`, instead of its kind's routes; its menu item is the cluster's
     * entry, and its list and forms show the cluster's tab bar. A core resource cannot join one, nor can a cluster with
     * a path of its own hold one.
     *
     * @return class-string<Cluster>|null
     */
    public function cluster(): ?string
    {
        return null;
    }

    /**
     * The resource's segment in its cluster (Filament's name): lowercase letters, digits and hyphens, unique among the
     * cluster's pages and resources. Its `key()` by default.
     */
    public function slug(): string
    {
        return $this->key();
    }

    /**
     * The cluster the registry made for `cluster()` (one instance per class, shared with the cluster's pages), or null
     * outside a cluster or before the resource registered. In memory.
     */
    final public function clusterInstance(): ?Cluster
    {
        $class = $this->cluster();

        return $class === null ? null : app(Pages::class)->clusterInstance($class);
    }

    /**
     * Whether the menu entry of the resource's cluster is current on the request beyond the resource's own pages (on
     * those it always is): for pages a route name cannot tell apart, such as a group's members' forms at their own
     * addresses (the Blocks entry on the forms of block types). False by default. Asked while the menu is drawn, on
     * every page its panel serves that none of the cluster's routes match, so it must not query.
     */
    public function activatesClusterMenu(Request $request): bool
    {
        return false;
    }

    /**
     * The resource's key in addresses, permissions and translations: the kebab plural of the class name without
     * `Resource` (`QuoteRequestResource` → `quote-requests`, `EquipmentResource` → `equipment`).
     */
    public function key(): string
    {
        return Str::kebab(Str::pluralStudly(Str::beforeLast(class_basename(static::class), 'Resource')));
    }

    /**
     * The key of one of the resource's lines: `hata_resources.<key>.<line>` in the site's lang files, or the package's
     * `<namespace>resources.<key>.<line>` (`translationPrefix()`).
     */
    public function translationKey(string $line): string
    {
        return "{$this->translationGroup('resources')}.{$this->key()}.{$line}";
    }

    /**
     * The site's `hata_resources.<key>.label`: one record's name (Filament's `$modelLabel`).
     */
    public function modelLabel(): string
    {
        return (string) __($this->translationKey('label'));
    }

    /**
     * The site's `hata_resources.<key>.plural`: the menu item, the list's heading and title.
     */
    public function pluralModelLabel(): string
    {
        return (string) __($this->translationKey('plural'));
    }

    /**
     * The session key that remembers the language the list was last narrowed to (`<target>.locale`: empty for every
     * language); the list opens in it, and a new record's form too.
     */
    public function localeSessionKey(): string
    {
        return "{$this->target()}.locale";
    }

    /**
     * The fields an empty new translation takes from its source anyway (besides the shared ones), by name: none by
     * default; a content type carries its theme `template`.
     *
     * @return list<string>
     */
    public function carriedToTranslation(): array
    {
        return [];
    }

    /**
     * The label of a control that leads to the resource's create page where it is offered beside others (a group's
     * create control): "Add" (`hata::resources.list.create`) by default; a content type names its own.
     */
    public function createLabel(): string
    {
        return (string) __('hata::resources.list.create');
    }

    /**
     * The heading of the form of a new record: "New <label>".
     */
    public function newRecordHeading(): string
    {
        return (string) __('hata::resources.form.new', ['label' => $this->modelLabel()]);
    }

    /**
     * A Heroicon name for the menu item.
     */
    public function navigationIcon(): string
    {
        return 'table-cells';
    }

    /**
     * The key of the menu group the item sits in (`data` unless set).
     */
    public function navigationGroup(): string
    {
        return 'data';
    }

    /**
     * The item's order in its group (100 unless set).
     */
    public function navigationSort(): int
    {
        return 100;
    }

    /**
     * The key of the menu item the resource's item is nested under, if any.
     */
    public function navigationParentItem(): ?string
    {
        return null;
    }

    /**
     * The fields of the form, each named by the model's attribute it edits, grouped in `Section`s and `Tabs` where
     * wanted.
     *
     * @return list<Field|Container>
     */
    abstract public function form(): array;

    /**
     * The columns of the list; with `contentGrid()`, arranged in the card by layout components (`Stack`, `Split`).
     *
     * @return list<Column|Component>
     */
    abstract public function table(): array;

    /**
     * The columns of `table()`, those inside layout components too, in their order.
     *
     * @return list<Column>
     */
    final public function tableColumns(): array
    {
        return Component::flatten($this->table());
    }

    /**
     * The list as a card grid (Filament's `contentGrid()`): columns per breakpoint (`['md' => 2, 'xl' => 3]`; `sm`,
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
     * The filters of the list.
     *
     * @return list<Filter>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * The actions on one record of the list (Filament's `recordActions()`), as an override map over Hata's built-ins
     * (`ResourceListActions::record()`: `edit`, `view`, `viewOnSite`, `publish`, `unpublish`, `delete`, `restore`,
     * `forceDelete`): `'delete' => false` drops one, `'delete' => fn (Action $action) => $action->modalHeading(…)`
     * changes it, an unkeyed `Action::make('archive')->…` adds one after them (in the "⋮" menu unless drawn inline,
     * `button()`, `link()`, `iconButton()`, or grouped, `ActionGroup`). Labelled by the site's
     * `hata_resources.<key>.actions.<name>` unless they set one. Built for each request on the resource; a module's
     * `Hata::recordActions('resources.<key>')` applies after them (`ActionList::compile()`).
     *
     * @return array<array-key, mixed>
     */
    public function recordActions(): array
    {
        return [];
    }

    /**
     * The actions of the list's selection bar (`BulkAction` only), an override map over Hata's built-ins
     * (`ResourceListActions::bulk()`: `delete`, `publish`, `unpublish`, `restore`, `forceDelete`), as
     * `recordActions()`; a module's `Hata::bulkActions('resources.<key>')`.
     *
     * @return array<array-key, mixed>
     */
    public function bulkActions(): array
    {
        return [];
    }

    /**
     * The column that keeps the records' order by hand (Filament's name), or null for none: "Order" beside the list's
     * search then opens the whole list of one language to be dragged (`ReorderRecords`), for a user who may edit. An
     * integer column of the model; sort by it too (`defaultSort()`, ascending). A new record's number is the
     * site's to give. Not for a tree (`treeRelation()`), whose list has an order of its own, nor a group.
     */
    public function reorderable(): ?string
    {
        return null;
    }

    /**
     * The actions beside the list's search and filters, an override map over Hata's built-ins `emptyTrash` (the Trash
     * tab's) and `reorder` (`reorderable()`), as `recordActions()`; a module's `Hata::toolbarActions('resources.<key>')`.
     *
     * @return array<array-key, mixed>
     */
    public function toolbarActions(): array
    {
        return [];
    }

    /**
     * The actions in the title row of one of the resource's pages (`index`, `create`, `edit`), an override map over
     * Hata's built-ins as `recordActions()`: on `index` `create` (a button to the create page, for a user who may
     * create; a group's list keeps its own members' control); on `edit` `viewOnSite`, `delete`, and for a record in
     * the trash `restore` and `forceDelete`. A module's `Hata::headerActions('resources.<key>', page: …)` applies after
     * them.
     *
     * @return array<array-key, mixed>
     */
    public function getHeaderActions(string $page): array
    {
        return [];
    }

    /**
     * The actions under the record form, beside Save (Filament's `getFormActions()`): an override map over Hata's
     * `save` (the form's submit) and `cancel` (back to the list, or to the parent's page): `'cancel' => false` drops
     * one, a closure changes it, an unkeyed `Action::make('saveAndPreview')` adds one (run on the page's record). A
     * module's `Hata::formActions('resources.<key>')`.
     *
     * @return array<array-key, mixed>
     */
    public function getFormActions(): array
    {
        return [];
    }

    /**
     * The list's tabs (Filament's `getTabs()`), an override map over the built-in ones, keyed by tab key: `false`
     * drops a built-in tab, a `Closure(Tab): ?Tab` changes it, a `Tab` adds one (after the built-in ones, before the
     * trash) or replaces the tab of its key. The built-in tabs are All, Published, Drafts and Scheduled of a
     * publishing resource and Trash of one with a trash; `$automaticTabs = false` drops them all, so the map is the
     * whole list. A list with one tab draws no tab bar. A module changes them with `Hata::tabs('<target>')`.
     *
     *     return [
     *         'scheduled' => false,
     *         'published' => fn (Tab $tab) => $tab->icon('check-circle'),
     *         'vip' => Tab::make('hata_resources.clients.tabs.vip')->modifyQueryUsing(fn (Builder $query) => $query->where('vip', true))->badge(),
     *     ];
     *
     * @return array<string, false|Closure(Tab): (Tab|null|void)|Tab>
     */
    public function getTabs(): array
    {
        return [];
    }

    /**
     * The key of the tab the list opens on (Filament's name); null (or a key the list lacks) opens the first. The
     * default tab is left out of the address.
     */
    public function getDefaultActiveTab(): ?string
    {
        return null;
    }

    /**
     * Whether the built-in tabs are there for `getTabs()` to change (`$automaticTabs`).
     */
    final public function hasAutomaticTabs(): bool
    {
        return static::$automaticTabs;
    }

    /**
     * The relation managers drawn as tabs under the record on its edit page (Filament's `getRelations()`), in tab order:
     * a manager's class (`Hata\Resources\RelationManagers\RelationManager`) or a `RelationGroup` of several in one tab.
     * Checked when the resource is first used (the relation exists and is a kind a manager takes, a relationship once,
     * no own `form()` over translatable records); a module adds or removes managers with `Hata::relations('<key>')`.
     * None by default: an edit page without managers reads and draws nothing of them.
     *
     * @return list<class-string<RelationManager>|RelationGroup>
     */
    public function getRelations(): array
    {
        return [];
    }

    /**
     * Whether the form is the first of the tabs under the record (Filament's name), labelled `getContentTabLabel()`;
     * false (the default) draws the managers below the form.
     */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return false;
    }

    /**
     * Where the form's tab stands when the form shares the tabs with the managers (Filament's name): before them (the
     * default), or after them, and then the page opens on the first manager.
     */
    public function getContentTabPosition(): ContentTabPosition
    {
        return ContentTabPosition::Before;
    }

    /**
     * The label of the form's tab when the form shares the tabs with the managers (Filament's name): the record's
     * `modelLabel()`.
     */
    public function getContentTabLabel(): string
    {
        return $this->modelLabel();
    }

    /**
     * The heading of the list's empty state while the resource has no record yet (Filament's `emptyStateHeading()`):
     * a text or a translation key; null (the default) for Hata's "Nothing here yet". An empty tab, an empty trash and a
     * search or filter that finds nothing keep their own texts.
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
     * The empty state's icon, a Flux icon name (Filament's `emptyStateIcon()`); null (the default) for the resource's
     * `navigationIcon()`.
     */
    public function emptyStateIcon(): ?string
    {
        return null;
    }

    /**
     * The classes of a row of the list (Filament's `recordClasses()`): a `Closure(Model): string|array|null` (an array
     * as Blade's `@class` takes it), called per row with the resource as `$this`, so it reads only the record (and
     * what is eager-loaded); null (the default) adds none. A site's classes must exist in its own CSS.
     *
     * @return (Closure(Model): (string|array<array-key, mixed>|null))|null
     */
    public function recordClasses(): ?Closure
    {
        return null;
    }

    /**
     * The base query of every record the resource reaches (its list, its edit page, a related list): the model's query
     * by default; a resource adds scopes, conditions and eager loads with
     * `parent::getEloquentQuery()->where(...)`.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        return $this->newModel()->newQuery();
    }

    /**
     * The query of every record the engine reaches (the list, the edit page, a delete, a related list, a translation):
     * `getEloquentQuery()` narrowed by the current panel (`Panel::scopeRecordQuery()`). Outside the panels (the public
     * site, a job) it is `getEloquentQuery()` as it is.
     *
     * @return Builder<Model>
     */
    final public function recordQuery(): Builder
    {
        return $this->scopeToPanel($this->getEloquentQuery());
    }

    /**
     * The query narrowed by the current panel (`Panel::scopeRecordQuery()`) for the resource; as it is outside the
     * panels. For the engine's other record queries of the resource's pages: a relation's options.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    final public function scopeToPanel(Builder $query): Builder
    {
        return app(CurrentPanel::class)->get()?->scopeRecordQuery($query, $this) ?? $query;
    }

    /**
     * Narrows the queries that choose or check related rows for the record (a relation's options, `exists` and
     * `unique`). Untouched by default.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function scopeFor(Builder $query, ?Model $record): Builder
    {
        return $query;
    }

    /**
     * Orders the list by its default (`defaultSort()`) when no visible sortable column of that key gives the order
     * (a site's `table()` may leave it out): by the model's column of that name. A resource whose default key is no
     * column of its table (a content type's `date`) orders by real columns here instead.
     *
     * @param  Builder<*>  $query
     * @param  'asc'|'desc'  $direction
     */
    public function applyDefaultSort(Builder $query, string $direction): void
    {
        $query->orderBy($query->getModel()->qualifyColumn($this->defaultSort()[0]), $direction);
    }

    /**
     * The list's order while the user has chosen none: the model's key, newest first.
     *
     * @return array{string, 'asc'|'desc'}
     */
    public function defaultSort(): array
    {
        return [$this->newModel()->getKeyName(), 'desc'];
    }

    /**
     * The width of the resource's pages (its list, create and edit, replaced ones too): `'full'` or a size (`'3xl'`,
     * `'4xl'`, `'5xl'`, `'6xl'`, `'7xl'`, `'screen-2xl'`). Null takes the panel's (`hata.panel.max_content_width`),
     * else the page's own: a list full, a two-column form `7xl`, a one-column form `3xl`.
     */
    public function maxContentWidth(): ?string
    {
        return null;
    }

    /**
     * The alignment of the resource's pages (its list, create and edit, replaced ones too): `'left'` or `'center'`.
     * Null takes the panel's (`hata.panel.content_alignment`, left by default).
     */
    public function contentAlignment(): ?string
    {
        return null;
    }

    /**
     * The resolved width and alignment of one of the resource's pages, for `<x-hata::admin.content>`; `$natural` is
     * that page's own width (`full` for a list). In a cluster the cluster's width and alignment come before the panel's.
     */
    final public function contentWidth(string $natural = 'full'): ContentWidth
    {
        return ContentWidth::resolve($this->widthSection(), $this->maxContentWidth(), $this->contentAlignment(), $natural, "The resource [{$this->key()}]", $this->clusterInstance());
    }

    /**
     * The section the width toggle keeps its choice under: a core resource is one of Hata's own sections (`users`), a
     * content type `content.<key>`, a site's resource `resources.<key>`.
     */
    protected function widthSection(): string
    {
        return match ($this->kind()) {
            ResourceKind::Core => $this->key(),
            ResourceKind::Content => 'content.'.$this->key(),
            ResourceKind::Site => 'resources.'.$this->key(),
        };
    }

    public function perPage(): int
    {
        return 25;
    }

    /**
     * The widgets over the resource's list, under its header (Filament's name; Hata's list page is generic, so the
     * resource declares them): widget classes or entries (`WidgetEntry`), each told the list's active filters as
     * `tableFilters`. A module adds its own with `Hata::widgets('resources.<key>')`. None by default: no grid is drawn.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getHeaderWidgets(): array
    {
        return [];
    }

    /**
     * The widgets under the resource's list, as `getHeaderWidgets()`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getFooterWidgets(): array
    {
        return [];
    }

    /**
     * The columns of the header widgets' grid on the list, the create and the edit page: a number (from `lg`) or per breakpoint
     * (`sm`…`2xl`, 1 to 12).
     *
     * @return int|array<string, int>
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The columns of the footer widgets' grid on the list, the create and the edit page, as `getHeaderWidgetsColumns()`.
     *
     * @return int|array<string, int>
     */
    public function getFooterWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The widgets over a record's edit page, under its header (Hata's name: Filament has them on its own edit page
     * class), each given the record as `$record`. A module adds its own with `Hata::widgets('resources.<key>.record')`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getRecordHeaderWidgets(): array
    {
        return [];
    }

    /**
     * The widgets under a record's edit page, as `getRecordHeaderWidgets()`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getRecordFooterWidgets(): array
    {
        return [];
    }

    /**
     * The widgets over a resource's create page, under its header (Filament has them on its own create page class).
     * There is no record yet: a widget gets none. A module adds its own with `Hata::widgets('resources.<key>.create')`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getCreateHeaderWidgets(): array
    {
        return [];
    }

    /**
     * The widgets under a resource's create page, as `getCreateHeaderWidgets()`.
     *
     * @return list<class-string<Widget>|WidgetEntry>
     */
    public function getCreateFooterWidgets(): array
    {
        return [];
    }

    /**
     * What names a record in headers, confirmations and toasts: the value of the form's first `TextInput` that is
     * not `numeric()` (in a section too), else `#<key>`.
     */
    public function getRecordTitle(Model $record): string
    {
        $attribute = $this->recordTitleAttribute();
        $value = $attribute !== null ? $record->getAttribute($attribute) : null;

        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : '#'.$record->getKey();
    }

    /**
     * The column that holds a record's title (Filament's `$recordTitleAttribute`): the form's first `TextInput` that is
     * not `numeric()` (in a section too), else null. What `getRecordTitle()` reads, what the translation chips and
     * the language card load of a record's translations, and what the translation picker searches without a search
     * index.
     */
    public function recordTitleAttribute(): ?string
    {
        foreach (ResourceForm::for($this)->fields() as $field) {
            if ($field instanceof TextInput && ! $field->isNumeric) {
                return $field->name;
            }
        }

        return null;
    }

    /**
     * Called before the form page fills its form (Filament's name): on mount, a new record's form too (null), and on
     * the refill after a save.
     */
    public function beforeFill(?Model $record): void {}

    /**
     * The saved record's stored values of the form's value fields (`field => stored value`, as the form reads them:
     * a relationship list's keys too) before they become the form's state, on mount and on the refill after a save
     * (Filament's name). Keys no field declares are dropped; a field's key left out comes up empty.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mutateFormDataBeforeFill(array $data, Model $record): array
    {
        return $data;
    }

    /**
     * Called once the form page filled its form (Filament's name), with its state (a new record's: defaults, a
     * translation's copied values); what it returns is the form's state. A relation manager's dialog calls it too.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function afterFill(array $state, ?Model $record): array
    {
        return $state;
    }

    /**
     * Called before the server validates a save (null record: a create), with the form data as sent, outside the
     * save's transaction. A `ValidationException` thrown here stops the save, shown as the form's errors.
     *
     * @param  array<string, mixed>  $data
     */
    public function beforeValidate(?Model $record, array $data): void {}

    /**
     * Called once a save is validated, with the validated form values, outside the save's transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function afterValidate(?Model $record, array $data): void {}

    /**
     * The stored values a new record is created with (`column => value`, after the fields' dehydration, the
     * publication and the disabled fields' defaults), inside the save's transaction, before anything is written; a
     * key it adds is written too (`$data['user_id'] = auth()->id()`), where the request can add none.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mutateFormDataBeforeCreate(array $data): array
    {
        return $data;
    }

    /**
     * As `mutateFormDataBeforeCreate()`, for a saved record's edit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mutateFormDataBeforeSave(array $data, Model $record): array
    {
        return $data;
    }

    /**
     * Called before a new record takes its values (still unsaved, its language and group set), inside the save's
     * transaction, with the validated form values. Anything thrown rolls the save back (a `ProtectedActionException`
     * or a `ValidationException` shows on the form).
     *
     * @param  array<string, mixed>  $data
     */
    public function beforeCreate(Model $record, array $data): void {}

    /**
     * Called before a saved record takes its new values (its attributes still the stored ones), inside the save's
     * transaction, with the validated form values.
     *
     * @param  array<string, mixed>  $data
     */
    public function beforeSave(Model $record, array $data): void {}

    /**
     * Called after a new record is stored with its related rows, relationships, media usages and form cards, inside
     * the save's transaction, with the validated form values.
     *
     * @param  array<string, mixed>  $data
     */
    public function afterCreate(Model $record, array $data): void {}

    /**
     * As `afterCreate()`, for a saved record's edit.
     *
     * @param  array<string, mixed>  $data
     */
    public function afterSave(Model $record, array $data): void {}

    /**
     * Called before the record is deleted or moved to the trash, inside the delete's transaction.
     */
    public function beforeDelete(Model $record): void {}

    /**
     * Called after the record is deleted or moved to the trash (with the records below it on a tree), inside the
     * delete's transaction.
     */
    public function afterDelete(Model $record): void {}

    /**
     * Called once a save's or a delete's transaction committed (`create`, `edit` or `delete`), through the record's
     * connection's `afterCommit()`: inside an outer transaction it waits for that one, and a rollback never calls it.
     * The place for what must not run on data that may still be rolled back (a mail, a queued job, a cache).
     */
    public function afterCommit(Model $record, string $operation): void {}

    /**
     * Called before records in the trash are deleted for good (`ForceDeleteRecord`, the list's "Empty the trash",
     * the prune), inside that transaction, with their keys; the closure it returns, if any, runs once they are gone,
     * still inside it. The purge runs no model event, so what a record leaves behind goes here: a content type clears
     * the home page setting and removes the groups of translations left empty. Nothing by default.
     *
     * The keys are final: the purge has locked their rows (a tree's rows below them too), so on MySQL and PostgreSQL
     * every one of them goes. SQLite has no row locks: there a row another request restored meanwhile stays, so what
     * the hook removes must check that it is left behind (a content type removes only groups with no record left).
     *
     * @param  list<int|string>  $keys
     * @return (Closure(): void)|null
     */
    public function purging(array $keys): ?Closure
    {
        return null;
    }

    /**
     * Where the resource's list sends a user who opens it, or null (the default) to show it: a block type's records
     * are listed on the Blocks page. `$query` holds the view of the list's address (`tab`, `q`, `locale`, `sort`, `dir`).
     *
     * @param  array<string, string>  $query
     */
    public function getListRedirectUrl(array $query = []): ?string
    {
        return null;
    }

    /**
     * Why the user may not delete the record although Delete is offered (`can('delete')`), as a text to show, or null
     * (the default) when nothing stands in the way. With a reason, the delete dialog (the list's row Delete and the
     * edit page's) shows it with no confirm button, and `DeleteRecord` refuses with it (`ProtectedActionException`):
     * a role still assigned to users. Asked when the dialog opens and on the delete, never per row, so it may query
     * (once).
     */
    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        return null;
    }

    /**
     * Why the records under a record of a tree (`treeRelation()`) may not go to the trash with it, as a text to show,
     * or null (the default): the home page under a page. `$keys` are the live records below it; asked only when there
     * are some, by `DeleteRecord` (which then refuses the whole delete) and by the delete dialogs.
     *
     * @param  list<int|string>  $keys
     */
    public function subtreeDenial(array $keys, HataUser $user): ?string
    {
        return null;
    }

    /**
     * The columns the resource's list selects for its rows, or null (the default) for every column. A model with
     * heavy columns no list cell reads (a body, a search index) names the ones its columns, actions and links need;
     * the key is always added, and a column's own `with` may add more (`addSelect`, `withCount`). The tab counts and
     * the actions read their records through their own queries.
     *
     * @return list<string>|null
     */
    public function getTableSelect(): ?array
    {
        return null;
    }

    /**
     * Whether the resource only shows its records: no Add, no Delete, no bulk actions, its form opens for viewing
     * only, and every write is refused whatever the user's permissions (`allows()`). Only `<key>.view` is
     * registered for it.
     */
    public function readOnly(): bool
    {
        return false;
    }

    /**
     * The line over a form that opens for viewing only (a read-only resource's, or a viewer's), or null for none. A
     * read-only resource whose records are changed by actions of its own says so here, or says nothing.
     */
    public function getReadOnlyNotice(): ?string
    {
        return (string) __('hata::resources.form.read_only');
    }

    /**
     * @return class-string<Exporter>|null
     */
    public function getExporter(): ?string
    {
        return static::$exporter;
    }

    /**
     * Whether the user may take the action (`view`, `create`, `edit`, `delete`), on the record when one is given.
     * By default the permission `<key>.<action>`. A site may narrow it; Hata asks `allows()`, which also holds a
     * read-only resource to `view`.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return Gate::forUser($user)->allows($this->permission($action));
    }

    /**
     * What Hata asks before it shows or takes an action: nothing but `view` and `export` on a read-only resource (even for a
     * super-admin, who passes every Gate check), else the resource's `can()`.
     */
    final public function allows(string $action, HataUser $user, ?Model $record = null): bool
    {
        if ($this->readOnly() && ! in_array($action, ['view', 'export'], true)) {
            return false;
        }

        return $this->can($action, $user, $record);
    }

    /**
     * Who may press "Send again" on a record's deliveries (`DeliveriesRelationManager`): this permission, together with
     * seeing the record, on a read-only resource too. Null, the default: whoever may edit the record.
     */
    public function sendAgainPermission(): ?string
    {
        return null;
    }

    /**
     * The resource that owns the record's rules (its permissions, title, edit page and hooks): the resource itself; a
     * group's (`ResourceGroup`) is the record's member. The engine asks it wherever it holds a resource and a record
     * before acting (the list's row entries, the resource actions). A method call, no query.
     *
     * @throws AuthorizationException when no resource owns the record (a group without the record's member)
     */
    public function recordResource(Model $record): Resource
    {
        return $this;
    }

    /**
     * Whether this is a group of resources (`ResourceGroup`), which owns nothing: the consumers that walk the
     * resources to act on data or to register something (the prune, the reindex, the permissions, the menu) skip it.
     */
    final public function isGroup(): bool
    {
        return $this instanceof ResourceGroup;
    }

    /**
     * Livewire component names that replace Hata's pages of the resource; `false` for `create` or `edit` leaves that
     * page out, for a resource whose records are made and changed in its list's actions (Filament's simple resource).
     *
     * @return array{index?: string, create?: string|false, edit?: string|false}
     */
    public function getPages(): array
    {
        return [];
    }

    /**
     * How the records are addressed on the public site, or null (no public pages, the default). The model then uses
     * `HasPublicAddress` and its table `$table->sluggable()`.
     */
    public function publicAddress(): ?PublicAddress
    {
        return null;
    }

    /**
     * Where the form draws the record's address (the path in front of the slug, the slug, the saved record's full
     * address), on a resource whose records have one: `'title'` (the default), a full-width field in the main column
     * right under the title field (`recordTitleAttribute()`; in a card of its own at the top of the main column when
     * the form has no title there), `'aside'`, the Address card in the side column after the Publication and
     * language cards, or `'modal'`, the same card in a flyout opened from a header button before Save (the button
     * shows the slug; on a phone an item of the header's "⋮"), or `'menu'`, the same flyout opened from an item of the
     * header's "⋮" on every width.
     *
     * @return 'title'|'aside'|'modal'|'menu'
     */
    public function addressPlacement(): string
    {
        return 'title';
    }

    /**
     * Where the form draws the Publication card, on a resource whose form publishes (`publishesInForm()`): `'aside'`
     * (the default), first in the side column, or `'modal'`, in a flyout opened from a header button before Save (the
     * button shows the state, and the header's Draft/Scheduled badge is left out; on a phone an item of the header's
     * "⋮"), or `'menu'`, the same flyout opened from an item of the header's "⋮" on every width. The flyout is part of
     * the record form: the form's Save saves it, "Done" only closes it.
     *
     * @return 'aside'|'modal'|'menu'
     */
    public function publicationPlacement(): string
    {
        return 'aside';
    }

    /**
     * Where the form draws the language card, on a translatable resource of a multilingual site: `'aside'` (the
     * default), in the side column, or `'modal'`, in a flyout opened from a header button before Save (the button
     * shows the record's language; the header's translation chips stay; on a phone an item of the header's "⋮"), or
     * `'menu'`, the same flyout opened from an item of the header's "⋮" on every width. The flyout is part of the
     * record form: the form's Save saves it, "Done" only closes it.
     *
     * @return 'aside'|'modal'|'menu'
     */
    public function languagePlacement(): string
    {
        return 'aside';
    }

    /**
     * Narrows a query of the model's table to this resource's records, for a resource that shares its table with
     * other public resources (content's types over `entries`: `where('type', …)`). The address engine groups the
     * resources of one table into one query and joins their scopes with `or`, so several resources on one table cost
     * one query. Nothing by default: the whole table is the resource's. Must agree with `ownsRecord()`.
     *
     * @param  Builder<Model>  $query
     */
    public function addressScope(Builder $query): void {}

    /**
     * Whether the record of the model is this resource's, for a model several public resources share (the address
     * hooks and the public lookup find a record's resource with it, in memory: no query). True by default. Must agree
     * with `addressScope()`.
     */
    public function ownsRecord(Model $record): bool
    {
        return true;
    }

    /**
     * The columns of the table's unique index of a path, which a duplicate-path refusal maps to the `slug` field:
     * `(locale, path)` for a translatable resource, else `(path)` (`$table->sluggable()`); a shared table's own
     * (content's `(type, locale, path)`).
     *
     * @return list<string>
     */
    public function pathIndex(): array
    {
        return $this->isTranslatable() ? ['locale', 'path'] : ['path'];
    }

    /**
     * Whether the bare base lists the records (`/<base>`); false answers 404 there and leaves the list out of the
     * sitemap (a taxonomy's terms are its lists). A resource at the root has no list in that language whatever this
     * says: the bare root is the home page.
     */
    public function hasPublicList(): bool
    {
        return true;
    }

    /**
     * The address of the public list at the resource's own base in a language; null without public pages, a base there
     * or a list, and for a resource whose base is another's (`under()`). In memory.
     */
    public function listUrl(string $locale): ?string
    {
        return $this->hasPublicPages() && app(Resources::class)->baseOwner($this) === $this
            ? app(ResourcePage::class)->listUrl($this, $locale)
            : null;
    }

    /**
     * Whether the resource has public pages: it registered with an address (`Resources::address()`).
     */
    final public function hasPublicPages(): bool
    {
        return $this->registeredAddress() !== null;
    }

    /**
     * The base query of everything public: the router, the lists, the sitemap and `resource_records()` start from it.
     * The model's query, published only when it publishes, without trashed records. Not `getEloquentQuery()`, which
     * may depend on the signed-in user: the public lookup runs before the session.
     *
     * @return Builder<Model>
     */
    public function getPublicEloquentQuery(): Builder
    {
        $query = $this->newModel()->newQuery();

        return $this->publishes() ? $query->scopes(['public']) : $query;
    }

    /**
     * What the bare base lists: the public records, the roots of a tree. Reads the registered address
     * (`Resources::address()`), so it applies to a registered resource only: an unregistered one gets every public
     * record.
     *
     * @return Builder<Model>
     */
    public function getPublicListQuery(): Builder
    {
        $query = $this->getPublicEloquentQuery();
        $tree = $this->registeredAddress()?->treeRelation();

        return $tree === null ? $query : $query->whereNull($this->belongsTo($tree)->getQualifiedForeignKeyName());
    }

    /**
     * The children in the tree shown on a record's page; none when the resource is no tree. Reads the registered
     * address (`Resources::address()`), so it applies to a registered resource only: an unregistered one gets none.
     *
     * @return Builder<Model>
     */
    public function getPublicChildrenQuery(Model $record): Builder
    {
        $query = $this->getPublicEloquentQuery();
        $tree = $this->registeredAddress()?->treeRelation();

        return $tree === null ? $query->whereKey([]) : $query->whereBelongsTo($record, $tree);
    }

    /**
     * The records of the resource filed under this one (the first registered `under()` it), filed directly under
     * the record, shown on its page a page at a time; null shows none.
     *
     * @return Builder<Model>|null
     */
    public function getPublicRecordsQuery(Model $record): ?Builder
    {
        $resources = app(Resources::class);

        foreach ($resources->publicResources() as $child) {
            $address = $resources->address($child);

            if ($address?->parentResource() === static::class && $address->parentRelation() !== null) {
                return $child->getPublicEloquentQuery()->whereBelongsTo($record, $address->parentRelation());
            }
        }

        return null;
    }

    /**
     * Narrows and orders the records of `getPublicRecordsQuery()` on the record's own page, by what the visitor asks for in
     * the address (a filter, a sort): an order given here goes before the records' own. `resource_records(under:)`, which
     * asks for the same records elsewhere, is not narrowed.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function filterPublicRecords(Builder $query, Model $record): Builder
    {
        return $query;
    }

    /**
     * The page size of the public lists (the bare base's and a record's records).
     */
    public function publicPerPage(): int
    {
        return 24;
    }

    /**
     * The view of the record's page, chained before Hata's; null for the default chain.
     */
    public function template(Model $record): ?string
    {
        return null;
    }

    /**
     * The view of the bare base's list, chained before Hata's; null for the default chain.
     */
    public function listTemplate(): ?string
    {
        return null;
    }

    /**
     * The whole name of the view that draws the record's page when the theme has none (`shop::site.product`), or null
     * for `hata::site.resource`: how a package brings a look of its own that a theme still replaces. It also draws the
     * page when the theme's view throws.
     */
    public function publicView(Model $record): ?string
    {
        return null;
    }

    /**
     * What visitors read as the name of the list at the bare base: its heading and title, the first step of every
     * record's trail and a menu link without a label. By default the admin's name of the records.
     */
    public function publicListLabel(): string
    {
        return $this->pluralModelLabel();
    }

    /**
     * As `publicView()`, for the bare base's list; null for `hata::site.resource-list`.
     */
    public function publicListView(): ?string
    {
        return null;
    }

    /**
     * The records above this one, root first, as the trail, its structured data and the view's `ancestors` name them.
     * `$ancestors` are those its address shows; a resource whose tree is not in the address (flat addresses over
     * nested categories) adds the rest here. Called once per record page, so a query here is one more per page. Give
     * public records of a resource with public pages only: each is linked.
     *
     * @param  Collection<int, Model>  $ancestors
     * @return Collection<int, Model>
     */
    public function getPublicAncestors(Model $record, Collection $ancestors): Collection
    {
        return $ancestors;
    }

    /**
     * Extra variables for the record's view, merged over Hata's (whose names they cannot replace).
     *
     * @return array<string, mixed>
     */
    public function publicViewData(Model $record): array
    {
        return [];
    }

    /**
     * Extra variables for the list's view.
     *
     * @return array<string, mixed>
     */
    public function publicListViewData(): array
    {
        return [];
    }

    /**
     * Changes the head of the record's page after Hata filled it.
     */
    public function publicMeta(Model $record, PageMeta $meta): void {}

    /**
     * The slug of a record saved without one: the slug of its title in the record's language (`Slugs::from()`,
     * content's rule; the site's default language on a resource without translations).
     */
    public function slugFor(Model $record): string
    {
        $locale = $this->isTranslatable() ? $record->getAttribute('locale') : null;

        return Slugs::from($this->getRecordTitle($record), is_string($locale) && $locale !== '' ? $locale : null);
    }

    /**
     * Whether the public records are listed in `sitemap.xml`.
     */
    public function inSitemap(): bool
    {
        return true;
    }

    /**
     * Invokable controllers (or full-page Livewire components) that replace a public page whole: `show` (a record's)
     * and `list` (the bare base's). Hata still does the lookup, the 404s, the preview gate and the redirects.
     *
     * @return array{show?: class-string, list?: class-string}
     */
    public function getPublicPages(): array
    {
        return [];
    }

    /**
     * The address "View on site" opens for the record in the admin (the edit page's header and the list's "⋮" menu)
     * and a menu's link to the record leads to (`MenuResolver`, with the visitor's `$locale`), or null for none: then
     * neither shows, and nothing is asked. By default the record's public address (`Resources::urlOf()`, in its own
     * language when the resource is translatable, else in `$locale`, the default one when none is given) when the
     * resource has public pages, else null. A site whose record pages come from its own route returns that:
     * `return route('equipment.show', $record);`. Hata cannot tell whether such a page is public, so it offers "View
     * on site" whenever an address is returned (return null for a record that has no page). Called once per row of
     * the list: it must not query.
     */
    public function getPublicUrl(Model $record, ?string $locale = null): ?string
    {
        $resources = app(Resources::class);

        if ($resources->address($this) === null) {
            return null;
        }

        return $resources->urlOf($this, $record, $locale ?? app(ContentLocales::class)->defaultCode());
    }

    /**
     * The address the registry checked and kept for the resource (`Resources::address()`), never built again.
     */
    private function registeredAddress(): ?PublicAddress
    {
        return app(Resources::class)->address($this);
    }

    /**
     * The model's `BelongsTo` relation, built on a new model: no query.
     *
     * @return BelongsTo<Model, Model>
     */
    private function belongsTo(string $relation): BelongsTo
    {
        /** @var BelongsTo<Model, Model> */
        return $this->newModel()->{$relation}();
    }

    /**
     * Whether the model has a record per content language (the `Translatable` trait).
     */
    final public function isTranslatable(): bool
    {
        return $this->modelUses(Translatable::class);
    }

    /**
     * Whether the model's records are drafts, scheduled or published (the `Publishable` trait).
     */
    final public function publishes(): bool
    {
        return $this->modelUses(Publishable::class);
    }

    /**
     * Whether the form shows the Publication card (the status and date, `SaveRecord`'s `$publication`): by default
     * whenever the model publishes. A content type without the `publication` part says no (its records are saved
     * published).
     */
    public function publishesInForm(): bool
    {
        return $this->publishes();
    }

    /**
     * Whether the model has an author (the `HasAuthor` trait) that the Publication card chooses: by default whenever
     * it has one and the form publishes. A content type without the `author` part says no.
     */
    public function authoredInForm(): bool
    {
        return $this->publishesInForm() && $this->modelUses(HasAuthor::class);
    }

    /**
     * Whether a deleted record goes to the trash (Laravel's `SoftDeletes` trait). Never for a core resource:
     * its model is the host's (a site's user model may soft-delete), and Hata keeps no trash of it, so no Trash tab,
     * Empty trash, delete for good or prune touches the host's soft-deleted rows; a delete is the model's own
     * `delete()`, soft or not.
     */
    final public function trashes(): bool
    {
        return $this->kind() !== ResourceKind::Core && $this->modelUses(SoftDeletes::class);
    }

    /**
     * The `shared()` fields whose value `$other` would change if it were linked to `$record` (it takes the group's),
     * keyed by the field's label: `from` is `$other`'s value, `to` the group's, each as the field stores it (the link
     * dialog shows them as a person reads them, `SharedDifferences::forDialog()`). No query.
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function sharedDifferences(Model $record, Model $other): array
    {
        $differences = [];

        foreach (SharedDifferences::of($this, $record, $other) as $difference) {
            $differences[$difference['label']] = ['from' => $difference['from'], 'to' => $difference['to']];
        }

        return $differences;
    }

    private function modelUses(string $trait): bool
    {
        $this->modelTraits ??= class_uses_recursive(static::getModel());

        return isset($this->modelTraits[$trait]);
    }

    public function permission(string $action): string
    {
        return "{$this->key()}.{$action}";
    }

    public function newModel(): Model
    {
        $model = static::getModel();

        return new $model;
    }

    /**
     * The target of the resource's list columns, filters, actions and form cards in the admin registries: its own,
     * the most specific of `targets()`.
     */
    public function target(): string
    {
        return 'resources.'.$this->key();
    }

    /**
     * Every target the resource's list, form and registries answer to, its own (`target()`) first: `resources.<key>`
     * and `resources.*` by default.
     *
     * @return list<string>
     */
    public function targets(): array
    {
        return [$this->target(), 'resources.*'];
    }

    /**
     * Whether the resource's pages are open: false hides its menu item and answers 404 on its pages and actions (a
     * content type switched off in Site settings). True by default; read in memory, never a query.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * The content type the resource is, or null (a site's or a core resource): what the form's `FormContext::$type`
     * carries, so a card can tell an entry form from another without an `instanceof` of the engine.
     */
    public function contentType(): ?ContentType
    {
        return null;
    }

    /**
     * Whether a record of a translatable resource may leave its group of translations or join another: the language
     * card's Unlink, Choose (linking an existing record) and moving a saved record to another language. True by
     * default; false hides them and `UnlinkTranslation`, `LinkTranslation` and `SaveRecord`'s language move refuse
     * them (the home page's type: its records are one group, one per language). In memory.
     */
    public function allowsTranslationRegrouping(): bool
    {
        return true;
    }

    /**
     * Whether the form's built-in side cards (Publication, Language and translations, an `aside` Address) fold under
     * their headings, each kept folded or open in the browser (`hata.collapsed.<target>.<card>`): true by default, the
     * language card starting folded and the others open; false draws them as plain cards.
     */
    public function collapsibleSideCards(): bool
    {
        return true;
    }

    /**
     * The back link's label of the record form's header: the list's (`pluralModelLabel()`) by default. A block type
     * names the Blocks list, which every block type shares; null leaves the link out (the home page, which has no list).
     */
    public function formBackLabel(): ?string
    {
        return $this->pluralModelLabel();
    }

    /**
     * Whether the record form's header names the resource with a badge (its icon and `modelLabel()`): off by default;
     * a block type shows it, its list holding every block type.
     */
    public function showsFormBadge(): bool
    {
        return false;
    }

    /**
     * Whether everyone may see the saved record on the site, for "View on site" and the Address card: the public
     * lookup's rule, the `resources` public source's (`Hata::publicSources()`, ResourceSource::isPublic(); one query,
     * by the key, only for a resource that narrows its public query), not public when a site removed the source. A
     * content type uses its own lookup's (published, dated, live, of a switched-on type).
     */
    public function isRecordPublic(Model $record): bool
    {
        $source = Hata::publicSources()->find(ResourceSource::KEY);

        return $source instanceof ResourceSource && $source->isPublic($this, $record);
    }

    /**
     * The relation that files the records in a tree (a `BelongsTo` to the same model), or null for a flat resource:
     * by default the `nestedIn()` relation of the registered public address.
     */
    public function treeRelation(): ?string
    {
        return $this->registeredAddress()?->treeRelation();
    }
}
