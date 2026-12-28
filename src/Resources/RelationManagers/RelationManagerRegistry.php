<?php

namespace Hata\Resources\RelationManagers;

use Hata\Exceptions\ResourceRegistrationException;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Relations\Relation;
use Throwable;
use WeakMap;

/**
 * The relation managers of each resource (`Hata::relations()`): the resource's own `getRelations()` and, after them,
 * the managers modules add to it by its key, less those removed by relationship name. `for()` resolves and checks a
 * resource's list the first time it is asked (`Resources::find()` asks when the resource is first used, so a manager's
 * related resource may register later), and keeps it for the resource instance: code only, a new model and each
 * relation built once, no query. A resource with no manager costs one array lookup.
 */
final class RelationManagerRegistry
{
    /**
     * The calls of `Hata::relations()`, in call order: [resource key, `add`|`remove`, payload].
     *
     * @var list<array{string, string, class-string<RelationManager>|RelationGroup|string}>
     */
    private array $operations = [];

    /**
     * @var WeakMap<resource, list<class-string<RelationManager>|RelationGroup>>
     */
    private WeakMap $resolved;

    public function __construct()
    {
        $this->resolved = new WeakMap;
    }

    /**
     * Starts a call aimed at the resource of the key, which need not be registered yet.
     */
    public function on(string $resource): RelationManagerScope
    {
        return new RelationManagerScope($this, $resource);
    }

    /**
     * @internal Called by RelationManagerScope.
     *
     * @param  class-string<RelationManager>|RelationGroup|string  $payload
     */
    public function record(string $resource, string $operation, string|RelationGroup $payload): void
    {
        $this->operations[] = [$resource, $operation, $payload];
        $this->resolved = new WeakMap;
    }

    /**
     * The resource's tabs under the record, in order: a manager's class or a `RelationGroup`, the resource's own first,
     * then a module's; a removed relationship is left out, and a group whose members are all removed is dropped.
     *
     * @return list<class-string<RelationManager>|RelationGroup>
     *
     * @throws ResourceRegistrationException when a manager is not a `RelationManager`, its relation is missing or of a
     *                                       kind no manager takes, a relationship is listed twice, its related resource is
     *                                       not registered or of another model, it declares its own `form()` or
     *                                       forces the dialog over translatable records or over what only the
     *                                       related resource's form page saves, forces pages without a related
     *                                       resource, or sets another \$mode
     */
    public function for(Resource $resource, ?Resources $resources = null): array
    {
        if (isset($this->resolved[$resource])) {
            return $this->resolved[$resource];
        }

        $entries = $resource->getRelations();
        $removed = [];

        foreach ($this->operations as [$key, $operation, $payload]) {
            if ($key !== $resource->key()) {
                continue;
            }

            if ($operation === 'add') {
                $entries[] = $payload;
            } elseif (is_string($payload)) {
                $removed[$payload] = true;
            }
        }

        $tabs = [];

        foreach ($entries as $entry) {
            if ($entry instanceof RelationGroup) {
                $members = array_values(array_filter($entry->managers, fn (string $manager): bool => ! isset($removed[$this->managerOf($resource, $manager)::getRelationshipName()])));

                if ($members !== []) {
                    $tabs[] = $members === $entry->managers ? $entry : RelationGroup::make($entry->label, $members)->icon($entry->getIcon());
                }

                continue;
            }

            $manager = $this->managerOf($resource, $entry);

            if (! isset($removed[$manager::getRelationshipName()])) {
                $tabs[] = $manager;
            }
        }

        $this->check($resource, $tabs, $resources ?? app(Resources::class));

        return $this->resolved[$resource] = $tabs;
    }

    /**
     * The managers of the tabs, a group's members in place, in order.
     *
     * @param  list<class-string<RelationManager>|RelationGroup>  $tabs
     * @return list<class-string<RelationManager>>
     */
    public static function managersOf(array $tabs): array
    {
        $managers = [];

        foreach ($tabs as $tab) {
            foreach ($tab instanceof RelationGroup ? $tab->managers : [$tab] as $manager) {
                $managers[] = $manager;
            }
        }

        return $managers;
    }

    /**
     * A listed manager class, refusing anything that is no manager.
     *
     * @return class-string<RelationManager>
     *
     * @throws ResourceRegistrationException
     */
    private function managerOf(Resource $resource, mixed $manager): string
    {
        if (! is_string($manager) || ! is_subclass_of($manager, RelationManager::class)) {
            $name = is_string($manager) ? $manager : get_debug_type($manager);

            throw new ResourceRegistrationException("The relation manager [{$name}] of the resource [{$resource->key()}] is not a ".RelationManager::class.': list a manager class or a RelationGroup in getRelations().');
        }

        return $manager;
    }

    /**
     * @param  list<class-string<RelationManager>|RelationGroup>  $tabs
     *
     * @throws ResourceRegistrationException
     */
    private function check(Resource $resource, array $tabs, Resources $resources): void
    {
        if ($tabs === []) {
            return;
        }

        $model = $resource->newModel();
        $seen = [];

        foreach (self::managersOf($tabs) as $manager) {
            $name = $manager::getRelationshipName();
            $where = "The relation manager [{$name}] of the resource [{$resource->key()}]";

            if (isset($seen[$name])) {
                throw new ResourceRegistrationException("{$where} is listed twice: a relationship has one manager per resource.");
            }

            $seen[$name] = true;

            $manager::prepareModel($model);

            try {
                $relation = method_exists($model, $name) || $model->relationResolver($model::class, $name) !== null ? $model->{$name}() : null;
            } catch (Throwable $exception) {
                throw new ResourceRegistrationException("{$where} cannot read the relation [{$name}] of the model [".$model::class.']: '.$exception->getMessage(), previous: $exception);
            }

            if (! $relation instanceof Relation) {
                throw new ResourceRegistrationException("{$where} needs the relation [{$name}] on the model [".$model::class.'], a method that returns an Eloquent relation.');
            }

            if (RelationKind::of($relation) === null) {
                throw new ResourceRegistrationException("{$where} manages a ".class_basename($relation).' relation: a manager takes hasMany, morphMany, belongsToMany, morphToMany or hasManyThrough (edit a belongsTo, hasOne or morphOne with a field of the form).');
            }

            $related = $relation->getRelated();
            $named = $manager::relatedResourceClass();

            if ($named !== null) {
                $registered = $resources->byClass($named);

                if ($registered === null) {
                    throw new ResourceRegistrationException("{$where} names the related resource [{$named}], which is not registered.");
                }

                if ($registered::getModel() !== $related::class) {
                    throw new ResourceRegistrationException("{$where} names the related resource [{$registered->key()}], whose model [".$registered::getModel().'] is not the relation\'s ['.$related::class.'].');
                }
            }

            $translatable = in_array(Translatable::class, class_uses_recursive($related), true);

            if ($manager::declaresForm() && $translatable) {
                throw new ResourceRegistrationException("{$where} declares its own form(), but its records are translatable: they are created and edited on their resource's pages. Remove form().");
            }

            $mode = $manager::forcedMode();

            if ($mode === RelationManagerMode::Modal && $translatable) {
                throw new ResourceRegistrationException("{$where} forces the dialog (\$mode = 'modal'), but its records are translatable: they are created and edited on their resource's pages. Remove \$mode.");
            }

            $relatedResource = $named !== null ? $resources->byClass($named) : $resources->forModel($related);

            if ($mode === RelationManagerMode::Modal && ! $manager::declaresForm() && $relatedResource !== null && ($lost = RelationManagerMode::onlyItsPagesSave($relatedResource)) !== null) {
                throw new ResourceRegistrationException("{$where} forces the dialog (\$mode = 'modal'), but {$lost}. Remove \$mode, or declare the manager's own form().");
            }

            if ($mode === RelationManagerMode::Pages && $relatedResource === null) {
                throw new ResourceRegistrationException("{$where} opens the related resource's pages (\$mode = 'pages'), but its related model has no resource. Remove \$mode, or register a resource for [".$related::class.'].');
            }
        }
    }
}
