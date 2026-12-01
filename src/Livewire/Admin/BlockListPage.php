<?php

namespace Hata\Livewire\Admin;

use Hata\Blocks\BlockPositions;
use Hata\Livewire\Admin\Concerns\ListsEntries;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryListQuery;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The "All blocks" tab of the Blocks page (`/admin/blocks`): the records of every active block type the user may
 * view in one flat list, narrowed by type (`?type=`), position (`?position=`), language and search, with the content
 * list's tabs, row actions, bulk actions and trash (`ListsEntries`), each action authorized by the record's own type.
 * Registered list entries are those of the target `content.@blocks` (and `content.*`); the `ListContext` has no single
 * type and names the listed block types. The page `hata::admin.blocks.index` extends it and holds the markup
 * (decision 32: a class, so PHPStan analyses it).
 *
 * @property-read array<string, ContentType> $blockTypes
 * @property-read list<ContentType> $creatableTypes
 * @property-read array<string, string> $positionOptions
 * @property-read EntryListQuery $listQuery
 * @property-read LengthAwarePaginator<int, Entry> $entries
 */
abstract class BlockListPage extends Component
{
    use ListsEntries;
    use WithPagination;

    /**
     * The position filter's value for blocks placed nowhere (a theme's position key never starts with `_`).
     */
    public const string POSITION_NONE = '_none';

    /**
     * The position filter's value for blocks whose stored position the theme in use lacks.
     */
    public const string POSITION_OTHER = '_other';

    public const int PER_PAGE = 20;

    /**
     * The block type the list is narrowed to; empty means every block type the user may view.
     */
    #[Url(except: '')]
    public string $type = '';

    /**
     * A position key of the theme in use, `POSITION_NONE` or `POSITION_OTHER`; empty means any.
     */
    #[Url(except: '')]
    public string $position = '';

    public function mount(): void
    {
        $this->authorizeList();
        $this->mountList();
        $this->type = $this->validType($this->type);
        $this->position = $this->validPosition($this->position);
    }

    public function updatedType(): void
    {
        $this->type = $this->validType($this->type);
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedPosition(): void
    {
        $this->position = $this->validPosition($this->position);
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * The type stays: it is what the list is about, as a content type is on its own list.
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->position = '';
        $this->filters = [];
        $this->selected = [];
        $this->resetPage();
    }

    public function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->position !== '' || $this->hasListFilterValue();
    }

    /**
     * The active block types the user may view, by key, in the registry's order: what the page may list. Asked once
     * per request.
     *
     * @return array<string, ContentType>
     */
    #[Computed]
    public function blockTypes(): array
    {
        $user = Auth::user();
        $types = [];

        foreach (app(ContentTypes::class)->blocks() as $type) {
            if ($user?->can('viewAny', [Entry::class, $type->key()])) {
                $types[$type->key()] = $type;
            }
        }

        return $types;
    }

    /**
     * The active block types the user may create, the one the list is narrowed to first.
     *
     * @return list<ContentType>
     */
    #[Computed]
    public function creatableTypes(): array
    {
        $user = Auth::user();
        $types = array_filter(app(ContentTypes::class)->blocks(), fn (ContentType $type): bool => (bool) $user?->can('create', [Entry::class, $type->key()]));

        usort($types, fn (ContentType $a, ContentType $b): int => ($b->key() === $this->type) <=> ($a->key() === $this->type));

        return $types;
    }

    /**
     * The position filter's options, value => label: the theme's positions by label, then "Not placed" and "Not in
     * this theme".
     *
     * @return array<string, string>
     */
    #[Computed]
    public function positionOptions(): array
    {
        // `+`, not a spread: a numeric key ('2024') is an int array key and a spread would renumber it
        return app(BlockPositions::class)->labels() + [
            self::POSITION_NONE => __('hata::blocks.list.position_none'),
            self::POSITION_OTHER => __('hata::blocks.list.position_other'),
        ];
    }

    /**
     * What "Empty the trash" acts on, for its dialog: the trash of the listed types the user may delete, in the
     * listed languages, everything in it (as the content list's, it ignores the search, and here the position too:
     * the count says the same).
     */
    public function emptyTrashScope(): string
    {
        $types = implode(', ', array_map(fn (ContentType $type): string => $type->pluralLabel(), $this->typesAllowed('delete')));
        $language = $this->locale !== '' ? app(ContentLocales::class)->language($this->locale)->native : null;

        return $language === null
            ? __('hata::blocks.list.empty_scope_all', ['types' => $types])
            : __('hata::blocks.list.empty_scope', ['types' => $types, 'language' => $language]);
    }

    /**
     * The narrowed type alone, or every block type the user may view.
     *
     * @return array<string, ContentType>
     */
    protected function listedTypes(): array
    {
        $types = $this->blockTypes;

        return $this->type !== '' && isset($types[$this->type]) ? [$this->type => $types[$this->type]] : $types;
    }

    /**
     * The user may view an active block type: checked on mount and again before a registered action runs.
     */
    protected function authorizeList(): void
    {
        abort_if($this->blockTypes === [], 403);
    }

    protected function listContext(): ListContext
    {
        return new ListContext('content.@blocks', null, $this->tab, array_values($this->listedTypes()));
    }

    #[Computed]
    public function listQuery(): EntryListQuery
    {
        return EntryListQuery::forTypes(array_values($this->listedTypes()), $this->locale, $this->listedLocales())
            ->tab($this->tab)
            ->search($this->search)
            ->sort($this->sortColumn(), $this->sortDirection(), $this->registeredSort($this->sortColumn()));
    }

    /**
     * @return LengthAwarePaginator<int, Entry>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return $this->applyFilters($this->applyColumnLoads($this->inPosition($this->listQuery->query())))->paginate(self::PER_PAGE);
    }

    /**
     * Narrows the rows by the position filter: a subquery on `block_placements`, no query of its own.
     *
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    private function inPosition(Builder $query): Builder
    {
        if ($this->position === '') {
            return $query;
        }

        $placed = fn (QueryBuilder $placement): QueryBuilder => $placement
            ->selectRaw('1')
            ->from('block_placements')
            ->whereColumn('block_placements.entry_group_id', 'entries.entry_group_id')
            ->whereNotNull('block_placements.position');

        return match ($this->position) {
            self::POSITION_NONE => $query->whereNotExists($placed),
            self::POSITION_OTHER => $query->whereExists(fn (QueryBuilder $placement) => $placed($placement)
                ->whereNotIn('block_placements.position', array_map(strval(...), array_keys(app(BlockPositions::class)->labels())))),
            default => $query->whereExists(fn (QueryBuilder $placement) => $placed($placement)->where('block_placements.position', $this->position)),
        };
    }

    private function validType(string $key): string
    {
        return isset($this->blockTypes[$key]) ? $key : '';
    }

    private function validPosition(string $value): string
    {
        return array_key_exists($value, $this->positionOptions) ? $value : '';
    }
}
