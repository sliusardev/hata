<?php

namespace Hata\Support\Admin;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Pages\Dashboard;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\Widget;
use Hata\Widgets\WidgetEntry;
use Hata\Widgets\WidgetGrid;

/**
 * The widgets over and under the admin's pages (Filament's header and footer widgets), aimed with
 * `Hata::widgets('resources.users')`: a resource's list (`resources.<key>`, `resources.*`), its edit page
 * (`resources.<key>.record`), a content type's list (`content.<type>`, `content.*`, its group) and edit page
 * (`content.<type>.record`), the create pages (`resources.<key>.create`, `content.<type>.create`), a Hata page
 * (`pages.<key>`, `pages.*`; every page, whatever its view: `Hata\Widgets\HasPageWidgets`) and a theme's settings
 * page (`pages.theme-settings`). Not the dashboard: it is widgets (`Hata::dashboard()`). A page's own widgets (`getHeaderWidgets()`,
 * a resource's `getRecordHeaderWidgets()`, …) come first, so a module changes or removes them by key as its own.
 *
 * Reading them is code only, never a query: a page with none of its own and nothing registered skips the registry.
 * A widget's `canView()` is asked once, by the grid (`grids()`); `for()` checks only an entry's own `$permission`.
 *
 * @extends TargetedRegistry<PageWidgetRegistry>
 */
final class PageWidgets extends TargetedRegistry
{
    public function name(): string
    {
        return 'page widget';
    }

    /**
     * The widgets this user sees over (`header`) and under (`footer`) the page of a target, in order: the page's own,
     * each list's in its position, then those registered for the target.
     *
     * @param  list<class-string<Widget>|WidgetEntry>  $header
     * @param  list<class-string<Widget>|WidgetEntry>  $footer
     * @return array{header: list<WidgetEntry>, footer: list<WidgetEntry>}
     */
    public function for(HataUser $user, string $target, array $header, array $footer): array
    {
        if ($header === [] && $footer === [] && $this->isEmpty()) {
            return ['header' => [], 'footer' => []];
        }

        $own = [];

        foreach ([...array_map(fn (string|WidgetEntry $widget): WidgetEntry => self::entry($widget)->header(), $header), ...array_map(fn (string|WidgetEntry $widget): WidgetEntry => self::entry($widget)->footer(), $footer)] as $entry) {
            if (isset($own[$entry->key])) {
                // one key is one entry: a second would replace the first unseen
                $this->report("The page widget [{$entry->component}] is listed twice on [{$target}] under the key [{$entry->key}]: list it once, or give the second a key of its own (new WidgetEntry(...)).");

                continue;
            }

            $own[$entry->key] = $entry;
        }

        $own = array_values($own);
        $entries = $this->resolve($target, $own)->entriesFor($user);

        return [
            'header' => array_values(array_filter($entries, fn (WidgetEntry $entry): bool => $entry->position === 'header')),
            'footer' => array_values(array_filter($entries, fn (WidgetEntry $entry): bool => $entry->position === 'footer')),
        ];
    }

    /**
     * The grids of a page's header and footer widgets (`for()`), each null when it draws no widget; `$props` (what
     * every widget is told: `tableFilters`, `record`) is asked only when there is one.
     *
     * @param  list<class-string<Widget>|WidgetEntry>  $header
     * @param  list<class-string<Widget>|WidgetEntry>  $footer
     * @param  int|array<string, int>  $headerColumns
     * @param  int|array<string, int>  $footerColumns
     * @param  Closure(): array<string, mixed>  $props
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    public function grids(?HataUser $user, string $target, array $header, array $footer, int|array $headerColumns, int|array $footerColumns, Closure $props): array
    {
        if ($user === null) {
            return [null, null];
        }

        $widgets = $this->for($user, $target, $header, $footer);

        if ($widgets['header'] === [] && $widgets['footer'] === []) {
            return [null, null];
        }

        $given = $props();

        return [self::grid($widgets['header'], $headerColumns, $given), self::grid($widgets['footer'], $footerColumns, $given)];
    }

    protected function newRegistry(): Registry
    {
        return new PageWidgetRegistry;
    }

    /**
     * An edit page's target (`resources.<key>.record`, `content.<type>.record`) and a create page's (`….create`) are
     * their own: neither the list's nor a wider one applies to them.
     *
     * @return list<string>
     */
    public function chain(string $target): array
    {
        return str_ends_with($target, '.record') || str_ends_with($target, '.create') ? [$target] : parent::chain($target);
    }

    protected function validTargets(): string
    {
        return 'content.*, content.@records, content.@taxonomies, content.@blocks, content.<type key>, content.<type key>.create, content.<type key>.record, resources.*, resources.<resource key>, resources.<resource key>.create, resources.<resource key>.record, pages.*, pages.<page key>, pages.theme-settings';
    }

    protected function targetProblem(string $target): ?string
    {
        if ($target === 'pages.'.Dashboard::KEY) {
            return "a dashboard is widgets in one grid of its own: add yours with Hata::dashboard(), or the dashboard's getWidgets().";
        }

        return parent::targetProblem($target);
    }

    protected function widgetTargetProblem(): string
    {
        return "widgets.<key> names a table widget's table, not a screen: aim page widgets at {$this->validTargets()}.";
    }

    /**
     * A relation manager has no page widgets.
     */
    protected function readsRelationTargets(): bool
    {
        return false;
    }

    protected function validTarget(string $target): bool
    {
        if (in_array($target, self::PLAIN_TARGETS, true)) {
            return false;
        }

        if (preg_match('/\A(content\.[a-z0-9_-]+|resources\.[a-z0-9-]+)\.(record|create)\z/', $target) === 1) {
            return true;
        }

        return parent::validTarget($target);
    }

    /**
     * The grid of one place's widgets, or null when it draws none (none given, or every one hidden by its class).
     *
     * @param  list<WidgetEntry>  $entries
     * @param  int|array<string, int>  $columns
     * @param  array<string, mixed>  $props
     */
    private static function grid(array $entries, int|array $columns, array $props): ?WidgetGrid
    {
        if ($entries === []) {
            return null;
        }

        $grid = new WidgetGrid($columns, array_map(fn (WidgetEntry $entry): DashboardWidget => $entry->toDashboardWidget(), $entries), $props);

        return $grid->widgets === [] ? null : $grid;
    }

    /**
     * @param  class-string<Widget>|WidgetEntry  $widget
     */
    private static function entry(string|WidgetEntry $widget): WidgetEntry
    {
        return is_string($widget) ? WidgetEntry::make($widget) : $widget;
    }
}
