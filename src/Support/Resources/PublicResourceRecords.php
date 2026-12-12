<?php

namespace Hata\Support\Resources;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Database\NullsLast;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The public records of a resource a page shows beside its own, behind the theme helper `resource_records()` ("the
 * latest items" on the home page, a category's items in a menu): the resource's public records
 * (`getPublicEloquentQuery()`, or those filed under a record) in the page's language, with an address (a resource
 * with public pages only: another's records are the admin's), in its `defaultSort()`, their image loaded
 * (`ResourceImages`). One query for the records and one for the images, each answer remembered for the request, so a
 * view may ask twice. Also the ordering and the narrowing `ResourcePage`'s lists share (`inLanguage()`). Scoped: one
 * instance per request.
 */
final class PublicResourceRecords
{
    /**
     * The most records one call holds, so a call without a limit never loads a whole table.
     */
    public const int MAX = 200;

    /** @var array<string, Collection<int, Model>> */
    private array $lists = [];

    public function __construct(
        private readonly Resources $resources,
        private readonly ContentLocales $locales,
        private readonly ResourceImages $images,
    ) {}

    /**
     * The public records of the resource in the page's language, at most `$limit` (MAX without one). `$under` keeps
     * those filed under that record: a record of the same resource gives its tree children
     * (`getPublicChildrenQuery()`), a record of the resource it sits `under()` the records its resource files there
     * (`getPublicRecordsQuery()`, when that is this resource's; else those filed through this resource's own
     * relation). Empty for a key no resource has, a record it is not filed under, or a limit below 1. `$latest` orders
     * them newest first instead of in `defaultSort()` (`latest()`).
     *
     * @return Collection<int, Model>
     *
     * @throws InvalidArgumentException for a resource without public pages, whose records are the admin's only
     */
    public function list(string $key, ?int $limit = null, ?Model $under = null, bool $latest = false): Collection
    {
        $resource = $this->resources->find($key);

        if ($resource !== null && $this->resources->address($resource) === null) {
            throw new InvalidArgumentException("resource_records() lists the records of a resource with public pages, and the resource [{$key}] has none: give it a publicAddress().");
        }

        $query = $resource === null ? null : ($under === null ? $resource->getPublicEloquentQuery() : $this->under($resource, $under));

        if ($resource === null || $query === null || ($limit !== null && $limit < 1)) {
            return new Collection;
        }

        $locale = $this->locales->current()->code;
        $limit = max(1, min($limit ?? self::MAX, self::MAX));
        $cacheKey = implode('|', [$key, $locale, $limit, $under === null ? '' : $under::class.':'.$under->getKey(), $latest ? 'latest' : '']);

        if (! isset($this->lists[$cacheKey])) {
            $records = self::inLanguage($resource, $query, $locale, $latest)->limit($limit)->get();
            $this->images->load([[$resource, $records]]);
            $this->lists[$cacheKey] = $records;
        }

        return $this->lists[$cacheKey];
    }

    /**
     * The query narrowed to the language (a resource with translations), to the records with an address (a resource
     * with public pages: a row written before its path, by an import or an `insert()`, has none) and ordered
     * (`ordered()`, or `latest()` with `$latest`).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function inLanguage(Resource $resource, Builder $query, string $locale, bool $latest = false): Builder
    {
        $model = $query->getModel();

        return ($latest ? self::latest($resource, $query) : self::ordered($resource, $query))
            ->when($resource->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
            ->when($resource->hasPublicPages(), fn (Builder $query) => self::withAddress($query));
    }

    /**
     * Only the records with an address, and only the model's own columns (`ownColumns()`).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function withAddress(Builder $query): Builder
    {
        return self::ownColumns($query)->whereNotNull($query->getModel()->qualifyColumn('path'));
    }

    /**
     * A query that selects nothing of its own (or a bare `select('*')`) selects `<table>.*`: a site's public query may join another table (to
     * narrow by it), and a bare `*` would then bring that table's `id`, `path` or `translation_group` too, overwriting
     * the record's, or, in a subquery, repeating a column name (MySQL refuses it, PostgreSQL finds it ambiguous). A
     * query with columns of its own is left as it is.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function ownColumns(Builder $query): Builder
    {
        return in_array($query->getQuery()->columns, [null, ['*']], true) ? $query->select($query->getModel()->qualifyColumn('*')) : $query;
    }

    /**
     * In the resource's `defaultSort()`, its key breaking ties.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function ordered(Resource $resource, Builder $query): Builder
    {
        $model = $query->getModel();
        [$column, $direction] = $resource->defaultSort();

        $query->orderBy(str_contains($column, '.') ? $column : $model->qualifyColumn($column), $direction);

        return $column === $model->getKeyName() ? $query : $query->orderBy($model->getQualifiedKeyName());
    }

    /**
     * Newest first: by `published_at` for a `Publishable` model, else by the creation date for a model with
     * timestamps (rows without one last, on every database), then by the key, descending.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function latest(Resource $resource, Builder $query): Builder
    {
        $model = $query->getModel();
        $column = match (true) {
            $resource->publishes() => 'published_at',
            $model->usesTimestamps() && $model->getCreatedAtColumn() !== null => $model->getCreatedAtColumn(),
            default => null,
        };

        if ($column !== null) {
            NullsLast::orderByDesc($query, $model->qualifyColumn($column));
        }

        return $query->orderByDesc($model->getQualifiedKeyName());
    }

    /**
     * The resource's public records filed under the record, or null when the resource files none there. In memory.
     *
     * @return Builder<Model>|null
     */
    private function under(Resource $resource, Model $parent): ?Builder
    {
        $parentResource = $this->resources->forModel($parent);

        if ($parentResource === null) {
            return null;
        }

        if ($parentResource->key() === $resource->key()) {
            return $resource->getPublicChildrenQuery($parent);
        }

        $query = $parentResource->getPublicRecordsQuery($parent);

        if ($query !== null && $query->getModel()::class === $resource::getModel()) {
            return $query;
        }

        $address = $this->resources->address($resource);

        return $address?->parentResource() === $parentResource::class && $address->parentRelation() !== null
            ? $resource->getPublicEloquentQuery()->whereBelongsTo($parent, $address->parentRelation())
            : null;
    }
}
