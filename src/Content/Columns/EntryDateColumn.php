<?php

namespace Hata\Content\Columns;

use Closure;
use Hata\Support\Database\ColumnsSql;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Builder;

/**
 * The publication date of a content type's list row (`ContentType::table()`, a type with the publication part): the
 * date it was published on, else the day it was made, sorted by the same (`coalesce(published_at, created_at)`), the
 * order such a type's list opens in. Drawn by `partials/admin/lists/columns/content/date`.
 */
final class EntryDateColumn extends ViewColumn
{
    public static function forList(): static
    {
        return self::make('date')->view('hata::partials.admin.lists.columns.content.date')->label('hata::content.list.columns.date')->sortable()->visibleFrom('lg');
    }

    protected function sort(): Closure
    {
        return function (Builder $query, string $direction): void {
            $model = $query->getModel();

            $query->orderBy(new ColumnsSql('coalesce(%s, %s)', [$model->qualifyColumn('published_at'), $model->qualifyColumn('created_at')]), $direction === 'desc' ? 'desc' : 'asc');
        };
    }
}
