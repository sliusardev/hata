<?php

namespace Hata\Widgets;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use InvalidArgumentException;

/**
 * One widget over or under a page (Filament's header and footer widgets): a Hata page, a resource's list or its edit
 * page. A page lists its own (`getHeaderWidgets()`, `getFooterWidgets()`; a resource's list and edit page through the
 * resource); a module adds one to a page it does not own with `Hata::widgets('resources.users')->add(...)`.
 *
 * `WidgetEntry::make(OrdersWidget::class)` reads it from the class, as `DashboardWidget::make()` does: the key
 * (`Widget::key()`: `OrdersWidget` → `orders`), the order (`$sort`) and the span (`$columnSpan`); who sees it is the
 * class's `canView()`, asked once by the grid that draws it (`$permission` stays null; set one for a check of its
 * own). `header()` (the default) and `footer()` say where it is drawn. The constructor is there for
 * overrides. `$permission` works as for the menu items; `$position` is `header` or `footer`.
 */
final readonly class WidgetEntry implements Entry
{
    use HasChanges;

    public const array POSITIONS = ['header', 'footer'];

    /**
     * @param  string|Closure(HataUser): bool|null  $permission
     * @param  int|string|array<string, int|string>|null  $columnSpan
     */
    public function __construct(
        public string $key,
        public string $component,
        public string|Closure|null $permission = null,
        public int|string|array|null $columnSpan = null,
        public int $order = 100,
        public string $position = 'header',
    ) {}

    /**
     * The entry of a widget class, read from it as `DashboardWidget::make()` reads one (its `canView()` left to the
     * grid); over the page.
     *
     * @param  class-string<Widget>  $class
     *
     * @throws InvalidArgumentException when the class is not a widget
     */
    public static function make(string $class): self
    {
        if (! is_subclass_of($class, Widget::class)) {
            throw new InvalidArgumentException("The widget [{$class}] is not a subclass of ".Widget::class.'.');
        }

        return new self(
            key: $class::key(),
            component: $class,
            // `canView()` is asked by the grid that draws it, once per render
            permission: null,
            columnSpan: (new $class)->getColumnSpan(),
            order: $class::getSort(),
        );
    }

    /**
     * Drawn over the page, under its header (the default).
     */
    public function header(): self
    {
        return $this->with(position: 'header');
    }

    /**
     * Drawn under the page's content.
     */
    public function footer(): self
    {
        return $this->with(position: 'footer');
    }

    /**
     * The cell the widget grid draws it in.
     */
    public function toDashboardWidget(): DashboardWidget
    {
        return new DashboardWidget($this->key, $this->component, $this->permission, $this->columnSpan, $this->order);
    }
}
