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
 * Hata registers it as its own page with the key `dashboard`, served at the root of every panel (`<panel>.dashboard`,
 * `admin.dashboard` for the admin) with no permission of its own besides the panel's; its menu item is the panel
 * menu's own. A site replaces it by registering a subclass that keeps the key (`config/hata.php` → `pages`, or a
 * panel's `pages()`). Any other subclass with a key of its own (`key()`) is a second dashboard: a Hata page at
 * `<admin>/<key>` with its menu item and its permission `<key>.view`, listing the widgets its `getWidgets()` gives.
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
     * The widgets, in order: by default every widget of the current panel's dashboard (`Hata::dashboard()`, a panel's
     * `widgets()`); a second dashboard returns its own widget classes or entries. Only those the signed-in user may see
     * are drawn.
     *
     * @return list<class-string<Widget>|DashboardWidget>
     */
    public function getWidgets(): array
    {
        return $this->pagePanel()->dashboard()->all();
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
     * order. Their permissions are code: no query.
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

    public function render(): View
    {
        return view('hata::admin.dashboard');
    }
}
