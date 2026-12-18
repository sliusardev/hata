<?php

namespace Hata\Tables;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One tab over a table of records (Filament's `Tab`): a resource's list, a Hata page's table. Declared in the list's
 * `getTabs()`, keyed by the tab's key, as an override map over the built-in tabs (`TabSet`): All, Published, Drafts
 * and Scheduled of a publishing resource and Trash (`Tab::trash()`) of one with a trash are tabs of this class too.
 *
 * The label is a translation key or a plain string, else the key made readable. `modifyQueryUsing()` narrows the
 * query in the tab (a page's table of `records()` reads the open tab itself, `$this->activeTab`). `badge()` with no
 * argument makes the tab's count its badge, read in the list's one count query (the built-in tabs count so); with a
 * value or a closure it shows that instead. A tab is the entry of a module's `Hata::tabs('<target>')` too.
 */
class Tab implements Entry
{
    /**
     * The tab's key, given by the map or the module call that holds it (`TabSet`).
     */
    public private(set) string $key = '';

    public private(set) int $order = 100;

    /**
     * Always null: a tab's visibility is `visible()` and `hidden()`, asked with the user only.
     */
    public private(set) string|Closure|null $permission = null;

    protected ?string $icon = null;

    /**
     * @var (Closure(Builder<Model>): (Builder<Model>|null|void))|null
     */
    protected ?Closure $modifyQuery = null;

    protected bool $countsAsBadge = false;

    /**
     * @var int|string|(Closure(): (int|string|null))|null
     */
    protected int|string|Closure|null $badge = null;

    protected string $badgeColor = 'zinc';

    /**
     * @var (Closure(HataUser): bool)|null
     */
    protected ?Closure $visible = null;

    /**
     * @var (Closure(HataUser): bool)|null
     */
    protected ?Closure $hidden = null;

    protected bool $trash = false;

    final public function __construct(protected ?string $label = null) {}

    public static function make(?string $label = null): static
    {
        return new static($label);
    }

    /**
     * Hata's trash tab: the records in the trash (`onlyTrashed()`), with the trash's row and bulk actions and empty
     * state, its count as its badge, drawn last. The built-in `trash` tab of a resource with a trash is one.
     */
    public static function trash(?string $label = null): static
    {
        $tab = new static($label ?? 'hata::resources.list.tabs.trash');
        $tab->trash = true;

        return $tab->icon('trash')->badge();
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A Flux icon drawn before the label.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Narrows the table's query in this tab: `fn (Builder $query) => $query->where('vip', true)` (a returned builder
     * replaces the query, nothing returned keeps it). A Hata page's table of `records()` has no query: it reads the
     * open tab itself.
     *
     * @param  Closure(Builder<Model>): (Builder<Model>|null|void)  $callback
     */
    public function modifyQueryUsing(Closure $callback): static
    {
        $this->modifyQuery = $callback;

        return $this;
    }

    /**
     * The tab's badge. Called with no argument the badge is the tab's count, read in the list's one count query (a
     * scalar subquery, no query of its own); with a value or a `Closure(): int|string|null` it shows that; `null`
     * shows none.
     *
     * @param  int|string|(Closure(): (int|string|null))|null  $badge
     */
    public function badge(int|string|Closure|null $badge = null): static
    {
        $this->countsAsBadge = func_num_args() === 0;
        $this->badge = $badge;

        return $this;
    }

    /**
     * The badge's color, a Flux badge color (`zinc`, the default, draws the plain count).
     */
    public function badgeColor(string $color): static
    {
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * @param  Closure(HataUser): bool  $condition
     */
    public function visible(Closure $condition): static
    {
        $this->visible = $condition;

        return $this;
    }

    /**
     * @param  Closure(HataUser): bool  $condition
     */
    public function hidden(Closure $condition): static
    {
        $this->hidden = $condition;

        return $this;
    }

    /**
     * @internal Set by `TabSet` and the module registry from the key the tab is held under.
     */
    public function keyed(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label !== null ? VendorTranslations::label($this->label) : Str::headline($this->key);
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * The badge's value when it is not the tab's count (`countsAsBadge()`); null for none.
     */
    public function getBadge(): int|string|null
    {
        return $this->badge instanceof Closure ? ($this->badge)() : $this->badge;
    }

    public function getBadgeColor(): string
    {
        return $this->badgeColor;
    }

    /**
     * Whether the tab's badge is its count (`badge()` with no argument).
     */
    public function countsAsBadge(): bool
    {
        return $this->countsAsBadge;
    }

    /**
     * Whether the tab is a trash (`Tab::trash()`), whatever its key.
     */
    public function isTrash(): bool
    {
        return $this->trash;
    }

    /**
     * Whether the tab shows fewer records than the table holds: a trash, or a tab with `modifyQueryUsing()`.
     */
    public function narrows(): bool
    {
        return $this->trash || $this->modifyQuery !== null;
    }

    /**
     * The query in this tab: the trash's records for a trash, then `modifyQueryUsing()`.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function applyTo(Builder $query): Builder
    {
        if ($this->trash) {
            $query = RecordTrash::only($query);
        }

        if ($this->modifyQuery === null) {
            return $query;
        }

        $modified = ($this->modifyQuery)($query);

        return $modified instanceof Builder ? $modified : $query;
    }

    public function isVisibleFor(HataUser $user): bool
    {
        return ($this->visible === null || (bool) ($this->visible)($user))
            && ($this->hidden === null || ! (bool) ($this->hidden)($user));
    }
}
