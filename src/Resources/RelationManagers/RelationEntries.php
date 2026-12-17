<?php

namespace Hata\Resources\RelationManagers;

use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\BulkActions;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Tables\Columns\Column;
use Hata\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * A relation manager's own columns, filters, record and bulk actions, before its target's registry entries: its
 * `table()` and `filters()` when it declares them, else the related resource's as the resource's own targets leave them
 * (`TargetedRegistry::resolveLinks()`: its declared entries and a module's on `resources.<related key>`, never those of
 * `resources.*` or `content.*`, whose Edit, Delete and status columns the manager's own actions replace).
 *
 * On a `hasMany` or `morphMany` manager, a column (`maker.name`) or a filter (`maker`, `maker_id`) that points back to
 * the parent through the inverse relation always shows the same parent, so it is left out unless the manager keeps it
 * (`$hidesInverseRelation = false`). The inverse is a relation of the related model declared with a `BelongsTo` or
 * `MorphTo` return type over the manager's foreign key (and morph type); a method without that return type is never
 * called.
 *
 * Code only, no query; compiled once per manager instance.
 *
 * @internal
 */
final class RelationEntries
{
    /**
     * @param  list<Column|TableColumn>  $table  the manager's `table()`
     * @param  list<Filter>  $filters  the manager's `filters()`
     * @param  Relation<Model, Model, mixed>  $relation  the manager's relation
     * @param  list<RowAction>  $actions  the manager's own record actions (`HasRelationActions`), before the related resource's
     * @param  list<BulkAction>  $bulk  the manager's own bulk actions, before the related resource's
     * @return array{columns: list<TableColumn>, filters: list<TableFilter>, actions: list<RowAction>, bulk: list<BulkAction>}
     */
    public static function compile(RelationManager $manager, ?Resource $related, Relation $relation, array $table, array $filters, bool $hidesInverse, array $actions = [], array $bulk = []): array
    {
        $links = $related === null ? [] : self::linksOf($related);
        $columns = [];
        $ownFilters = [];

        foreach ($table as $index => $column) {
            $order = ($index + 1) * 10;
            $columns[] = match (true) {
                $column instanceof TableColumn => $column->with(order: $order),
                $related !== null => $column->toTableColumn($related, $order),
                default => Column::forTable([$column])[0]->with(order: $order),
            };
        }

        foreach ($filters as $index => $filter) {
            $ownFilters[] = $filter->toTableFilter($related ?? $manager, ($index + 1) * 10);
        }

        $columns = $columns !== [] || $links === [] ? $columns : app(TableColumns::class)->resolveLinks($links)->all();
        $ownFilters = $ownFilters !== [] || $links === [] ? $ownFilters : app(TableFilters::class)->resolveLinks($links)->all();

        if ($hidesInverse) {
            $inverse = self::inverseNames($relation);

            if ($inverse !== []) {
                $columns = array_values(array_filter($columns, fn (TableColumn $column): bool => ! isset($inverse[explode('.', $column->key)[0]])));
                $ownFilters = array_values(array_filter($ownFilters, fn (TableFilter $filter): bool => ! isset($inverse[$filter->key])));
            }
        }

        return [
            'columns' => $columns,
            'filters' => $ownFilters,
            'actions' => [...$actions, ...($links === [] ? [] : app(RowActions::class)->resolveLinks($links)->all())],
            'bulk' => [...$bulk, ...($links === [] ? [] : app(BulkActions::class)->resolveLinks($links)->all())],
        ];
    }

    /**
     * The related resource's own targets, from the widest to the narrowest, without the ones every resource or content
     * list answers (`resources.*`, `content.*`): `resources.machines`; a content type's group and its own.
     *
     * @return list<string>
     */
    public static function linksOf(Resource $related): array
    {
        return array_reverse(array_values(array_filter($related->targets(), fn (string $target): bool => ! str_ends_with($target, '.*'))));
    }

    /**
     * The names that lead back to the parent on a `hasMany` or `morphMany` relation: the foreign key (and morph type)
     * and every inverse relation of the related model, keyed by name; none on another kind.
     *
     * @param  Relation<Model, Model, mixed>  $relation
     * @return array<string, true>
     */
    private static function inverseNames(Relation $relation): array
    {
        if (! $relation instanceof HasOneOrMany) {
            return [];
        }

        $related = $relation->getRelated();
        $foreignKey = $relation->getForeignKeyName();
        $morphType = $relation instanceof MorphOneOrMany ? $relation->getMorphType() : null;
        $names = [$foreignKey => true];

        if ($morphType !== null) {
            $names[$morphType] = true;
        }

        // the model's own methods only: Eloquent's are never a relation of the model
        foreach ((new ReflectionClass($related))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (! str_starts_with($method->getDeclaringClass()->getName(), 'Illuminate\\') && self::leadsBack($related, $method, $relation, $foreignKey, $morphType)) {
                $names[$method->getName()] = true;
            }
        }

        return $names;
    }

    /**
     * Whether the related model's method is the inverse relation: declared to return a `BelongsTo` over the same
     * foreign key to the parent's model, or a `MorphTo` over the same morph pair.
     *
     * @param  HasOneOrMany<Model, Model, mixed>  $relation
     */
    private static function leadsBack(Model $related, ReflectionMethod $reflection, HasOneOrMany $relation, string $foreignKey, ?string $morphType): bool
    {
        $method = $reflection->getName();
        $type = $reflection->getReturnType();

        if (! $type instanceof ReflectionNamedType || $reflection->getNumberOfRequiredParameters() > 0 || $reflection->isStatic() || ! $reflection->isPublic()) {
            return false;
        }

        $class = $type->getName();
        $wanted = $morphType !== null ? MorphTo::class : BelongsTo::class;

        if (! is_a($class, $wanted, true)) {
            return false;
        }

        try {
            $inverse = $related->{$method}();
        } catch (Throwable) {
            return false;
        }

        if ($morphType !== null) {
            return $inverse instanceof MorphTo && $inverse->getForeignKeyName() === $foreignKey && $inverse->getMorphType() === $morphType;
        }

        return $inverse instanceof BelongsTo
            && ! $inverse instanceof MorphTo
            && $inverse->getForeignKeyName() === $foreignKey
            && $inverse->getRelated()::class === $relation->getParent()::class;
    }
}
