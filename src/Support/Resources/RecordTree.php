<?php

namespace Hata\Support\Resources;

use Hata\Resources\Resource;
use Hata\Support\Database\ColumnsSql;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * The tree of a resource whose records form one (`Resource::treeRelation()`: a content type's `parent`, a site's
 * `publicAddress()->nestedIn()`), read from the stored `path` each record of a tree holds (`about/team` sits below
 * `about`): the list's tree order and depth, and the subtree the trash moves together. A record's descendants are
 * the records of its language (on a translatable resource) whose path starts with its own and `/`, within the
 * resource's `getEloquentQuery()`. Each method costs at most one query, whatever the size of the tree.
 */
final class RecordTree
{
    private function __construct(private readonly Resource $resource) {}

    /**
     * The tree of the resource, or null for a flat one. In memory.
     */
    public static function for(Resource $resource): ?self
    {
        return $resource->treeRelation() === null ? null : new self($resource);
    }

    /**
     * Depth-first order, one query and nothing per row: by path, with `/` read as a space, which sorts before `-` and
     * every letter and digit (a slug holds no space), so `about/team` comes right after `about` and before
     * `about-us`. On a translatable resource of a site with several languages, each language's tree in turn, in the
     * site's order of languages, unless the list shows one (`$oneLanguage`). The columns are qualified with the model's
     * table, so a filter or a query that joins another table holding a `path` or a `locale` leaves them unambiguous.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public function sort(Builder $query, bool $oneLanguage = false): Builder
    {
        $model = $query->getModel();
        $codes = $this->resource->isTranslatable() && ! $oneLanguage ? app(ContentLocales::class)->codes() : [];

        if (count($codes) > 1) {
            foreach ($codes as $code) {
                $query->orderBy(new ColumnsSql('case when %s = %s then 0 else 1 end', [$model->qualifyColumn('locale')], [$code]));
            }
        }

        return $query
            ->orderBy(new ColumnsSql("replace(%s, '/', ' ')", [$model->qualifyColumn('path')]))
            ->orderBy($model->getQualifiedKeyName());
    }

    /**
     * Each record's depth by key: 0 at the top of the tree, one more per level below. From the loaded paths, no query.
     *
     * @param  Collection<int, Model>  $records
     * @return array<int|string, int>
     */
    public function depths(Collection $records): array
    {
        $depths = [];

        foreach ($records as $record) {
            $depths[$record->getKey()] = substr_count((string) $record->getAttribute('path'), '/');
        }

        return $depths;
    }

    /**
     * The keys of the records below the record in its state: the live ones below a live record (what moving it to
     * the trash takes along), the trashed ones below a trashed record (what restoring or deleting it for good
     * concerns). One query; none for a record without a path.
     *
     * @return list<int|string>
     */
    public function descendantKeys(Model $record): array
    {
        $query = $this->descendants($record);

        if ($query === null) {
            return [];
        }

        /** @var list<int|string> */
        return $query->pluck($record->getQualifiedKeyName())->all();
    }

    /**
     * The query of the records below the record in its state (`descendantKeys()`), or null for a record without a
     * path.
     *
     * @return Builder<Model>|null
     */
    public function descendants(Model $record): ?Builder
    {
        $path = $record->getAttribute('path');

        if (! is_string($path) || $path === '') {
            return null;
        }

        return $this->inState($this->ofLanguage($record), $record)->where($record->qualifyColumn('path'), 'like', $path.'/%');
    }

    /**
     * The keys of the trashed records above the record (its parent, the parent's parent …), from the top down: what
     * restoring it brings back first. One query; none at the top of the tree.
     *
     * @return list<int|string>
     */
    public function trashedAncestorKeys(Model $record): array
    {
        $segments = explode('/', (string) $record->getAttribute('path'));
        $paths = [];

        for ($length = 1; $length < count($segments); $length++) {
            $paths[] = implode('/', array_slice($segments, 0, $length));
        }

        if ($paths === []) {
            return [];
        }

        /** @var list<int|string> */
        return RecordTrash::only($this->ofLanguage($record))
            ->whereIn($record->qualifyColumn('path'), $paths)
            ->orderBy($record->qualifyColumn('path'))
            ->pluck($record->getQualifiedKeyName())
            ->all();
    }

    /**
     * The resource's records in the record's language (every record of a resource without translations), trashed
     * ones included, the record itself left out.
     *
     * @return Builder<Model>
     */
    private function ofLanguage(Model $record): Builder
    {
        $query = $this->resource->recordQuery()->withoutGlobalScope(SoftDeletingScope::class)->whereKeyNot($record->getKey());

        return $this->resource->isTranslatable() ? $query->where($record->qualifyColumn('locale'), $record->getAttribute('locale')) : $query;
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function inState(Builder $query, Model $record): Builder
    {
        if (! $this->resource->trashes()) {
            return $query;
        }

        return RecordTrash::isTrashed($record) ? RecordTrash::only($query) : $query->whereNull(RecordTrash::column($record));
    }
}
