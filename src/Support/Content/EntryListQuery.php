<?php

namespace Hata\Support\Content;

use Closure;
use Hata\Content\ContentType;
use Hata\Enums\EntryState;
use Hata\Models\Entry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Blocks list only; removed in roadmap item 7.
 *
 * The records of the Blocks list's block types (`forTypes()`) as it shows them, in one language or in all the site's:
 * a tab, a search and a sort, a flat list. The query count does not depend on the number of rows or of types: the
 * image, the author and the group's records are eager loaded with only the columns a row shows; a type with
 * taxonomies loads the rows' terms (one query more). A content type's list is the resource list (`ResourceListPage`,
 * its tree through `RecordTree`).
 */
final class EntryListQuery
{
    public const array TABS = ['all', 'published', 'drafts', 'scheduled', 'trash'];

    public const array SORTS = ['title', 'date'];

    /**
     * The columns a row needs: no body, excerpt or SEO texts.
     */
    private const array COLUMNS = [
        'id', 'entry_group_id', 'type', 'locale', 'parent_id', 'author_id', 'image_id', 'title', 'slug', 'path',
        'status', 'published_at', 'created_at', 'deleted_at',
    ];

    private string $tab = 'all';

    private ?string $search = null;

    private string $sort = 'date';

    /**
     * The sort of a registered column, set while `$sort` is its key.
     */
    private ?Closure $registered = null;

    /**
     * @var 'asc'|'desc'
     */
    private string $direction = 'desc';

    /**
     * The one type of the list, or null for a list of several.
     */
    private readonly ?ContentType $type;

    /**
     * @param  list<ContentType>  $types
     * @param  list<string>  $locales
     */
    private function __construct(private readonly array $types, private readonly string $locale, private readonly array $locales)
    {
        $this->type = count($types) === 1 ? $types[0] : null;
    }

    /**
     * The records of several types in one flat list (none: an empty list). An empty language means every language
     * in `$locales` (the site's, in their order).
     *
     * @param  list<ContentType>  $types
     * @param  list<string>  $locales
     */
    public static function forTypes(array $types, string $locale, array $locales = []): self
    {
        return new self($types, $locale, $locales);
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    private function ofTypes(Builder $query): Builder
    {
        return $this->type !== null
            ? $query->ofType($this->type->key())
            : $query->whereIn('type', array_map(fn (ContentType $type): string => $type->key(), $this->types));
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    private function inLanguages(Builder $query): Builder
    {
        return $this->locale !== '' ? $query->where('locale', $this->locale) : $query->whereIn('locale', $this->locales);
    }

    /**
     * An unknown tab is `all`.
     */
    public function tab(string $tab): self
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';

        return $this;
    }

    public function search(?string $term): self
    {
        $this->search = $term;

        return $this;
    }

    /**
     * An unknown sort keeps the default (newest first). A sort the page got from a registered column (`$registered`,
     * used when the key is not one of `SORTS`).
     *
     * @param  (Closure(Builder<Entry>, string): mixed)|null  $registered
     */
    public function sort(string $column, string $direction, ?Closure $registered = null): self
    {
        if (in_array($column, self::SORTS, true)) {
            $this->sort = $column;
            $this->registered = null;
        } elseif ($registered !== null) {
            $this->sort = $column;
            $this->registered = $registered;
        }

        $this->direction = $direction === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /**
     * @return Builder<Entry>
     */
    public function query(): Builder
    {
        $query = $this->ofTypes(Entry::query()->select(self::COLUMNS))
            ->with([
                'image' => fn (BelongsTo $image) => $image->select(['id', 'key', 'name', 'disk', 'thumb_path', 'kind', 'mime', 'version']),
                'author' => fn (BelongsTo $author) => $author->select(['id', 'name']),
                'groupRecords' => fn (HasMany $entries) => $entries->select(['id', 'entry_group_id', 'locale', 'title', 'status', 'published_at']),
            ])
            ->search($this->search);

        $registry = app(ContentTypes::class);

        if (array_any($this->types, fn (ContentType $type): bool => $registry->taxonomiesOf($type->key()) !== [])) {
            $query->with(['terms' => fn (BelongsToMany $terms) => $terms->select(['entries.id', 'entries.type', 'entries.title'])]);
        }

        return $this->order($this->scoped($query));
    }

    /**
     * One record as this list scopes its rows: the type (or types), the languages and the tab (the trash for `trash`), without
     * the search, the terms, the sort or the eager loads. A handler for a row loads its record through it.
     *
     * @return Builder<Entry>
     */
    public function recordQuery(): Builder
    {
        return $this->scoped($this->ofTypes(Entry::query()));
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    private function scoped(Builder $query): Builder
    {
        $this->inLanguages($query);

        match ($this->tab) {
            'published' => $query->inState(EntryState::Published),
            'drafts' => $query->inState(EntryState::Draft),
            'scheduled' => $query->inState(EntryState::Scheduled),
            'trash' => $query->onlyTrashed(),
            default => null,
        };

        return $query;
    }

    /**
     * @return LengthAwarePaginator<int, Entry>
     */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->query()->paginate($perPage);
    }

    /**
     * How many records of the type (or types) in the list's languages each tab holds, whatever the search: one query
     * of five scalar subqueries.
     *
     * @return array{all: int, published: int, drafts: int, scheduled: int, trash: int}
     */
    public function counts(): array
    {
        // Each tab's own query as a scalar subquery, so a state is defined once (Entry::scopeInState()) for the rows
        // and for their count, and each count reads the (type, locale, deleted_at, status, published_at) index.
        $base = fn (): Builder => $this->inLanguages($this->ofTypes(Entry::query()));
        $count = fn (Builder $query): QueryBuilder => $query->toBase()->selectRaw('count(*)');

        $row = DB::query()
            ->selectSub($count($base()), 'all_count')
            ->selectSub($count($base()->inState(EntryState::Published)), 'published_count')
            ->selectSub($count($base()->inState(EntryState::Draft)), 'drafts_count')
            ->selectSub($count($base()->inState(EntryState::Scheduled)), 'scheduled_count')
            ->selectSub($count($base()->onlyTrashed()), 'trash_count')
            ->first();

        return [
            'all' => (int) ($row->all_count ?? 0),
            'published' => (int) ($row->published_count ?? 0),
            'drafts' => (int) ($row->drafts_count ?? 0),
            'scheduled' => (int) ($row->scheduled_count ?? 0),
            'trash' => (int) ($row->trash_count ?? 0),
        ];
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    private function order(Builder $query): Builder
    {
        if ($this->tab === 'trash') {
            return $query->orderByDesc('deleted_at')->orderByDesc('id');
        }

        if ($this->registered !== null) {
            ($this->registered)($query, $this->direction);

            return $query->orderBy('id', $this->direction);
        }

        return $this->sort === 'title'
            ? $query->orderBy('title', $this->direction)->orderBy('id', $this->direction)
            : $query
                ->orderByRaw($this->direction === 'asc' ? 'coalesce(published_at, created_at) asc' : 'coalesce(published_at, created_at) desc')
                ->orderBy('id', $this->direction);
    }
}
