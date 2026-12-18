<?php

namespace Hata\Tables;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Support\Admin\Lists\TableTabs;
use Hata\Support\Content\PublicationStates;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

/**
 * The tabs of one table, in order: the built-in ones (`defaults()`), changed by the owner's `getTabs()` map (`false`
 * drops a tab, a `Closure(Tab)` changes it, a `Tab` adds one or replaces the tab of its key), then by a module's
 * `Hata::tabs('<target>')`. Code only, no query.
 */
final class TabSet
{
    /**
     * The built-in tabs: All; Published, Drafts and Scheduled for a table whose editors publish; Trash for one with a
     * trash. Each counts as its badge (`$counted`, off for a table with no query to count in).
     *
     * @return array<string, Tab>
     */
    public static function defaults(bool $publishes = false, bool $trashes = false, bool $counted = true): array
    {
        $tab = fn (string $key): Tab => $counted ? Tab::make("hata::resources.list.tabs.{$key}")->badge() : Tab::make("hata::resources.list.tabs.{$key}");
        $state = fn (EntryState $state): Closure => fn (Builder $query): Builder => PublicationStates::apply($query, $state, $query->getModel()->getTable());

        $tabs = ['all' => $tab('all')];

        if ($publishes) {
            $tabs['published'] = $tab('published')->modifyQueryUsing($state(EntryState::Published));
            $tabs['drafts'] = $tab('drafts')->modifyQueryUsing($state(EntryState::Draft));
            $tabs['scheduled'] = $tab('scheduled')->modifyQueryUsing($state(EntryState::Scheduled));
        }

        if ($trashes) {
            $tabs['trash'] = Tab::trash();
        }

        return $tabs;
    }

    /**
     * The tabs this user sees, keyed and in order: the defaults (when `$automatic`) minus the ones the map drops, with
     * its closures applied, then the tabs it adds, then a module's calls on `$target`; trash tabs last.
     *
     * @param  array<string, Tab>  $defaults
     * @param  array<array-key, mixed>  $overrides  the owner's `getTabs()`: `false`, a `Closure(Tab): ?Tab` or a `Tab` by key
     * @return array<string, Tab>
     *
     * @throws InvalidArgumentException when an entry of the map is none of those
     */
    public static function resolve(array $defaults, array $overrides, bool $automatic, string $target, HataUser $user): array
    {
        $tabs = $automatic ? $defaults : [];

        foreach ($overrides as $key => $value) {
            $key = (string) $key;

            if ($value === false) {
                unset($tabs[$key]);
            } elseif ($value instanceof Tab) {
                $tabs[$key] = $value;
            } elseif ($value instanceof Closure) {
                // a change of a tab the list does not have (a built-in one it lacks) changes nothing, as a module's modify()
                if (isset($tabs[$key])) {
                    $changed = $value($tabs[$key]);
                    $tabs[$key] = $changed instanceof Tab ? $changed : $tabs[$key];
                }
            } else {
                throw new InvalidArgumentException("The tab [{$key}] of [{$target}] is ".get_debug_type($value).': getTabs() takes false (drop a built-in tab), a Closure(Tab) (change it) or a '.Tab::class.' (add one), by key.');
            }
        }

        $own = [];

        foreach ($tabs as $key => $tab) {
            $own[] = $tab->keyed((string) $key);
        }

        if ($own === [] && app(TableTabs::class)->isEmpty()) {
            return [];
        }

        $resolved = [];
        $trash = [];

        foreach (app(TableTabs::class)->resolve($target, $own)->all() as $tab) {
            if (! $tab->isVisibleFor($user)) {
                continue;
            }

            if ($tab->isTrash()) {
                $trash[$tab->key] = $tab;
            } else {
                $resolved[$tab->key] = $tab;
            }
        }

        return $resolved + $trash;
    }

    /**
     * Refuses a trash tab (`Tab::trash()`) on a table with no trash: its query would read a `deleted_at` the table
     * lacks.
     *
     * @param  array<string, Tab>  $tabs
     *
     * @throws LogicException naming the tab and the target
     */
    public static function ensureTrashIsKept(array $tabs, bool $trashes, string $target): void
    {
        foreach ($trashes ? [] : $tabs as $key => $tab) {
            if ($tab->isTrash()) {
                throw new LogicException("The tab [{$key}] of [{$target}] is a Tab::trash(), but its records have no trash: the model needs SoftDeletes (a table of records() has none). Remove the tab.");
            }
        }
    }
}
