<?php

namespace Hata\Livewire\Admin\Concerns;

use Flux\Flux;
use Hata\Actions\Content\BulkEntries;
use Hata\Actions\Content\DeleteEntry;
use Hata\Actions\Content\EmptyEntryTrash;
use Hata\Actions\Content\RestoreEntry;
use Hata\Actions\Content\SetEntryStatus;
use Hata\Actions\Content\TrashEntry;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Content\BlockType;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryListQuery;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Blocks list only; removed in roadmap item 7.
 *
 * What the Blocks list (`BlockListPage`, several block types) has: the tabs with their counts, the search, the language filter (remembered in the session), the
 * sort, the row actions (publish, unpublish, trash, restore, delete for good) and the bulk actions with the trash.
 *
 * The page names the types it lists in `listedTypes()` and builds its `EntryListQuery` in `listQuery()`. Every action
 * loads its records among those types only, and is authorized per record by the record's own type (the policy, and
 * the actions, which check the type's `edit` or `delete`); a bulk action acts on the picked records of the types the
 * user may change and reports how many it left. The permissions of each type are asked once per request
 * (`typeAbilities`), never per row.
 *
 * @property-read EntryListQuery $listQuery
 * @property-read LengthAwarePaginator<int, Entry> $entries
 * @property-read array{all: int, published: int, drafts: int, scheduled: int, trash: int} $counts
 * @property-read list<Language> $languages
 * @property-read bool $multilingual
 * @property-read array<string, array{create: bool, edit: bool, delete: bool}> $typeAbilities
 * @property-read array{create: bool, edit: bool, delete: bool} $abilities
 * @property-read Entry|null $trashingEntry
 * @property-read Entry|null $deletingEntry
 */
trait ListsEntries
{
    use HasListExtensions;

    /**
     * The session key that remembers the language the list was last narrowed to (empty: every language).
     */
    public const string LOCALE_SESSION_KEY = 'content.list_locale';

    /**
     * The longest search term used; a longer one (a pasted text, a crafted query string) is cut.
     */
    public const int SEARCH_MAX = 200;

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * Empty means every language of the site, which is the default.
     */
    #[Url(except: '')]
    public string $locale = '';

    /**
     * Empty means the list's default: tree order for a hierarchical type, newest first otherwise.
     */
    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: '')]
    public string $dir = '';

    #[Locked]
    public ?int $trashingId = null;

    #[Locked]
    public int $trashingChildren = 0;

    public bool $showTrashModal = false;

    #[Locked]
    public ?int $deletingId = null;

    #[Locked]
    public int $deletingChildren = 0;

    public bool $showDeleteModal = false;

    /**
     * What the bulk dialog asks about: `trash` or `delete` for the picked rows, `empty` for the whole trash.
     */
    #[Locked]
    public string $bulkAction = '';

    #[Locked]
    public int $bulkCount = 0;

    public bool $showBulkModal = false;

    /**
     * The content types whose records the list holds in its current view, by key.
     *
     * @return array<string, ContentType>
     */
    abstract protected function listedTypes(): array;

    abstract public function listQuery(): EntryListQuery;

    /**
     * Settles what the address gave (tab, search, language) and prunes the trash at most once an hour. Called by the
     * page's `mount()` after it authorized the list.
     */
    protected function mountList(): void
    {
        $this->tab = in_array($this->tab, EntryListQuery::TABS, true) ? $this->tab : 'all';
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->locale = $this->validLocale($this->locale !== '' ? $this->locale : (string) session(self::LOCALE_SESSION_KEY));
        session()->put(self::LOCALE_SESSION_KEY, $this->locale);

        // At most once an hour, after the response is sent: block records whose time in the trash is over, each block
        // type through the resources' prune (`PruneRecordTrash::forResource()`).
        if (Cache::add('content.prune_trash', true, now()->addHour())) {
            defer(function (): void {
                try {
                    foreach (app(ContentTypes::class)->all() as $type) {
                        if ($type instanceof BlockType) {
                            app(PruneRecordTrash::class)->forResource($type);
                        }
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    public function updatedTab(): void
    {
        $this->selected = [];
        $this->tab = in_array($this->tab, EntryListQuery::TABS, true) ? $this->tab : 'all';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->resetPage();
    }

    public function updatedLocale(): void
    {
        $this->languageChanged();
        $this->selected = [];
        $this->locale = $this->validLocale($this->locale);
        session()->put(self::LOCALE_SESSION_KEY, $this->locale);
        $this->resetPage();
    }

    /**
     * What else a change of the language filter resets (a page's own filters that depend on the language).
     */
    protected function languageChanged(): void {}

    /**
     * Title and date toggle between ascending and descending; on a hierarchical type a third click goes back to
     * the tree order.
     */
    public function sort(string $column): void
    {
        if (! in_array($column, ['title', 'date'], true) && $this->registeredSort($column) === null) {
            return;
        }

        $first = $column === 'date' ? 'desc' : 'asc';

        if ($this->sortColumn() !== $column) {
            [$this->sort, $this->dir] = [$column, $first];
        } elseif ($this->sortDirection() === $first) {
            [$this->sort, $this->dir] = [$column, $first === 'asc' ? 'desc' : 'asc'];
        } elseif ($this->hierarchical()) {
            [$this->sort, $this->dir] = ['', ''];
        } else {
            [$this->sort, $this->dir] = [$column, $first];
        }

        $this->selected = [];
        $this->resetPage();
    }

    public function updatedPaginators(): void
    {
        $this->selected = [];
    }

    public function resetSort(): void
    {
        [$this->sort, $this->dir] = ['', ''];
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * Whether the list is one type whose records form a tree (sorted as a tree by default).
     */
    public function hierarchical(): bool
    {
        $types = $this->listedTypes();

        return count($types) === 1 && reset($types)->hierarchical();
    }

    /**
     * @return Builder<Entry>
     */
    protected function recordQuery(): Builder
    {
        return $this->listQuery->recordQuery();
    }

    /**
     * How many records each tab holds, whatever the search: one query.
     *
     * @return array{all: int, published: int, drafts: int, scheduled: int, trash: int}
     */
    #[Computed]
    public function counts(): array
    {
        return $this->listQuery->counts();
    }

    /**
     * Every language added to the site, the switched-off ones included.
     *
     * @return list<Language>
     */
    #[Computed]
    public function languages(): array
    {
        return app(ContentLocales::class)->all();
    }

    #[Computed]
    public function multilingual(): bool
    {
        return count($this->languages) > 1;
    }

    /**
     * Each listed type's permissions for the actor, by type key: asked once per request, not once per row.
     *
     * @return array<string, array{create: bool, edit: bool, delete: bool}>
     */
    #[Computed]
    public function typeAbilities(): array
    {
        $user = Auth::user();
        $abilities = [];

        foreach ($this->listedTypes() as $key => $type) {
            $abilities[$key] = [
                'create' => $user->can('create', [Entry::class, $key]),
                'edit' => $user->can($type->permission('edit')),
                'delete' => $user->can($type->permission('delete')),
            ];
        }

        return $abilities;
    }

    /**
     * What the actor may do on at least one listed type: whether the list offers an action at all.
     *
     * @return array{create: bool, edit: bool, delete: bool}
     */
    #[Computed]
    public function abilities(): array
    {
        $any = ['create' => false, 'edit' => false, 'delete' => false];

        foreach ($this->typeAbilities as $abilities) {
            foreach ($abilities as $ability => $allowed) {
                $any[$ability] = $any[$ability] || $allowed;
            }
        }

        return $any;
    }

    public function confirmTrash(int $entryId): void
    {
        $entry = $this->liveEntry($entryId);

        $this->authorize('delete', $entry);

        $this->trashingId = $entry->id;
        $this->trashingChildren = $entry->descendantsCount();
        $this->showTrashModal = true;
    }

    public function trash(TrashEntry $trashEntry): void
    {
        $entry = $this->liveEntry((int) $this->trashingId);

        $count = $trashEntry->handle(Auth::user(), $entry);

        Flux::toast(variant: 'success', text: $count > 1
            ? trans_choice('hata::content.list.trash.done_with_children', $count)
            : __('hata::content.list.trash.done'));

        $this->showTrashModal = false;
        $this->trashingId = null;
        $this->forgetList();
    }

    public function restore(int $entryId, RestoreEntry $restoreEntry): void
    {
        $entry = $this->trashedEntry($entryId);

        $this->authorize('restore', $entry);

        try {
            $restored = $restoreEntry->handle(Auth::user(), $entry);

            Flux::toast(variant: 'success', text: __('hata::content.list.restored', ['title' => $restored->title]));
        } catch (ProtectedActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        }

        $this->forgetList();
    }

    public function confirmDelete(int $entryId): void
    {
        $entry = $this->trashedEntry($entryId);

        $this->authorize('forceDelete', $entry);

        $this->deletingId = $entry->id;
        $this->deletingChildren = $entry->descendantsCount();
        $this->showDeleteModal = true;
    }

    public function deleteForGood(DeleteEntry $deleteEntry): void
    {
        $entry = $this->trashedEntry((int) $this->deletingId);

        try {
            $deleteEntry->handle(Auth::user(), $entry);

            Flux::toast(variant: 'success', text: __('hata::content.list.delete.done'));
        } catch (ProtectedActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        }

        $this->showDeleteModal = false;
        $this->deletingId = null;
        $this->forgetList();
    }

    /**
     * Opens the dialog for a bulk action that needs a confirmation. The count is of the records it will act on: those
     * of the types the actor may delete.
     */
    public function confirmBulk(string $action): void
    {
        abort_unless(in_array($action, ['trash', 'delete', 'empty'], true), 404);
        abort_unless($this->abilities['delete'], 403);

        $allowed = $this->typesAllowed('delete');

        // Counted in the database: a pick may name rows that are gone or in another state by now.
        $this->bulkCount = match ($action) {
            'empty' => count($allowed) === count($this->listedTypes())
                ? $this->counts['trash']
                : Entry::onlyTrashed()->whereIn('type', array_keys($allowed))->whereIn('locale', $this->listedLocales())->count(),
            'trash' => $this->ofTypes(Entry::query(), array_keys($allowed))->whereKey($this->selectedIds())->count(),
            default => $this->ofTypes(Entry::onlyTrashed(), array_keys($allowed))->whereKey($this->selectedIds())->count(),
        };

        if ($this->bulkCount === 0) {
            return;
        }

        $this->bulkAction = $action;
        $this->showBulkModal = true;
    }

    public function runBulk(BulkEntries $bulk, EmptyEntryTrash $emptyTrash): void
    {
        abort_unless($this->abilities['delete'], 403);

        if ($this->bulkAction === '') {
            $this->showBulkModal = false;

            return;
        }

        $ids = $this->selectedIds();
        $count = 0;

        foreach ($this->typesAllowed('delete') as $type) {
            $count += match ($this->bulkAction) {
                'trash' => $bulk->trash($this->actor(), $type, $ids),
                'delete' => $bulk->delete($this->actor(), $type, $ids),
                default => $emptyTrash->handle($this->actor(), $type, $this->listedLocales()),
            };
        }

        Flux::toast(variant: 'success', text: $this->bulkAction === 'trash'
            ? trans_choice('hata::content.list.trash.done_with_children', $count)
            : trans_choice('hata::content.list.bulk.deleted', $count));

        if ($this->bulkAction !== 'empty') {
            $this->reportRefused('delete', $ids, $this->bulkAction === 'delete');
        }

        $this->showBulkModal = false;
        $this->bulkAction = '';
        $this->selected = [];
        $this->forgetList();
    }

    /**
     * Publishes a row's record or takes it off the site, at once: it is undone the same way.
     */
    public function setStatus(int $entryId, string $status, SetEntryStatus $setStatus): void
    {
        $entry = $this->liveEntry($entryId);
        $status = EntryStatus::tryFrom($status) ?? abort(404);

        $setStatus->handle($this->actor(), $entry, $status);

        Flux::toast(variant: 'success', text: __($status === EntryStatus::Published ? 'hata::content.list.status.published' : 'hata::content.list.status.unpublished', ['title' => $entry->title]));

        $this->forgetList();
    }

    public function setStatusSelected(string $status, BulkEntries $bulk): void
    {
        abort_unless($this->abilities['edit'], 403);

        $status = EntryStatus::tryFrom($status) ?? abort(404);
        $ids = $this->selectedIds();
        $count = 0;

        foreach ($this->typesAllowed('edit') as $type) {
            $count += $bulk->setStatus($this->actor(), $type, $ids, $status);
        }

        if ($count > 0) {
            Flux::toast(variant: 'success', text: trans_choice($status === EntryStatus::Published ? 'hata::content.list.bulk.published' : 'hata::content.list.bulk.unpublished', $count));
        }

        $this->reportRefused('edit', $ids, false);

        $this->selected = [];
        $this->forgetList();
    }

    public function restoreSelected(BulkEntries $bulk): void
    {
        abort_unless($this->abilities['edit'], 403);

        $ids = $this->selectedIds();
        $restored = 0;
        $failed = [];

        foreach ($this->typesAllowed('edit') as $type) {
            $result = $bulk->restore($this->actor(), $type, $ids);
            $restored += $result['restored'];
            $failed = [...$failed, ...$result['failed']];
        }

        foreach (array_unique($failed) as $message) {
            Flux::toast(variant: 'danger', text: $message);
        }

        if ($restored > 0) {
            Flux::toast(variant: 'success', text: trans_choice('hata::content.list.bulk.restored', $restored));
        }

        $this->reportRefused('edit', $ids, true);

        $this->selected = [];
        $this->forgetList();
    }

    /**
     * The listed types on which the actor has the ability (`edit` or `delete`), by key.
     *
     * @return array<string, ContentType>
     */
    protected function typesAllowed(string $ability): array
    {
        return array_filter($this->listedTypes(), fn (ContentType $type): bool => $this->typeAbilities[$type->key()][$ability] ?? false);
    }

    /**
     * A danger toast for the picked records a bulk action left because of their type: those of a listed type the
     * actor may not change. No query while the actor may change every listed type (a list of one type).
     *
     * @param  list<int>  $ids
     */
    private function reportRefused(string $ability, array $ids, bool $trashed): void
    {
        $refused = array_diff_key($this->listedTypes(), $this->typesAllowed($ability));

        if ($refused === [] || $ids === []) {
            return;
        }

        $count = $this->ofTypes($trashed ? Entry::onlyTrashed() : Entry::query(), array_keys($refused))->whereKey($ids)->count();

        if ($count > 0) {
            Flux::toast(variant: 'danger', text: trans_choice('hata::content.list.bulk.refused', $count));
        }
    }

    protected function actor(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }

    /**
     * The languages the list shows: the chosen one, or every language of the site.
     *
     * @return list<string>
     */
    protected function listedLocales(): array
    {
        return $this->locale !== '' ? [$this->locale] : app(ContentLocales::class)->codes();
    }

    #[Computed]
    public function trashingEntry(): ?Entry
    {
        return $this->trashingId ? $this->ofTypes(Entry::query())->find($this->trashingId, ['id', 'title']) : null;
    }

    #[Computed]
    public function deletingEntry(): ?Entry
    {
        return $this->deletingId ? $this->ofTypes(Entry::onlyTrashed())->find($this->deletingId, ['id', 'title']) : null;
    }

    public function sortColumn(): string
    {
        return $this->sort !== '' ? $this->sort : ($this->hierarchical() ? 'tree' : 'date');
    }

    public function sortDirection(): string
    {
        if (in_array($this->dir, ['asc', 'desc'], true)) {
            return $this->dir;
        }

        return $this->sortColumn() === 'date' ? 'desc' : 'asc';
    }

    protected function liveEntry(int $entryId): Entry
    {
        return $this->ofTypes(Entry::query())->findOrFail($entryId);
    }

    protected function trashedEntry(int $entryId): Entry
    {
        return $this->ofTypes(Entry::onlyTrashed())->findOrFail($entryId);
    }

    /**
     * Narrows a query to records of the given types (by default the listed ones): `type = ?` for one, `in` for more.
     *
     * @param  Builder<Entry>  $query
     * @param  array<array-key, string|int>|null  $keys
     * @return Builder<Entry>
     */
    protected function ofTypes(Builder $query, ?array $keys = null): Builder
    {
        $keys ??= array_keys($this->listedTypes());
        // a type key of digits only is an int array key
        $keys = array_map(strval(...), $keys);

        return count($keys) === 1 ? $query->ofType($keys[0]) : $query->whereIn('type', $keys);
    }

    protected function validLocale(string $code): string
    {
        $locales = app(ContentLocales::class);

        return $code !== '' && $locales->has($code) ? $code : '';
    }

    protected function forgetList(): void
    {
        unset($this->entries, $this->counts, $this->listQuery, $this->trashingEntry, $this->deletingEntry);

        // The action emptied the page the list was on: show the last one that still has rows.
        if ($this->getPage() > 1 && $this->entries->isEmpty()) {
            $this->setPage(max(1, $this->entries->lastPage()));
            unset($this->entries);
        }
    }
}
