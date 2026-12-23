<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\BuiltInActions\ResourceListActions;
use Hata\Content\BlocksResource;
use Hata\Content\Types\HomeType;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Pages\Pages;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Rules\PublicSlug;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\Resources\TranslationGroup;
use Hata\Tables\Columns\Layout\Component as LayoutComponent;
use Hata\Tables\Columns\Layout\Stack;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\ContentGrid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Livewire\Component;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The site's resources (its own models with an admin list and form), registered from `config/hata.php` →
 * `resources` by `ResourcesServiceProvider`, or by a module.
 */
class Resources
{
    /**
     * The permission actions every resource gets under its key.
     */
    public const array ACTIONS = ['view', 'create', 'edit', 'delete'];

    /**
     * The pages of a resource that `Resource::getPages()` may replace with a Livewire component.
     */
    public const array PAGES = ['index', 'create', 'edit'];

    /**
     * The public pages a resource may replace with an invokable controller or a Livewire component
     * (`Resource::getPublicPages()`).
     */
    public const array PUBLIC_PAGES = ['show', 'list'];

    /**
     * The columns of `$table->sluggable()`, which Hata fills: a public resource's form may not declare them.
     */
    public const array ADDRESS_COLUMNS = ['slug', 'path'];

    /**
     * @var array<string, \Hata\Resources\Resource>
     */
    private array $resources = [];

    /**
     * The keys of the resources whose relation managers have been checked (`find()`).
     *
     * @var array<string, true>
     */
    private array $checked = [];

    /**
     * The addresses of the resources with public pages, by key, in the order they registered (a parent before the
     * resources under it).
     *
     * @var array<string, PublicAddress>
     */
    private array $addresses = [];

    /**
     * The key of the resource whose base each public resource's addresses sit at (its own, or the top of its
     * `under()` chain), by key.
     *
     * @var array<string, string>
     */
    private array $baseOwners = [];

    /**
     * The public resources of each model class, in the order they registered: one, or several that share the model
     * and tell their records apart (`Resource::ownsRecord()`).
     *
     * @var array<class-string<Model>, list<\Hata\Resources\Resource>>
     */
    private array $publicByModel = [];

    /**
     * The resources whose addresses sit at the root in each language (`atRoot()`), by locale, built on first ask.
     *
     * @var array<string, list<\Hata\Resources\Resource>>
     */
    private array $rootOwners = [];

    /**
     * The card layouts of the resources whose `table()` arranges its columns with layout components, by key.
     *
     * @var array<string, Stack>
     */
    private array $layouts = [];

    /**
     * The panels each resource appears in, by key, in the order it was registered in them.
     *
     * @var array<string, list<string>>
     */
    private array $panels = [];

    public function __construct(private readonly PermissionRegistry $permissions) {}

    /**
     * The card layout of a resource's list (`table()` with `Stack`/`Split`, kept when it registers), or null when its
     * cards draw the columns one per line.
     */
    public function layout(string $key): ?Stack
    {
        return $this->layouts[$key] ?? null;
    }

    /**
     * Adds the resource, registers its permissions under its key, labelled by the site's `hata_permissions` lines, and
     * its columns and filters into the list registries under its target (`resources.<key>`, orders 10, 20, …), so a
     * module's entries sit beside them whichever provider registers the resource (its actions are compiled by its list,
     * `ResourceListPage::listActions()`). Refuses a key that is not
     * lowercase letters, digits and hyphens, a model that is not an Eloquent model, a model without an
     * auto-incrementing integer key (the list actions and media usages hold integer ids), a key another resource or a
     * permission group (`users`, a content type) already has, a `searchable()` column or field on a model without the
     * `Searchable` trait, a related column (`maker.name`) marked `sortable()`, a field that links to content records
     * (`Link`, `MenuItems`, a repeater with a link in its rows), whose editors need a content record's form, a
     * `shared()` field on a model without the `Translatable` trait, holding rows or choosing a `Translatable` record
     * (`ensureMayShare()`), and a `HasManyRepeater` whose rows hold a kind other than the scalar ones
     * (`HasManyRepeater::SUB_FIELDS`), a name twice, or a sub-field named `id` or like its order column (checked on the
     * declared fields, without reading the relation), and a replaced page (`getPages()`) other than `index`, `create`
     * and `edit` or without a component name (the component itself is found when its page opens). Its relation
     * managers (`getRelations()`, `Hata::relations()`) are checked when the resource is first found (`find()`), once every
     * resource has had the chance to register. A read-only resource registers only its `view` permission, and Hata's `edit` row action
     * reads "View" on its list. Replaced public pages (`getPublicPages()`) and a public address (`publicAddress()`) are
     * checked too (`checkPublicPages()`, `checkPublicAddress()`); a public resource's address is kept, built once.
     *
     * A core resource (`ResourceKind::Core`, Hata's `UserResource` and `RoleResource`) registers its columns, filters
     * and actions the same way, but no permissions (Hata's own group of its key holds them) and no public pages; of
     * its model only the key is checked (an auto-incrementing integer, as its pages address records by id), and only
     * when the model can be read yet (a host whose user model is not ready still boots). A content type
     * (`ResourceKind::Content`) registers like a site's resource but without permissions: `ContentTypes` registered
     * them under its key, which is therefore not refused as taken.
     *
     * The resource appears in the panel `$panel` (the admin by default: `config/hata.php` → `resources` and
     * `Hata::resources()->register()`; another panel registers the resources its `resources()` lists). A class
     * registered already is not registered again: the panel is added to its appearances, so one class in two panels
     * is one definition with one set of permissions. The same class twice for one panel, or another class under a
     * taken key, is refused, as before.
     *
     * The checks that need a model built (its key, a `BelongsTo` it names) are left out on a web request of a production
     * site (`buildsModels()`).
     *
     * A resource group (`ResourceGroup`) registers no permissions (its members' decide), and is refused
     * (`InvalidArgumentException`) when its members cannot share one list (`ResourceGroup::checkMembers()`).
     *
     * @throws ResourceRegistrationException
     */
    public function register(Resource $resource, string $panel = 'admin'): void
    {
        $key = $resource->key();

        // a content type's key may also hold `_` (`ContentTypes::register()` checked it)
        if (preg_match($resource->kind() === ResourceKind::Content ? '/\A[a-z0-9_-]+\z/' : '/\A[a-z0-9-]+\z/', $key) !== 1) {
            throw ResourceRegistrationException::invalidKey($key);
        }

        if (! $resource instanceof BlocksResource && ($refusal = BlocksResource::keyRefusal($key, 'resource')) !== null) {
            throw new ResourceRegistrationException($refusal);
        }

        if (isset($this->resources[$key]) && $resource::class === $this->resources[$key]::class) {
            // the same class for the same panel twice is refused, as another class under the key is
            if (in_array($panel, $this->panels[$key], true)) {
                throw ResourceRegistrationException::keyTaken($key);
            }

            $this->panels[$key][] = $panel;

            return;
        }

        // A core resource's model is Hata's own (the site's user model), resolved when it is first asked for: a host
        // whose model is not ready yet (no `IsHataUser`) still boots. Its permissions are Hata's own group.
        $kind = $resource->kind();
        $core = $kind === ResourceKind::Core;
        $coreModel = null;

        if ($core) {
            $model = '';
            $coreModel = self::coreModel($resource);

            // its pages address a record by an integer id: a ULID or UUID key would 404 on every edit page
            if ($coreModel !== null && ! self::hasIntegerKey($coreModel)) {
                throw ResourceRegistrationException::coreKeyNotInteger($resource, $coreModel);
            }
        } elseif ($kind === ResourceKind::Content) {
            // a content type's model is `Entry`, never built here: a type may register before the database's event
            // dispatcher is set, and a model booted then would keep no event listener
            $model = $resource::getModel();
        } else {
            $model = isset($resource::$model) ? $resource::getModel() : '';

            if (! is_subclass_of($model, Model::class)) {
                throw ResourceRegistrationException::unknownModel($resource::class, $model);
            }

            if (! self::hasIntegerKey($model)) {
                throw ResourceRegistrationException::keyNotInteger($key, $model);
            }
        }

        if (isset($this->resources[$key]) || ($kind === ResourceKind::Site && array_key_exists($key, $this->permissions->groups()))) {
            throw ResourceRegistrationException::keyTaken($key);
        }

        // a group lists its members' records: they must share its model and agree on its tabs
        if ($resource instanceof ResourceGroup) {
            $resource->checkMembers();
        }

        $this->checkCluster($resource);

        $declaredTable = $resource->table();
        $layout = LayoutComponent::layoutOf($declaredTable, ContentGrid::for($resource) !== null, "The resource [{$key}]");
        $columns = LayoutComponent::flatten($declaredTable);
        // Only a `Searchable` model's index is filled from the resource's `searchable()` columns and fields (`SaveRecord`).
        // A core model with Hata's own `HasSearchIndex` (the user model) fills its index itself, which the list still
        // searches, so its resource may not declare them; a core model not readable yet is checked when it is.
        $searchable = $core && $coreModel === null ? true : in_array(Searchable::class, class_uses_recursive($coreModel ?? $model), true);
        $searchHint = $core
            ? 'A core resource\'s model fills its own search index (HasSearchIndex), which these do not reach: remove searchable() and searchableInList(), or add the Searchable trait and $table->searchable() to the model'
            : 'Add $table->searchable() to its migration and the Searchable trait to the model';

        foreach ($columns as $column) {
            if ($column->isSearchable() && ! $searchable) {
                throw ResourceRegistrationException::notSearchable($resource, $searchHint);
            }

            if ($column->isSortable() && $column->isRelated()) {
                throw ResourceRegistrationException::relationNotSortable($resource, $column->name);
            }
        }

        // A content type's form is built when a page first asks for it (its taxonomies may register after it, and its
        // Template select reads the request's theme): `ResourceForm::for()` runs the same checks then, once per type.
        if ($kind !== ResourceKind::Content) {
            $this->checkForm($resource, ResourceForm::for($resource)->declared(), $searchable, $searchHint);
        }

        // its action maps as each list compiles them: a mistake refuses the resource now (as a Hata page's)
        ResourceListActions::check($resource);

        /** @var array<mixed> $pages what a site's `getPages()` may hold, whatever its declared type */
        $pages = $resource->getPages();

        foreach ($pages as $page => $component) {
            if (! in_array($page, self::PAGES, true)) {
                throw ResourceRegistrationException::pageNotReplaceable($resource, (string) $page);
            }

            // a resource may do without its form pages, not without its list
            if ($component === false && $page !== 'index') {
                continue;
            }

            if (! is_string($component) || trim($component) === '') {
                throw ResourceRegistrationException::pageWithoutComponent($resource, (string) $page);
            }
        }

        $address = $resource->publicAddress();

        if ($core && $address !== null) {
            throw new LogicException("The core resource [{$key}] cannot have public pages.");
        }

        $this->checkPublicPages($resource, $address);
        $baseOwner = match (true) {
            $address === null => null,
            $kind === ResourceKind::Content => $this->checkContentAddress($resource, $address),
            $core => null,
            default => $this->checkPublicAddress($resource, $address, $model),
        };

        $this->resources[$key] = $resource;
        $this->panels[$key] = [$panel];

        if ($layout !== null) {
            $this->layouts[$key] = $layout;
        }

        if ($address !== null) {
            $this->addresses[$key] = $address;
            $this->baseOwners[$key] = (string) $baseOwner;
            $this->publicByModel[$resource::getModel()][] = $resource;
            $this->rootOwners = [];
        }

        // a group owns no permissions: its members' decide
        if ($kind === ResourceKind::Site && ! $resource->isGroup()) {
            $this->permissions->register($key, [...($resource->readOnly() ? ['view'] : self::ACTIONS), ...($resource->getExporter() !== null ? ['export'] : [])], $resource->translationGroup('permissions'));
        }

        // Hata's own resources have their permissions in config/internal/permissions.php; a site's subclass may add an exporter
        if ($kind === ResourceKind::Core && $resource->getExporter() !== null) {
            $this->permissions->register($key, ['export'], $resource->translationGroup('permissions'));
        }

        $compileColumns = function () use ($columns, $resource): array {
            $compiled = [];

            foreach ($columns as $index => $column) {
                $compiled[] = $index === 0 && $column instanceof TextColumn && ! $column->hasDescription()
                    ? $column->toTableColumn($resource, 10)->with(description: self::addressLine($resource))
                    : $column->toTableColumn($resource, ($index + 1) * 10);
            }

            return $compiled;
        };
        $compileFilters = function () use ($resource): array {
            $compiled = [];
            $order = 0;

            foreach ($resource->filters() as $filter) {
                $compiled[] = $filter->toTableFilter($resource, $order += 10);
            }

            return $compiled;
        };

        // a content type's columns and filters are compiled when its list first asks (a request that draws no list
        // builds none); a resource's at once, so a mistake in them is a registration error
        if ($kind === ResourceKind::Content) {
            Hata::columns($resource->target())->addLazy($compileColumns);
            Hata::filters($resource->target())->addLazy($compileFilters);
        } else {
            foreach ($compileColumns() as $column) {
                Hata::columns($resource->target())->add($column);
            }

            foreach ($compileFilters() as $filter) {
                Hata::filters($resource->target())->add($filter);
            }
        }
    }

    /**
     * Whether registering may build a resource's model for a check: not on a web request of a production site
     * (`PublicSources::checksBases()`), where every model of the admin would be booted on each request to be asked what
     * development, the suite and the deployment's Artisan commands have checked.
     */
    private static function buildsModels(): bool
    {
        return PublicSources::checksBases();
    }

    /**
     * Whether the model's key is an auto-incrementing integer; taken as true where no model is built (`buildsModels()`).
     *
     * @param  class-string<Model>  $model
     */
    private static function hasIntegerKey(string $model): bool
    {
        if (! self::buildsModels()) {
            return true;
        }

        $probe = new $model;

        return $probe->getIncrementing() && in_array($probe->getKeyType(), ['int', 'integer'], true);
    }

    /**
     * Checks a resource's cluster (`Resource::cluster()`), if any, as a page's is (`Pages::clusterForResource()`: the
     * class, its key, no path of its own), and refuses a core resource in a cluster (its routes are Hata's own), a slug
     * that is not lowercase letters, digits and hyphens, and a slug a page or another resource of the cluster already
     * has (a page added later at a resource's slug is refused while the routes register). Code only, no query.
     *
     * @throws InvalidArgumentException
     */
    private function checkCluster(Resource $resource): void
    {
        $class = $resource->cluster();

        if ($class === null) {
            return;
        }

        $refusal = 'The resource ['.$resource::class.'] cannot be registered';

        if ($resource->kind() === ResourceKind::Core || $resource->contentType() !== null) {
            throw new InvalidArgumentException("{$refusal}: a core resource and a content type keep their own routes, so it cannot join the cluster [{$class}].");
        }

        $pages = app(Pages::class);
        $cluster = $pages->clusterForResource($class, $refusal);
        $slug = $resource->slug();

        if (preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $slug) !== 1) {
            throw new InvalidArgumentException("{$refusal}: its slug [{$slug}] is not lowercase letters, digits and hyphens.");
        }

        foreach ($pages->pagesOf($cluster->key()) as $page) {
            if ($page->page->slug() === $slug) {
                throw new InvalidArgumentException("{$refusal}: its slug [{$slug}] is already the page {$page->class} in the cluster [{$cluster->key()}].");
            }
        }

        foreach ($this->inCluster($cluster->key()) as $other) {
            if ($other->slug() === $slug && $other::class !== $resource::class) {
                throw new InvalidArgumentException("{$refusal}: its slug [{$slug}] is already the resource ".$other::class." in the cluster [{$cluster->key()}].");
            }
        }
    }

    /**
     * The resources in the cluster of the key (`Resource::cluster()`), in the order they registered. In memory.
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function inCluster(string $clusterKey): array
    {
        return array_values(array_filter($this->resources, fn (Resource $resource): bool => $resource->clusterInstance()?->key() === $clusterKey));
    }

    /**
     * Refuses a public address that cannot work, and gives the key of the resource whose base it sits at: a base
     * that is not one slug, or that is reserved or held by a public source (a content type's) or another resource, in
     * any language; an `under()` naming a class that is not a resource, one without public pages, one not registered
     * yet, or forming a cycle; a translatable resource under one that is not, or the other way round; a tree
     * (`nestedIn()`) or a parent (`under()`) relation that is not a `BelongsTo` to the same model or to the parent's;
     * a model without `HasPublicAddress`; a form that declares `slug` or `path`, which Hata fills, and a public field
     * (`fields()`) the form does not declare; a model that already has a resource with public pages (a record has one
     * address). Builds models and relations (`buildsModels()`), runs no query; the reserved names and the claims are
     * read once.
     *
     * @param  class-string<Model>  $model
     *
     * @throws ResourceRegistrationException
     */
    private function checkPublicAddress(Resource $resource, PublicAddress $address, string $model): string
    {
        foreach ($this->publicByModel[$model] ?? [] as $public) {
            // a shared model (content's `entries`) is several resources' only when each tells its records apart
            if (! self::sharesModel($public) || ! self::sharesModel($resource)) {
                throw ResourceRegistrationException::modelAlreadyPublic($resource, $public);
            }
        }

        $parent = $address->parentResource() === null ? null : $this->publicParent($resource, $address);

        if ($parent === null) {
            $this->checkPublicBases($resource, $address);

            if (! $resource->isTranslatable() && in_array('', (array) $address->bases(), true)) {
                throw ResourceRegistrationException::publicPages($resource, 'it is at the root and not translatable: a resource at the root must have a record per language (the Translatable trait).');
            }
        } else {
            if ($parent->isTranslatable() !== $resource->isTranslatable()) {
                throw ResourceRegistrationException::publicPages($resource, $resource->isTranslatable()
                    ? "it is translatable, under [{$parent->key()}], which is not: both or neither must have a record per language."
                    : "it is not translatable, under [{$parent->key()}], which is: both or neither must have a record per language.");
            }

            $this->checkBelongsTo($resource, $model, (string) $address->parentRelation(), $parent::getModel(), 'under()');
        }

        if ($address->treeRelation() !== null) {
            $this->checkBelongsTo($resource, $model, $address->treeRelation(), $model, 'nestedIn()');
        }

        if (! in_array(HasPublicAddress::class, class_uses_recursive($model), true)) {
            throw ResourceRegistrationException::publicPages($resource, 'its model ['.$model.'] must use the HasPublicAddress trait, and its table $table->sluggable().');
        }

        $names = array_map(fn (Field $field): string => $field->name, ResourceForm::for($resource)->declared());

        foreach (self::ADDRESS_COLUMNS as $column) {
            if (in_array($column, $names, true)) {
                throw ResourceRegistrationException::publicPages($resource, "its form declares the field [{$column}], which Hata fills: remove it.");
            }
        }

        foreach ($address->publicFields() as $name) {
            if (! in_array($name, $names, true)) {
                throw ResourceRegistrationException::publicPages($resource, "fields() names [{$name}], which its form does not declare.");
            }
        }

        return $parent === null ? $resource->key() : $this->baseOwners[$parent->key()];
    }

    /**
     * A content type's address (`ContentType::publicAddress()`), checked without building `Entry` (a type may register
     * before the database's event dispatcher is set): at its own base (a type is never `under()` another resource), and
     * the other public resources of `entries` content types that tell their records apart. Its bases are content's
     * checks (`ContentTypes::register()` against the other sources, `ContentTypes::assertValidBases()` for the format,
     * which `hata:content-check` and the suite run). Gives the type's key, its own base owner.
     *
     * @throws ResourceRegistrationException
     */
    private function checkContentAddress(Resource $resource, PublicAddress $address): string
    {
        foreach ($this->publicByModel[$resource::getModel()] ?? [] as $public) {
            if (! self::sharesModel($public) || ! self::sharesModel($resource)) {
                throw ResourceRegistrationException::modelAlreadyPublic($resource, $public);
            }
        }

        if ($address->parentResource() !== null) {
            throw ResourceRegistrationException::publicPages($resource, 'a content type sits at a base of its own (or the root): it cannot be under() another resource.');
        }

        return $resource->key();
    }

    /**
     * Whether the resource tells its records apart from those of other resources of its model: it overrides both
     * `ownsRecord()` and `addressScope()`. Read by reflection, at registration only.
     */
    private static function sharesModel(Resource $resource): bool
    {
        return (new ReflectionMethod($resource, 'ownsRecord'))->class !== Resource::class
            && (new ReflectionMethod($resource, 'addressScope'))->class !== Resource::class;
    }

    /**
     * The registered resource an `under()` address names, after walking its chain up for a cycle (building the
     * resources of the chain that are not registered, no query).
     *
     * @throws ResourceRegistrationException
     */
    private function publicParent(Resource $resource, PublicAddress $address): Resource
    {
        $seen = [$resource::class => true];
        $class = $address->parentResource();
        $direct = $class === null ? null : $this->byClass($class);

        while ($class !== null) {
            if (isset($seen[$class])) {
                throw ResourceRegistrationException::publicPages($resource, "its under() chain forms a cycle through [{$class}].");
            }

            $seen[$class] = true;

            if (! class_exists($class) || ! is_a($class, Resource::class, true)) {
                throw ResourceRegistrationException::publicPages($resource, "under() names [{$class}], which is not a resource.");
            }

            $parentAddress = ($this->byClass($class) ?? app()->make($class))->publicAddress();

            if ($parentAddress === null) {
                throw ResourceRegistrationException::publicPages($resource, "under() names [{$class}], which has no public address.");
            }

            $class = $parentAddress->parentResource();
        }

        return $direct ?? throw ResourceRegistrationException::publicPages($resource, "under() names [{$address->parentResource()}], which is not registered: register it first.");
    }

    /**
     * Refuses a base that is not one slug, or that is reserved or claimed, in any language, by a public source: the
     * other resources' bases are the `resources` source's (ResourceSource), so one shared check covers them, content's
     * types and a module's source (PublicSources::assertBasesFree(), which checks nothing on a production web request).
     * A base of `''` (the root) is never a clash: every root owner shares it.
     *
     * @throws ResourceRegistrationException
     */
    private function checkPublicBases(Resource $resource, PublicAddress $address): void
    {
        $declared = array_values(array_unique((array) $address->bases()));

        if ($declared === []) {
            throw ResourceRegistrationException::publicPages($resource, 'its address has no base: use PublicAddress::base(), root() or under().');
        }

        $bases = array_values(array_filter($declared, fn (string $base): bool => $base !== ''));

        foreach ($bases as $base) {
            if (preg_match(PublicSlug::FORMAT, $base) !== 1) {
                throw ResourceRegistrationException::publicPages($resource, "its base [{$base}] is not a slug (lowercase letters, digits and hyphens, one segment).");
            }
        }

        try {
            Hata::publicSources()->assertBasesFree($bases, $resource->target());
        } catch (LogicException $exception) {
            throw ResourceRegistrationException::publicPages($resource, $exception->getMessage());
        }
    }

    /**
     * Refuses a relation that is not the model's `BelongsTo` to `$related`. The method must declare its return type
     * as `BelongsTo` (or a subclass), read by reflection without calling it, so a name such as `save` or `restore`
     * never runs; only then is it called, on a new model, to read the related model: no query.
     *
     * @param  class-string<Model>  $model
     * @param  class-string<Model>  $related
     *
     * @throws ResourceRegistrationException
     */
    private function checkBelongsTo(Resource $resource, string $model, string $relation, string $related, string $method): void
    {
        $type = method_exists($model, $relation) ? (new ReflectionMethod($model, $relation))->getReturnType() : null;

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin() || ! is_a($type->getName(), BelongsTo::class, true)) {
            throw ResourceRegistrationException::publicPages($resource, "{$method} names [{$relation}], which must be a BelongsTo relation method of [{$model}] that declares its return type as BelongsTo.");
        }

        if (! self::buildsModels()) {
            return;
        }

        $built = (new $model)->{$relation}();

        if (! $built instanceof BelongsTo || $built->getRelated()::class !== $related) {
            throw ResourceRegistrationException::publicPages($resource, "{$method} names [{$relation}], which must be a BelongsTo relation of [{$model}] to [{$related}].");
        }
    }

    /**
     * Refuses replaced public pages on a resource without public pages (they could never be reached), a replaced
     * page other than `show` and `list`, or one that is not an invokable class or a Livewire component.
     *
     * @throws ResourceRegistrationException
     */
    private function checkPublicPages(Resource $resource, ?PublicAddress $address): void
    {
        /** @var array<mixed> $pages what a site's `getPublicPages()` may hold, whatever its declared type */
        $pages = $resource->getPublicPages();

        if ($pages !== [] && $address === null) {
            throw ResourceRegistrationException::publicPagesWithoutAddress($resource);
        }

        foreach ($pages as $page => $class) {
            if (! in_array($page, self::PUBLIC_PAGES, true)) {
                throw ResourceRegistrationException::publicPages($resource, "getPublicPages() replaces [{$page}]: only show and list may be replaced.");
            }

            if (! is_string($class) || ! class_exists($class) || (! method_exists($class, '__invoke') && ! is_subclass_of($class, Component::class))) {
                throw ResourceRegistrationException::publicPages($resource, "getPublicPages() replaces [{$page}] with what is not an invokable class or a Livewire component.");
            }
        }
    }

    /**
     * The registered resource of the class (exactly), if any. In memory.
     */
    public function byClass(string $class): ?Resource
    {
        foreach ($this->resources as $resource) {
            if ($resource::class === $class) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * The public address of the resource (or its key) as it was checked and kept when it registered; null for a
     * resource without public pages or not registered. A resource given as an object has the address only when it is
     * the class registered under its key, so an unregistered resource that shares a key (the account's internal
     * `ProfileResource`) never takes another's. The hooks and the public side read it here, so no address is built
     * twice.
     */
    public function address(string|Resource $resource): ?PublicAddress
    {
        if ($resource instanceof Resource) {
            $key = $resource->key();
            $registered = $this->resources[$key] ?? null;

            return $registered !== null && $registered::class === $resource::class ? ($this->addresses[$key] ?? null) : null;
        }

        return $this->addresses[$resource] ?? null;
    }

    /**
     * The resource that holds the base in the language (a resource with a base of its own, not an `under()` one), if
     * any. In memory.
     */
    public function atBase(string $base, string $locale): ?Resource
    {
        if ($base === '') {
            return null;
        }

        foreach ($this->addresses as $key => $address) {
            if ($address->baseFor($locale) === $base) {
                return $this->resources[$key];
            }
        }

        return null;
    }

    /**
     * The default line under a list's first text column: the record's public address relative to the site
     * (`/ua/catalog/pumps/p-1`), the path of `getPublicUrl()`: a record without an address (a resource without
     * public pages, a record without a path yet) shows none. Read from the row's own columns (`path`, `locale`): no query.
     *
     * @return Closure(Model): ?string
     */
    private static function addressLine(Resource $resource): Closure
    {
        return function (Model $record) use ($resource): ?string {
            $url = $resource->getPublicUrl($record);

            if ($url === null) {
                return null;
            }

            $path = (string) parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);

            return ($path === '' ? '/' : $path).(is_string($query) && $query !== '' ? '?'.$query : '');
        };
    }

    /**
     * The absolute public address of a record of the public resource (`/<base>/<path>` under the language's prefix):
     * in the record's own language when the resource is translatable, else in `$locale` (the current language by
     * default). Null when the record has no path yet or the resource no base in that language. A home record
     * (`HomeType`) has the home address in its language (`HomeType::recordUrl()`). No query.
     */
    public function urlOf(Resource $resource, Model $record, ?string $locale = null): ?string
    {
        if ($resource instanceof HomeType) {
            return $record instanceof Entry ? $resource->recordUrl($record) : null;
        }

        $locales = app(ContentLocales::class);
        $locale = $resource->isTranslatable() ? (string) $record->getAttribute('locale') : ($locale ?? $locales->current()->code);
        $base = $this->baseFor($resource, $locale);
        $path = $record->getAttribute('path');

        if ($base === null || ! is_string($path) || $path === '') {
            return null;
        }

        return $locales->route('content', ['path' => $base === '' ? $path : $base.'/'.$path], $locale);
    }

    /**
     * The base the public resource's addresses sit at in the language (its own, or the top of its `under()` chain's),
     * or null when it has none there. In memory.
     *
     * @throws InvalidArgumentException when the resource has no public pages
     */
    public function baseFor(Resource $resource, string $locale): ?string
    {
        return $this->address($this->baseOwner($resource))?->baseFor($locale);
    }

    /**
     * urlOf(), for a record that must have an address there (a page's own, a link a theme prints).
     *
     * @throws LogicException when it has none
     */
    public function publicUrl(Resource $resource, Model $record, ?string $locale = null): string
    {
        return $this->urlOf($resource, $record, $locale)
            ?? throw new LogicException("The record [{$record->getKey()}] of the resource [{$resource->key()}] has no public address".($locale === null ? '.' : " in [{$locale}]."));
    }

    /**
     * The resources with public pages, in the order they registered: a resource before those under it.
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function publicResources(): array
    {
        return array_values(array_intersect_key($this->resources, $this->addresses));
    }

    /**
     * The resources whose addresses share the resource's base: the one that holds the base first, then each resource
     * under it (at any depth) in the order they registered. One address space: a path is unique across them. In a
     * language where the resource sits at the root (`$locale` given and its base there `''`), every resource at the
     * root in that language (`atRoot()`), whatever its table: the root is one space.
     *
     * @return list<\Hata\Resources\Resource>
     *
     * @throws InvalidArgumentException when the resource has no public pages
     */
    public function sharingBase(Resource $resource, ?string $locale = null): array
    {
        $owner = $this->baseOwner($resource)->key();

        if ($locale !== null && $this->addresses[$owner]->isRootIn($locale)) {
            return $this->atRoot($locale);
        }

        return array_values(array_filter($this->publicResources(), fn (Resource $public): bool => $this->baseOwners[$public->key()] === $owner));
    }

    /**
     * The resources whose addresses sit at the root in the language (their base owner's base there is `''`, the
     * resources `under()` such an owner included), in the order they registered: the root owners the public lookup asks
     * in turn. In memory, built once per language.
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function atRoot(string $locale): array
    {
        return $this->rootOwners[$locale] ??= array_values(array_filter(
            $this->publicResources(),
            fn (Resource $public): bool => $this->addresses[$this->baseOwners[$public->key()]]->isRootIn($locale),
        ));
    }

    /**
     * Whether the resource's addresses sit at the root in the language. In memory.
     *
     * @throws InvalidArgumentException when the resource has no public pages
     */
    public function isAtRoot(Resource $resource, string $locale): bool
    {
        return $this->baseFor($resource, $locale) === '';
    }

    /**
     * The registered public resource of the record (its model's exactly), if any, whatever other resource the model
     * has in the admin: the only one of its model, or, for a model several resources share, the first that owns the
     * record (`Resource::ownsRecord()`). In memory, no query.
     */
    public function publicResourceOf(Model $record): ?Resource
    {
        $candidates = $this->publicByModel[$record::class] ?? [];

        if (count($candidates) === 1) {
            return $candidates[0]->ownsRecord($record) ? $candidates[0] : null;
        }

        return array_find($candidates, fn (Resource $resource): bool => $resource->ownsRecord($record));
    }

    /**
     * The resource that holds the base the resource's addresses sit at: itself, or the top of its `under()` chain.
     *
     * @throws InvalidArgumentException when the resource has no public pages
     */
    public function baseOwner(Resource $resource): Resource
    {
        $owner = $this->baseOwners[$resource->key()] ?? throw new InvalidArgumentException("The resource [{$resource->key()}] has no public pages.");

        return $this->resources[$owner];
    }

    /**
     * The bases the public resources hold in the language (a language missing from a base's array has none, and the
     * root, `''`, is no base: `atRoot()` lists its owners), in the order they registered. In memory.
     *
     * @return list<string>
     */
    public function publicBases(string $locale): array
    {
        $bases = [];

        foreach ($this->addresses as $address) {
            $base = $address->baseFor($locale);

            if ($base !== null && $base !== '') {
                $bases[] = $base;
            }
        }

        return $bases;
    }

    /**
     * The checks of a resource's declared form fields: a JSON column wholly shared or wholly local, each field allowed
     * in a resource's form (`problemIn()`), a `Placeholder` that shows something, a shared field on a translatable model,
     * a searchable one on a `Searchable` model, and the sub-fields a relationship `Repeater` holds. Run when a resource
     * registers, and for a content type when its form is first built (`ResourceForm::for()`), so a type that overrides
     * `form()` is held to the same rules. No query.
     *
     * @param  list<Field>  $declared
     */
    public function checkForm(Resource $resource, array $declared, ?bool $searchable = null, string $searchHint = 'Add $table->searchable() to its migration and the Searchable trait to the model'): void
    {
        $searchable ??= in_array(Searchable::class, class_uses_recursive($resource::getModel()), true);

        $this->ensureColumnsShareWhole($resource, $declared);

        foreach ($declared as $field) {
            if ($field instanceof Placeholder) {
                $field->ensureShowsSomething();
            }

            // a content type's own fields (in its `fields`/`shared` JSON columns) follow a content type's rules
            $place = $resource->kind() === ResourceKind::Content && ResourceForm::storageKey($field) !== null ? FormPlace::ContentType : FormPlace::Resource;
            $problem = $field->problemIn($place);

            if ($problem !== null) {
                throw ResourceRegistrationException::methodNotApplicable($resource, $field->name, $problem);
            }

            if ($field->isShared) {
                $this->ensureMayShare($resource, $field);
            }

            if ($field->isSearchable && ! $searchable) {
                throw ResourceRegistrationException::notSearchable($resource, $searchHint);
            }

            $problem = $field instanceof HasManyRepeater ? $field->problemWithSubFields() : null;

            if ($problem !== null) {
                throw ResourceRegistrationException::rowsNotSupported($resource, $field->name, $problem);
            }

            if ($field instanceof HasManyRepeater && $field->isSharedByTranslations) {
                $this->ensureMayShareRows($resource, $field);
            }
        }
    }

    /**
     * A `shared()` field writes its value to every translation of the record, so the model must be `Translatable`,
     * the field must hold one value rather than rows, and a relationship `Select` must not choose a `Translatable`
     * record (each translation points at the record of its own language). A relationship the model does not have is
     * left to the form, which names it when it is first drawn.
     *
     * @throws ResourceRegistrationException
     */
    private function ensureMayShare(Resource $resource, Field $field): void
    {
        if (! $resource->isTranslatable()) {
            throw ResourceRegistrationException::sharedWithoutTranslations($resource, $field->name);
        }

        if (! $field->canBeShared()) {
            throw ResourceRegistrationException::sharedRows($resource, $field->name);
        }

        if (! $field instanceof BelongsToSelect || ! self::buildsModels()) {
            return;
        }

        try {
            $related = $field->relatedModel($resource->newModel());
        } catch (InvalidArgumentException) {
            return;
        }

        if (in_array(Translatable::class, class_uses_recursive($related), true)) {
            throw ResourceRegistrationException::sharedTranslatableRelation($resource, $field->name, $related);
        }
    }

    /**
     * Rows shared by the translations (`HasManyRepeater::sharedByTranslations()`) need a `Translatable` model, a
     * relation keyed by its group column, and groups that stay as they are: a record that left its group, or joined
     * another, would lose its rows. A relation the model does not have is left to the form, which names it when it is
     * first drawn.
     *
     * @throws ResourceRegistrationException
     */
    private function ensureMayShareRows(Resource $resource, HasManyRepeater $field): void
    {
        if (! $resource->isTranslatable()) {
            throw ResourceRegistrationException::rowsNotShareable($resource, $field->name, 'the model ['.$resource::getModel().'] has no translations: add the Translatable trait and $table->translatable()');
        }

        if ($resource->allowsTranslationRegrouping()) {
            throw ResourceRegistrationException::rowsNotShareable($resource, $field->name, 'a record may leave its translations and would lose the rows: return false from allowsTranslationRegrouping()');
        }

        if (! self::buildsModels()) {
            return;
        }

        $model = $resource->newModel();

        try {
            $relation = $field->relationOf($model);
        } catch (InvalidArgumentException) {
            return;
        }

        $column = TranslationGroup::column($model);

        if ($relation->getLocalKeyName() !== $column) {
            throw ResourceRegistrationException::rowsNotShareable($resource, $field->name, "the relation [{$field->relation}] is keyed by [{$relation->getLocalKeyName()}]: give hasMany() the group column [{$column}] as its local key");
        }
    }

    /**
     * A JSON column that holds a `shared()` field is synced to the group whole, so every field stored in it must be
     * shared: a local one would be overwritten on every translation by an editor's save, and by the group's value on a
     * translator's new record.
     *
     * @param  list<Field>  $fields
     *
     * @throws ResourceRegistrationException
     */
    private function ensureColumnsShareWhole(Resource $resource, array $fields): void
    {
        $shared = [];

        foreach ($fields as $field) {
            if (ResourceForm::storageKey($field) !== null && $field->holdsValue()) {
                $shared[ResourceForm::storageColumn($field)][] = $field->isShared;
            }
        }

        foreach ($shared as $column => $flags) {
            if (in_array(true, $flags, true) && in_array(false, $flags, true)) {
                throw ResourceRegistrationException::mixedSharedColumn($resource, $column);
            }
        }
    }

    /**
     * Puts a content type in (`ContentTypes::register()`), in the admin: a content type of the same key that an earlier
     * content registry put in (one built again) gives way to it; anything else holding the key refuses it.
     *
     * @throws ResourceRegistrationException
     */
    public function registerContent(Resource $type): void
    {
        $key = $type->key();

        $earlier = $this->resources[$key] ?? null;

        if ($earlier?->kind() === ResourceKind::Content) {
            unset($this->resources[$key], $this->panels[$key], $this->layouts[$key], $this->addresses[$key], $this->baseOwners[$key]);

            foreach ($this->publicByModel as $model => $public) {
                $this->publicByModel[$model] = array_values(array_filter($public, fn (Resource $resource): bool => $resource !== $earlier));
            }

            $this->rootOwners = [];
        }

        $this->register($type);
    }

    /**
     * Every registered resource, whatever panels it appears in.
     *
     * @return array<string, \Hata\Resources\Resource>
     */
    public function all(): array
    {
        return $this->resources;
    }

    /**
     * The resources that appear in the panel, by key, in the order they registered. In memory.
     *
     * @return array<string, \Hata\Resources\Resource>
     */
    public function in(string $panel): array
    {
        return array_filter($this->resources, fn (Resource $resource, string $key): bool => in_array($panel, $this->panels[$key], true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The ids of the panels the resource (its key, or its class) appears in; none for a resource not registered. A
     * resource given as an object has them only when it is the class registered under its key, as with `address()`.
     *
     * @return list<string>
     */
    public function panelsOf(Resource|string $resource): array
    {
        if ($resource instanceof Resource) {
            $key = $resource->key();
            $registered = $this->resources[$key] ?? null;

            return $registered !== null && $registered::class === $resource::class ? $this->panels[$key] : [];
        }

        if (str_contains($resource, '\\')) {
            $registered = $this->byClass($resource);

            return $registered === null ? [] : $this->panels[$registered->key()];
        }

        return $this->panels[$resource] ?? [];
    }

    /**
     * The resources whose model is `Searchable` (has a search index), by key.
     *
     * @return array<string, \Hata\Resources\Resource>
     */
    public function searchable(): array
    {
        // a content type's records fill their own index (`Entry::searchIndexSource()`)
        return array_filter($this->resources, fn (Resource $resource): bool => $resource->kind() !== ResourceKind::Content && ! $resource->isGroup() && in_array(Searchable::class, class_uses_recursive($resource::getModel()), true));
    }

    /**
     * The resource of the key, if one is registered. The first time a resource is found its relation managers are
     * resolved and checked (`RelationManagerRegistry::for()`: each relation exists and is of a kind a manager takes,
     * a relationship once, a named related resource registered for the relation's model, no own `form()` over
     * translatable records). That check waits until a resource is first used, so it holds whatever the order in which
     * resources register (the related one may come later, from another provider), and it costs nothing on the requests
     * that do not use the resource: a new model and each relation built once, no query.
     *
     * @throws ResourceRegistrationException when a relation manager is refused
     */
    public function find(string $key): ?Resource
    {
        $resource = $this->resources[$key] ?? null;

        if ($resource !== null && ! isset($this->checked[$key])) {
            app(RelationManagerRegistry::class)->for($resource, $this);
            $this->checked[$key] = true;
        }

        return $resource;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function get(string $key): Resource
    {
        return $this->find($key) ?? throw new InvalidArgumentException("Unknown resource [{$key}].");
    }

    /**
     * The model class of a core resource, or null while it cannot be read (the site's user model not set up yet:
     * `Hata::userModel()` refuses it, and the pages say so when they open).
     *
     * @return class-string<Model>|null
     */
    private static function coreModel(Resource $resource): ?string
    {
        try {
            $model = $resource::getModel();
        } catch (LogicException) {
            return null;
        }

        return is_subclass_of($model, Model::class) ? $model : null;
    }

    /**
     * An alternation of the keys of the site's resources in the panel for the generic routes' constraint, e.g.
     * "makers|machines" (a core resource has routes of its own, `admin.<key>.*`, and a content type content's,
     * `admin.content.*`). Matches nothing when the panel has no site resource.
     */
    public function pattern(string $panel = 'admin'): string
    {
        // a resource in a cluster has the cluster's routes (`PanelRoutes`)
        $keys = array_keys(array_filter($this->in($panel), fn (Resource $resource): bool => $resource->kind() === ResourceKind::Site && $resource->cluster() === null));

        if ($keys === []) {
            return '(?!)';
        }

        return implode('|', array_map(preg_quote(...), $keys));
    }

    /**
     * The resource of the model (an instance or its class), if one is registered; the class must match exactly.
     *
     * @param  Model|class-string<Model>  $model
     */
    public function forModel(Model|string $model): ?Resource
    {
        $class = $model instanceof Model ? $model::class : $model;

        foreach ($this->resources as $resource) {
            // many content types share `Entry`: none of them is the resource of the model, nor is a group of resources
            if ($resource->kind() !== ResourceKind::Content && ! $resource->isGroup() && $resource::getModel() === $class) {
                return $resource;
            }
        }

        return null;
    }
}
