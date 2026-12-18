<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Tables\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Livewire\Attributes\Url;
use Livewire\Features\SupportQueryString\BaseUrl;

/**
 * The tabs over a list's table (a resource's list, a Hata page's table): the tabs of `makeListTabs()` (`TabSet`), the
 * open one in `$activeTab` and in the address as `?tab=`, left out of the address for the default tab
 * (`getDefaultActiveTab()`, else the first). An unknown key opens the default tab. A list with one tab or none draws
 * no tab bar and leaves `$activeTab` and the address as they are.
 *
 * Needs the component's `$selected` and `resetPage()` (`HasListExtensions`, `WithPagination`).
 */
trait HasListTabs
{
    /**
     * The key of the open tab (with a tab bar, always one of `tabs()`).
     */
    #[Url(as: 'tab')]
    public string $activeTab = '';

    /**
     * The tabs of this request, until it ends. Not public: never in the state.
     *
     * @var array<string, Tab>|null
     */
    private ?array $listTabs = null;

    /**
     * The list's tabs, keyed and in order.
     *
     * @return array<string, Tab>
     */
    abstract protected function makeListTabs(): array;

    /**
     * The key of the tab the list opens on, when it is one of its tabs; else the first opens.
     */
    abstract protected function defaultActiveTab(): ?string;

    /**
     * @return array<string, Tab>
     */
    public function tabs(): array
    {
        return $this->listTabs ??= $this->makeListTabs();
    }

    /**
     * Whether the list draws its tab bar: two tabs or more.
     */
    public function showsTabs(): bool
    {
        return count($this->tabs()) > 1;
    }

    public function defaultTabKey(): string
    {
        $tabs = $this->tabs();
        $wanted = $this->defaultActiveTab();

        return $wanted !== null && isset($tabs[$wanted]) ? $wanted : (string) array_key_first($tabs);
    }

    /**
     * The open tab's key: `$activeTab` when it is one of the tabs, else the default one; empty without tabs.
     */
    public function openTabKey(): string
    {
        return isset($this->tabs()[$this->activeTab]) ? $this->activeTab : $this->defaultTabKey();
    }

    public function openTab(): ?Tab
    {
        return $this->tabs()[$this->openTabKey()] ?? null;
    }

    /**
     * Whether the open tab is a trash (`Tab::trash()`).
     */
    public function inTrashTab(): bool
    {
        return $this->openTab()?->isTrash() ?? false;
    }

    /**
     * Opens a known tab, else the default one, and leaves the default out of the address. Runs after the component's
     * own `mount()`, so the list's resource is known.
     */
    public function mountHasListTabs(): void
    {
        if (! $this->showsTabs()) {
            return;
        }

        $this->activeTab = $this->openTabKey();

        // Livewire's dynamic query string (`queryStringHasListTabs()`) is read before the component's `mount()`, when a
        // resource's list does not know its resource yet, so the default tab is set on the `#[Url]` binding here,
        // before the mount's dehydrate sends it to the browser (`BaseUrl::$except`, a public property).
        foreach ($this->getAttributes() as $attribute) {
            if ($attribute instanceof BaseUrl && $attribute->getName() === 'activeTab') {
                $attribute->except = $this->defaultTabKey();
            }
        }
    }

    /**
     * A known tab, else the default one; as on mount, a list without a tab bar keeps the value as it was set.
     */
    public function updatedActiveTab(): void
    {
        if ($this->showsTabs()) {
            $this->activeTab = $this->openTabKey();
        }

        $this->selected = [];
        $this->resetPage();
    }

    /**
     * The counts of the tabs whose badge is their count (`Tab::countsAsBadge()`), by key: one query of a scalar
     * subquery per tab, each `$query` of the tab. None (and no query) without a tab bar or a counted tab.
     *
     * @param  Closure(Tab): Builder<*>  $query
     * @return array<string, int>
     */
    protected function countTabs(Closure $query): array
    {
        if (! $this->showsTabs()) {
            return [];
        }

        $counts = null;
        $aliases = [];

        foreach ($this->tabs() as $key => $tab) {
            if (! $tab->countsAsBadge()) {
                continue;
            }

            $tabQuery = $query($tab);
            $counts ??= $tabQuery->getModel()->getConnection()->query();
            $aliases[$key] = 'tab_'.count($aliases);
            // `select()` replaces whatever columns the query selects (a `withCount()`), so each is one value
            $counts->selectSub($tabQuery->reorder()->toBase()->select(new Expression('count(*)')), $aliases[$key]);
        }

        if ($counts === null) {
            return [];
        }

        $row = (array) $counts->first();

        return array_map(fn (string $alias): int => (int) ($row[$alias] ?? 0), $aliases);
    }
}
