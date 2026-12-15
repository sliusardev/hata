<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Contracts\Container;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tabs in a form (`Tabs::make()->tabs([Tab::make('Prices')->schema([...]), ...])`), Filament's names: each `Tab` holds
 * fields, sections and further tabs. Like a `Section`, tabs only arrange the form: their fields are the form's fields
 * as if they were listed one by one (one state, one set of rules, one Save). They sit in the main column or inside a
 * tab, never in a section and never `aside()`; a content type's form holds none.
 */
class Tabs implements Container
{
    /**
     * The form of a tab id: lower-case letters and digits in words joined by single dashes.
     */
    public const string ID_FORMAT = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    /**
     * @var list<Tab>
     */
    public array $tabs = [];

    public bool $isVertical = false;

    /**
     * The tab open on load, counted from 1.
     */
    public int $activeTab = 1;

    /**
     * The query string key that keeps the open tab in the address, when persisted.
     */
    public ?string $queryKey = null;

    public bool $isContained = true;

    final public function __construct(public readonly ?string $labelKey = null) {}

    /**
     * A translation key or a plain string naming the tabs (for screen readers); none by default.
     */
    public static function make(?string $label = null): static
    {
        return new static($label);
    }

    /**
     * @param  array<mixed>  $tabs
     *
     * @throws InvalidArgumentException when an item is not a `Tab`, or two tabs are given the same `id()`
     */
    public function tabs(array $tabs): static
    {
        $this->tabs = [];
        $ids = [];

        foreach ($tabs as $tab) {
            if (! $tab instanceof Tab) {
                throw new InvalidArgumentException("The tabs [{$this->displayName()}] hold Tab components only.");
            }

            $id = $tab->getId();

            if ($id !== null && in_array($id, $ids, true)) {
                throw new InvalidArgumentException("The tabs [{$this->displayName()}] hold two tabs with the id [{$id}].");
            }

            if ($id !== null) {
                $ids[] = $id;
            }

            $this->tabs[] = $tab;
        }

        return $this;
    }

    /**
     * Draws the tabs as a list on the left (from `md` up; a scrolling row on a phone).
     */
    public function vertical(bool $condition = true): static
    {
        $this->isVertical = $condition;

        return $this;
    }

    /**
     * The tab open on load, counted from 1 (Filament's).
     *
     * @throws InvalidArgumentException when below 1
     */
    public function activeTab(int $tab): static
    {
        if ($tab < 1) {
            throw new InvalidArgumentException("The active tab of the tabs [{$this->displayName()}] is counted from 1, not [{$tab}].");
        }

        $this->activeTab = $tab;

        return $this;
    }

    /**
     * Keeps the open tab in the address (`?<key>=<tab id>`, `tab` by default), so a reload or a shared link opens it.
     *
     * @throws InvalidArgumentException when the key is not one word of letters, digits, `-` and `_`
     */
    public function persistTabInQueryString(?string $key = null): static
    {
        $key ??= 'tab';

        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $key) !== 1) {
            throw new InvalidArgumentException("The query string key [{$key}] of the tabs [{$this->displayName()}] is not a key (letters, digits, - and _).");
        }

        $this->queryKey = $key;

        return $this;
    }

    /**
     * Whether the tabs are drawn in a card of their own (the default) or bare.
     */
    public function contained(bool $condition = true): static
    {
        $this->isContained = $condition;

        return $this;
    }

    /**
     * Refused: the side column is too narrow for tabs.
     *
     * @throws InvalidArgumentException always
     */
    public function aside(): never
    {
        throw new InvalidArgumentException("The tabs [{$this->displayName()}] cannot be aside(): the side column is too narrow for tabs. Remove aside().");
    }

    public function labelText(): ?string
    {
        return $this->labelKey === null ? null : VendorTranslations::label($this->labelKey);
    }

    /**
     * The id of the tab open on load: the `activeTab()`'s, the first tab's when there are fewer tabs.
     */
    public function activeId(): ?string
    {
        $ids = $this->ids();

        return $ids[$this->activeTab - 1] ?? $ids[0] ?? null;
    }

    /**
     * Each tab's id, in order: its own `id()`, else the slug of its label, else its place counted from 1 when the
     * slug is empty or another tab already has it (an earlier one, or any one by its `id()`). Code only.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = [];
        $explicit = array_values(array_filter(array_map(fn (Tab $tab): ?string => $tab->getId(), $this->tabs)));

        foreach ($this->tabs as $index => $tab) {
            $id = $tab->getId();

            if ($id === null) {
                $taken = [...$ids, ...$explicit];
                $slug = Str::slug($tab->labelText());
                $id = preg_match(self::ID_FORMAT, $slug) === 1 && ! in_array($slug, $taken, true) ? $slug : (string) ($index + 1);

                // A label `2` before an unnamed second tab: the place gets a suffix rather than repeat the id.
                while (in_array($id, $taken, true)) {
                    $id .= '-'.($index + 1);
                }
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * The tabs as named in a message.
     */
    public function displayName(): string
    {
        return $this->labelKey ?? 'without a label';
    }

    /**
     * @return list<Tab>
     */
    public function children(): array
    {
        return $this->tabs;
    }

    public function isAside(): bool
    {
        return false;
    }

    /**
     * The tab bar and a panel per tab (each its `Tab::view()`).
     */
    public function view(): string
    {
        return 'hata::partials.admin.forms.tabs';
    }

    /**
     * The tabs holding the tabs given (some of `children()`, or copies, keyed by their place there). The kept tabs keep
     * the ids they had among all of them, so a dropped tab never renames another. A tab kept whole is still the declared
     * object (a resource's form is declared once and narrowed per user), so it is cloned before its id is set; a tab
     * given as a copy is this form's own and is set in place.
     *
     * @param  array<int, Field|Container>  $children
     */
    public function withChildren(array $children): static
    {
        $ids = $this->ids();
        $tabs = [];

        foreach ($children as $index => $tab) {
            if (! $tab instanceof Tab) {
                throw new InvalidArgumentException("The tabs [{$this->displayName()}] hold Tab components only.");
            }

            $tabs[] = $tab === ($this->tabs[$index] ?? null) ? (clone $tab)->id($ids[$index]) : $tab->id($ids[$index]);
        }

        return (clone $this)->tabs($tabs);
    }
}
