<?php

namespace Hata\Pages;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Pages\Concerns\HasFiltersForm;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\Widget;
use Hata\Widgets\WidgetGrid;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * A dashboard (Filament's `Dashboard` page): the page header, a filters bar when `filtersForm()` has fields
 * (`HasFiltersForm`), and its widgets in one grid (`WidgetGrid`), each told the filters as `$pageFilters`.
 *
 * It is served at the root of every panel (`<panel>.dashboard`, `admin.dashboard` for the admin) with no permission of
 * its own besides the panel's; its menu item is the panel menu's own. A panel replaces it with a subclass that keeps
 * the key `dashboard`, listed among that panel's pages (`config/hata.php` → `pages` for the admin, a panel's
 * `pages()`): one panel's dashboard never touches another's (`Pages::dashboardFor()`). Any other subclass with a key of
 * its own (`key()`) is a second dashboard: a Hata page at `<admin>/<key>` with its menu item and its permission
 * `<key>.view`, listing the widgets its `getWidgets()` gives. A dashboard declares no `table()` and no `filters()` (its
 * `$filters` are its filters form's): the registry refuses one that does.
 *
 * The page's own request makes no query: the widgets are listed from code and their permissions, and each loads
 * lazily in the grid's one bundled request.
 */
class Dashboard extends Page
{
    use HasFiltersForm;

    /**
     * The key of the dashboard served at each panel's root.
     */
    public const string KEY = 'dashboard';

    public function key(): string
    {
        return self::KEY;
    }

    /**
     * The panel's dashboard opens to every user of the panel; a second dashboard has its own `<key>.view`.
     */
    public function permission(): string|Closure|null
    {
        return $this->key() === self::KEY ? null : parent::permission();
    }

    /**
     * The panel's dashboard is "Dashboard"; a second one is named as a page is (`hata_pages.<key>.label`).
     */
    public function title(): string
    {
        return $this->key() === self::KEY ? (string) __('hata::navigation.dashboard') : parent::title();
    }

    public function navigationIcon(): string
    {
        return 'home';
    }

    /**
     * The line under the title: the greeting on the panel's dashboard, none on a second one.
     */
    public function getSubheading(): ?string
    {
        $user = Auth::user();

        return $this->key() === self::KEY && $user instanceof HataUser
            ? (string) __('hata::dashboard.greeting', ['name' => $user->name])
            : null;
    }

    /**
     * The widgets, in order: by default those of the current panel's dashboard (`Hata::dashboard()`, a panel's
     * `widgets()`) the signed-in user may see; a second dashboard returns its own widget classes or entries, of which
     * only those the user may see are drawn.
     *
     * @return list<class-string<Widget>|DashboardWidget>
     */
    public function getWidgets(): array
    {
        $user = Auth::user();

        return $user instanceof HataUser ? $this->pagePanel()->dashboard()->for($user) : [];
    }

    /**
     * The grid's columns: a number (from `lg`) or per breakpoint (`sm`…`2xl`, 1 to 12).
     *
     * @return int|array<string, int>
     */
    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 3];
    }

    /**
     * The widgets the signed-in user sees, as entries (a class read by `DashboardWidget::make()`), in `getWidgets()`'s
     * order: each entry's permission is asked here (a registry entry's a second time, `for()` asked it already; code,
     * no query), and the grid leaves out those whose class hides them.
     *
     * @return list<DashboardWidget>
     */
    public function visibleWidgets(): array
    {
        $user = Auth::user();

        if (! $user instanceof HataUser) {
            return [];
        }

        $registry = app(DashboardWidgets::class);
        $widgets = [];

        foreach ($this->getWidgets() as $widget) {
            $entry = is_string($widget) ? DashboardWidget::make($widget) : $widget;

            if ($registry->allows($user, $entry)) {
                $widgets[] = $entry;
            }
        }

        return $widgets;
    }

    /**
     * The grid of the visible widgets, each told the filters.
     */
    public function widgetGrid(): WidgetGrid
    {
        return new WidgetGrid($this->getColumns(), $this->visibleWidgets(), ['pageFilters' => $this->filters]);
    }

    /**
     * The panel's dashboard is served at the root of every panel, so it is in the current one (else the admin); a
     * second dashboard is in the panels it appears in, as any page.
     */
    protected function pagePanel(): Panel
    {
        if ($this->key() !== self::KEY) {
            return parent::pagePanel();
        }

        return app(CurrentPanel::class)->get() ?? app(Panels::class)->admin();
    }

    /**
     * The panel's dashboard is widgets (`getWidgets()`, `Hata::dashboard()`) in one grid of its own: no header or
     * footer widgets around it (`Hata::widgets('pages.dashboard')` is refused). A second dashboard (a key of its own)
     * draws them as any page: `getHeaderWidgets()`, `getFooterWidgets()` and `Hata::widgets('pages.<its key>')`.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    protected function widgetGrids(): array
    {
        return $this->key() === self::KEY ? [null, null] : parent::widgetGrids();
    }

    public function render(): View
    {
        return view('hata::admin.dashboard');
    }
}
