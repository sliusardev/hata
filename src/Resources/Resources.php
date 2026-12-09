<?php

namespace Hata\Resources;

use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Resources\Concerns\Searchable;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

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
     * @var array<string, \Hata\Resources\Resource>
     */
    private array $resources = [];

    /**
     * The keys of the resources whose related lists have been checked (`find()`).
     *
     * @var array<string, true>
     */
    private array $checked = [];

    public function __construct(private readonly PermissionRegistry $permissions) {}

    /**
     * Adds the resource, registers its permissions under its key, labelled by the site's `hata_permissions` lines, and
     * its columns and filters into the list registries under its target (`resources.<key>`, orders 10, 20, …), so a
     * module's entries sit beside them whichever provider registers the resource. Refuses a key that is not
     * lowercase letters, digits and hyphens, a model that is not an Eloquent model, a model without an
     * auto-incrementing integer key (the list actions and media usages hold integer ids), a model using
     * `SoftDeletes` (no trash for resources yet), a key another resource or a permission group (`users`, a content
     * type) already has, a `searchable()` column or field on a model without the `Searchable` trait, a related column
     * (`maker.name`) marked `sortable()`, and a field that links to content records (`Link`, `MenuItems`, a repeater
     * with a link in its rows), whose editors need a content record's form, and a `HasManyRepeater` whose rows hold a kind
     * other than the scalar ones (`HasManyRepeater::SUB_FIELDS`), a name twice, or a sub-field named `id` or like its order
     * column (checked on the declared fields, without reading the relation), and a replaced page (`getPages()`) other
     * than `index`, `create` and `edit` or without a component name (the component itself is found when its page
     * opens). A related list (`HasManyRepeater::asList()`) is checked when the resource is first found (`find()`), once every
     * resource has had the chance to register. A read-only resource registers only its `view` permission, and Hata's
     * `edit` row action reads "View" on its list.
     *
     * @throws ResourceRegistrationException
     */
    public function register(Resource $resource): void
    {
        $key = $resource->key();

        if (preg_match('/\A[a-z0-9-]+\z/', $key) !== 1) {
            throw ResourceRegistrationException::invalidKey($key);
        }

        $model = isset($resource::$model) ? $resource::$model : '';

        if (! is_subclass_of($model, Model::class)) {
            throw ResourceRegistrationException::unknownModel($resource::class, $model);
        }

        $instance = new $model;

        if (! $instance->getIncrementing() || ! in_array($instance->getKeyType(), ['int', 'integer'], true)) {
            throw ResourceRegistrationException::keyNotInteger($key, $model);
        }

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            throw ResourceRegistrationException::softDeletes($key, $model);
        }

        if (isset($this->resources[$key]) || array_key_exists($key, $this->permissions->groups())) {
            throw ResourceRegistrationException::keyTaken($key);
        }

        $columns = $resource->table();
        $searchable = in_array(Searchable::class, class_uses_recursive($model), true);

        foreach ($columns as $column) {
            if ($column->isSearchable() && ! $searchable) {
                throw ResourceRegistrationException::notSearchable($resource, 'Add $table->searchable() to its migration and the Searchable trait to the model');
            }

            if ($column->isSortable() && $column->isRelated()) {
                throw ResourceRegistrationException::relationNotSortable($resource, $column->name);
            }
        }

        foreach (ResourceForm::for($resource)->declared() as $field) {
            if ($field instanceof Placeholder) {
                $field->ensureShowsSomething();
            }

            $problem = $field->problemIn(FormPlace::Resource);

            if ($problem !== null) {
                throw ResourceRegistrationException::methodNotApplicable($resource, $field->name, $problem);
            }

            if ($field->isSearchable && ! $searchable) {
                throw ResourceRegistrationException::notSearchable($resource, 'Add $table->searchable() to its migration and the Searchable trait to the model');
            }

            $problem = $field instanceof HasManyRepeater ? $field->problemWithSubFields() : null;

            if ($problem !== null) {
                throw ResourceRegistrationException::rowsNotSupported($resource, $field->name, $problem);
            }
        }

        /** @var array<mixed> $pages what a site's `getPages()` may hold, whatever its declared type */
        $pages = $resource->getPages();

        foreach ($pages as $page => $component) {
            if (! in_array($page, self::PAGES, true)) {
                throw ResourceRegistrationException::pageNotReplaceable($resource, (string) $page);
            }

            if (! is_string($component) || trim($component) === '') {
                throw ResourceRegistrationException::pageWithoutComponent($resource, (string) $page);
            }
        }

        $this->resources[$key] = $resource;
        $this->permissions->register($key, $resource->readOnly() ? ['view'] : self::ACTIONS, 'hata_permissions');

        if ($resource->readOnly()) {
            Hata::rowActions($resource->target())->modify('edit', fn (RowAction $action): RowAction => $action->with(label: 'hata::resources.actions.view', icon: 'eye'));
        }

        foreach ($columns as $index => $column) {
            Hata::columns($resource->target())->add($column->toTableColumn($resource, ($index + 1) * 10));
        }

        foreach ($resource->filters() as $index => $filter) {
            Hata::filters($resource->target())->add($filter->toTableFilter($resource, ($index + 1) * 10));
        }
    }

    /**
     * @return array<string, \Hata\Resources\Resource>
     */
    public function all(): array
    {
        return $this->resources;
    }

    /**
     * The resources whose model is `Searchable` (has a search index), by key.
     *
     * @return array<string, \Hata\Resources\Resource>
     */
    public function searchable(): array
    {
        return array_filter($this->resources, fn (Resource $resource): bool => in_array(Searchable::class, class_uses_recursive($resource::$model), true));
    }

    /**
     * The resource of the key, if one is registered. The first time a resource is found its related lists
     * (`HasManyRepeater::asList()`) are checked: each must be a `hasMany` relation of the model whose related model has a
     * resource. That check waits until a resource is first used, so it holds whatever the order in which resources
     * register (the related one may come later, from another provider), and it costs nothing on the requests that
     * do not use the resource: a new model and each listed relation built once, no query.
     *
     * @throws ResourceRegistrationException when a related list has no relation or its related model no resource
     */
    public function find(string $key): ?Resource
    {
        $resource = $this->resources[$key] ?? null;

        if ($resource !== null && ! isset($this->checked[$key])) {
            $this->checkRelatedLists($resource);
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
     * @throws ResourceRegistrationException
     */
    private function checkRelatedLists(Resource $resource): void
    {
        $lists = ResourceForm::for($resource)->relatedLists();

        if ($lists === []) {
            return;
        }

        $model = $resource->newModel();

        foreach ($lists as $field) {
            try {
                $related = $field->relationOf($model)->getRelated()::class;
            } catch (InvalidArgumentException $exception) {
                throw ResourceRegistrationException::relatedListWithoutRelation($resource, $field->relation, $exception->getMessage());
            }

            if ($this->forModel($related) === null) {
                throw ResourceRegistrationException::relatedListWithoutResource($resource, $field->relation, $related);
            }
        }
    }

    /**
     * An alternation of the resource keys for a route constraint, e.g. "makers|machines". Matches nothing when no
     * resource is registered.
     */
    public function pattern(): string
    {
        if ($this->resources === []) {
            return '(?!)';
        }

        return implode('|', array_map(preg_quote(...), array_keys($this->resources)));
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
            if ($resource::$model === $class) {
                return $resource;
            }
        }

        return null;
    }
}
