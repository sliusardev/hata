<?php

namespace Hata\Support\Resources;

use Closure;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The rows a group of translations holds together (`HasManyRepeater::sharedByTranslations()`) when its records are
 * deleted for good: they hang on the group's column, which no foreign key can cascade from, so Hata removes them with
 * the group's last record.
 */
final class SharedRows
{
    /**
     * To be called inside the transaction before the records of these keys are deleted for good (not moved to the
     * trash): the closure it returns runs once they are gone and deletes the rows of the groups left without a record,
     * a trashed one counted as one. Null, with no query, for a resource whose form shares no rows. One query for the
     * groups, then one for those that remain and one per relation; without the child models' events, as a row removed
     * in the form.
     *
     * @param  list<int|string>  $keys
     * @return (Closure(): void)|null
     */
    public static function leavingWith(Resource $resource, array $keys): ?Closure
    {
        $fields = $resource->isTranslatable()
            ? array_filter(ResourceForm::for($resource)->inlineChildren(), fn (HasManyRepeater $field): bool => $field->isSharedByTranslations)
            : [];

        if ($fields === [] || $keys === []) {
            return null;
        }

        $model = $resource->newModel();
        $column = TranslationGroup::column($model);
        $groups = $model->newQueryWithoutScopes()->whereKey($keys)->toBase()->distinct()->pluck($column)->all();

        return function () use ($fields, $model, $column, $groups): void {
            $remaining = $model->newQueryWithoutScopes()->whereIn($column, $groups)->toBase()->distinct()->pluck($column)->all();
            $empty = array_values(array_diff($groups, $remaining));

            if ($empty === []) {
                return;
            }

            foreach ($fields as $field) {
                $relation = Relation::noConstraints(fn () => $field->relationOf($model));

                $relation->getQuery()->withoutGlobalScopes()->whereIn($relation->getQualifiedForeignKeyName(), $empty)->toBase()->delete();
            }
        };
    }
}
