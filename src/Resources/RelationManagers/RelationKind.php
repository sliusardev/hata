<?php

namespace Hata\Resources\RelationManagers;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The kinds of relation a relation manager takes: the managed ones (`hasMany`, `morphMany`, `belongsToMany`,
 * `morphToMany`) and the read-only `hasManyThrough`. The kind decides the manager's automatic actions.
 */
enum RelationKind: string
{
    case HasMany = 'hasMany';
    case MorphMany = 'morphMany';
    case BelongsToMany = 'belongsToMany';
    case MorphToMany = 'morphToMany';
    case HasManyThrough = 'hasManyThrough';

    /**
     * The kind of a relation, or null for one a manager does not take (`belongsTo`, `hasOne`, `morphOne`, …).
     * `MorphToMany` comes before `BelongsToMany`, which it extends.
     *
     * @param  Relation<*, *, *>  $relation
     */
    public static function of(Relation $relation): ?self
    {
        return match (true) {
            $relation instanceof MorphMany => self::MorphMany,
            $relation instanceof HasMany => self::HasMany,
            $relation instanceof MorphToMany => self::MorphToMany,
            $relation instanceof BelongsToMany => self::BelongsToMany,
            $relation instanceof HasManyThrough => self::HasManyThrough,
            default => null,
        };
    }

    /**
     * Whether the relation's records are shared through a pivot table (`attach`, `detach`).
     */
    public function isManyToMany(): bool
    {
        return $this === self::BelongsToMany || $this === self::MorphToMany;
    }
}
