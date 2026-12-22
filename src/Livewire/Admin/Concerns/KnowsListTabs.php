<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Tables\Tab;
use Livewire\Attributes\Url;

/**
 * The tabs of a list and which one is open, with nothing of a component (`HasListTabs` adds the address and the counts).
 */
trait KnowsListTabs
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
}
