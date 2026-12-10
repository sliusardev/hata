<?php

namespace Hata\Support\Resources;

use Hata\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * The trash of a resource with one (a `SoftDeletes` model, `Resource::trashes()`): its column, its query and whether
 * a record is in it. No query of its own.
 *
 * @internal
 */
final class RecordTrash
{
    /**
     * The model's qualified "deleted at" column (`deleted_at` unless the model names another).
     */
    public static function column(Model $model): string
    {
        return method_exists($model, 'getQualifiedDeletedAtColumn') ? (string) $model->getQualifiedDeletedAtColumn() : $model->qualifyColumn('deleted_at');
    }

    /**
     * The query narrowed to the records in the trash (`onlyTrashed()`, spelled out for any builder).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function only(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull(self::column($query->getModel()));
    }

    /**
     * The resource's records in the trash, within its `getEloquentQuery()`: the Trash tab's query.
     *
     * @return Builder<Model>
     */
    public static function of(Resource $resource): Builder
    {
        return self::only($resource->getEloquentQuery());
    }

    public static function isTrashed(Model $record): bool
    {
        return method_exists($record, 'trashed') && $record->trashed();
    }
}
