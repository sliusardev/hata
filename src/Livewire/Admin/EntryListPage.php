<?php

namespace Hata\Livewire\Admin;

use Hata\Livewire\Admin\Concerns\ListsEntries;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryListQuery;
use Hata\Support\Content\HomePage;
use Hata\Support\Content\Types\PagesType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The list of one content type's records: what every list of records has (`ListsEntries`: tabs, search, the language
 * filter, sorting, the row actions, bulk selection and the trash), the tree of a hierarchical type, the filters by the
 * type's taxonomies and the home page's badge. The page `hata::admin.content.index` extends it and holds the
 * markup (decision 32: a class, so PHPStan analyses it).
 *
 * @property-read ContentType $contentType
 * @property-read array<string, ContentType> $taxonomies
 * @property-read array<string, list<array{id: int, label: string}>> $termFilterOptions
 * @property-read EntryListQuery $listQuery
 * @property-read LengthAwarePaginator<int, Entry> $entries
 */
abstract class EntryListPage extends Component
{
    use ListsEntries;
    use WithPagination;

    /**
     * How many terms the filter of one taxonomy offers.
     */
    public const int TERM_FILTER_OPTIONS = 300;

    #[Locked]
    public string $type = '';

    /**
     * The term the list is narrowed to in each taxonomy of the type: taxonomy key => term id (`?term[categories]=5`).
     * A taxonomy without a choice has no key.
     *
     * @var array<string, string>
     */
    #[Url(as: 'term', except: [])]
    public array $termFilter = [];

    public function mount(string $type): void
    {
        $this->type = $type;

        // A block type has no list of its own: the Blocks page lists it (and checks the permissions), in the same view
        // (the address parameters both lists have; the Blocks page settles their values as for any address).
        if ($this->contentType instanceof BlockType) {
            $this->redirect($this->contentType->adminListUrl(array_filter([
                'tab' => $this->tab === 'all' ? '' : $this->tab,
                'q' => $this->search,
                'locale' => $this->locale,
                'sort' => $this->sort,
                'dir' => $this->dir,
            ], fn (string $value): bool => $value !== '')));

            return;
        }

        $this->authorizeList();
        $this->mountList();
        $this->termFilter = $this->validTerms($this->termFilter);
    }

    /**
     * A term chosen in one language means nothing in another.
     */
    protected function languageChanged(): void
    {
        $this->termFilter = [];
        unset($this->termFilterOptions);
    }

    public function updatedTermFilter(): void
    {
        $this->termFilter = $this->validTerms($this->termFilter);
        $this->selected = [];
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->termFilter = [];
        $this->filters = [];
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * The taxonomies of the list's type that are on, by key (none for a taxonomy or a type without any).
     *
     * @return array<string, ContentType>
     */
    #[Computed]
    public function taxonomies(): array
    {
        $types = app(ContentTypes::class);

        return array_filter($types->taxonomiesOf($this->type), fn (ContentType $taxonomy): bool => $types->isActive($taxonomy->key()));
    }

    /**
     * The terms each taxonomy's filter offers, by taxonomy key: the live terms of the listed languages in tree order,
     * each with its language code while every language is listed. One query per taxonomy that has a filter, at most
     * `TERM_FILTER_OPTIONS` terms each.
     *
     * @return array<string, list<array{id: int, label: string}>>
     */
    #[Computed]
    public function termFilterOptions(): array
    {
        // Only the taxonomies that want a filter (ContentType::hasListFilter()).
        $options = array_fill_keys(array_keys(array_filter($this->taxonomies, fn (ContentType $taxonomy): bool => $taxonomy->hasListFilter())), []);

        if ($options === []) {
            return [];
        }

        // A query per taxonomy, each with its own limit, so a large one never crowds another out.
        foreach (array_keys($options) as $key) {
            $terms = Entry::query()
                ->ofType($key)
                ->whereIn('locale', $this->listedLocales())
                ->orderBy('locale')
                ->orderByRaw("replace(path, '/', ' ') asc")
                ->limit(self::TERM_FILTER_OPTIONS)
                ->get(['id', 'type', 'locale', 'title', 'path']);

            foreach ($terms as $term) {
                $options[$key][] = [
                    'id' => $term->id,
                    'label' => str_repeat("\u{00A0}\u{00A0}", min($term->depth(), 6)).$term->title.($this->locale === '' && $this->multilingual ? ' ('.mb_strtoupper($term->locale).')' : ''),
                ];
            }
        }

        return array_filter($options);
    }

    /**
     * The choices that are a live term of their own taxonomy (one query for all of them); anything else is dropped.
     *
     * @param  array<array-key, mixed>  $given
     * @return array<string, string>
     */
    protected function validTerms(array $given): array
    {
        $wanted = [];

        foreach ($this->taxonomies as $key => $taxonomy) {
            $id = $given[$key] ?? '';

            if ($taxonomy->hasListFilter() && is_string($id) && ctype_digit($id)) {
                $wanted[$key] = (int) $id;
            }
        }

        if ($wanted === []) {
            return [];
        }

        $types = Entry::query()->whereKey(array_values($wanted))->pluck('type', 'id');

        return array_map(strval(...), array_filter($wanted, fn (int $id, string $key): bool => ($types[$id] ?? null) === $key, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * The type is on and the user may list it: checked on mount and again before a registered action runs.
     */
    protected function authorizeList(): void
    {
        abort_unless(app(ContentTypes::class)->isActive($this->type), 404);

        $this->authorize('viewAny', [Entry::class, $this->type]);
    }

    protected function listContext(): ListContext
    {
        return new ListContext('content.'.$this->contentType->key(), $this->contentType, $this->tab);
    }

    /**
     * @return array<string, ContentType>
     */
    protected function listedTypes(): array
    {
        return [$this->type => $this->contentType];
    }

    #[Computed]
    public function contentType(): ContentType
    {
        return app(ContentTypes::class)->get($this->type);
    }

    #[Computed]
    public function listQuery(): EntryListQuery
    {
        return EntryListQuery::for($this->contentType, $this->locale, $this->listedLocales())
            ->tab($this->tab)
            ->search($this->search)
            ->terms(array_map(intval(...), $this->termFilter))
            ->sort($this->sortColumn(), $this->sortDirection(), $this->registeredSort($this->sortColumn()));
    }

    /**
     * @return LengthAwarePaginator<int, Entry>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return $this->applyFilters($this->applyColumnLoads($this->listQuery->query()))->paginate($this->contentType->perPage());
    }

    /**
     * The group of the chosen home page when this list is the pages type, else null: one query per render, for the
     * badge on the rows.
     */
    #[Computed]
    public function homeGroupId(): ?int
    {
        return $this->type === PagesType::KEY ? app(HomePage::class)->groupId() : null;
    }

    public function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->termFilter !== [] || $this->hasListFilterValue();
    }
}
