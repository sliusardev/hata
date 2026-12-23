<?php

namespace Hata\Support\Resources;

use Closure;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The rows a group of translations holds together (`HasManyRepeater::sharedByTranslations()`). They hang on the group's
 * column, which no foreign key can cascade from, so Hata removes them with the group's last record deleted for good,
 * and keeps the group as it is. Both hold for the table, not for one resource: another resource over the same records,
 * which does not show the rows, guards them too.
 */
final class SharedRows
{
    /**
     * The shared rows of the resource's records, as any registered resource over the same table declares them, each with
     * the model whose relation they are. In memory; a content type has none (its form refuses a relationship).
     *
     * @return list<array{model: Model, field: HasManyRepeater}>
     */
    public static function of(Resource $resource): array
    {
        if ($resource->isGroup() || $resource->kind() === ResourceKind::Content || ! $resource->isTranslatable()) {
            return [];
        }

        $table = self::tableOf($resource->newModel());
        $found = [];

        foreach ([$resource, ...array_values(app(Resources::class)->all())] as $other) {
            if ($other->isGroup() || $other->kind() === ResourceKind::Content || ! $other->isTranslatable()) {
                continue;
            }

            $model = $other->newModel();

            if (self::tableOf($model) !== $table) {
                continue;
            }

            foreach (ResourceForm::for($other)->inlineChildren() as $field) {
                if ($field->isSharedByTranslations) {
                    $found[$model::class.'|'.$field->relation] = ['model' => $model, 'field' => $field];
                }
            }
        }

        return array_values($found);
    }

    /**
     * What the rows held when the form read them, to tell a change made meanwhile: their ids, values and order. A number
     * and its text are the same, and so are null and an empty text (the browser sends either).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function fingerprint(array $rows): string
    {
        array_walk_recursive($rows, function (mixed &$value): void {
            $value = (string) (is_scalar($value) ? $value : '');
        });

        return hash('xxh128', (string) json_encode($rows, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Locks every record of the groups these records belong to, in key order as every save does, before one of them is
     * locked alone: a delete and a save of one group then wait for each other. Nothing for records without shared rows.
     * Two queries.
     *
     * @param  list<int|string>  $keys
     */
    public static function lockGroupsOf(Resource $resource, array $keys): void
    {
        if ($keys === [] || self::of($resource) === []) {
            return;
        }

        self::lock($resource->newModel(), self::groupsOf($resource->newModel(), $keys));
    }

    /**
     * To be called inside the transaction before the records of these keys are deleted for good (not moved to the
     * trash): locks their groups, and the closure it returns runs once they are gone and deletes the rows of the groups
     * left without a record, a trashed one counted as one. Null, with no query, for records without shared rows. Two
     * queries, then one for the groups that remain and one per relation; without the child models' events, as a row
     * removed in the form.
     *
     * @param  list<int|string>  $keys
     * @return (Closure(): void)|null
     */
    public static function leavingWith(Resource $resource, array $keys): ?Closure
    {
        $shared = $keys === [] ? [] : self::of($resource);

        if ($shared === []) {
            return null;
        }

        $model = $resource->newModel();
        $groups = self::groupsOf($model, $keys);
        self::lock($model, $groups);

        return function () use ($shared, $model, $groups): void {
            // a locking read: the rows as they are now, not as MySQL's snapshot of this transaction holds them
            $empty = array_values(array_diff($groups, self::lock($model, $groups)));

            if ($empty === []) {
                return;
            }

            foreach ($shared as ['model' => $owner, 'field' => $field]) {
                $relation = Relation::noConstraints(fn () => $field->relationOf($owner));

                $relation->getQuery()->withoutGlobalScopes()->whereIn($relation->getQualifiedForeignKeyName(), $empty)->toBase()->delete();
            }
        };
    }

    /**
     * @param  list<int|string>  $keys
     * @return list<mixed>
     */
    private static function groupsOf(Model $model, array $keys): array
    {
        return array_values($model->newQueryWithoutScopes()->whereKey($keys)->toBase()->pluck(TranslationGroup::column($model))->unique()->all());
    }

    /**
     * @param  list<mixed>  $groups
     * @return list<mixed> the groups that have a record
     */
    private static function lock(Model $model, array $groups): array
    {
        $column = TranslationGroup::column($model);

        return array_values($model->newQueryWithoutScopes()->whereIn($column, $groups)->orderBy($model->getKeyName())->lockForUpdate()->toBase()->pluck($column)->unique()->all());
    }

    private static function tableOf(Model $model): string
    {
        return $model->getConnection()->getName().'|'.$model->getTable();
    }
}
