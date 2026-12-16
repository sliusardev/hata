<?php

namespace Hata\Widgets;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One widget of a widget grid (the dashboard's): a Livewire component, a subclass of `Hata\Widgets\Widget`, in a
 * grid cell.
 *
 * `DashboardWidget::make(OrdersWidget::class)` reads it from the class: the key (`OrdersWidget` → `orders`), the
 * order (`$sort`), the span (`$columnSpan`) and who sees it (`canView()`). The constructor is there for overrides.
 * `$columnSpan` is 1 to 12, `'full'` or per breakpoint (`['md' => 2, 'xl' => 1]`); null takes one column.
 * `$permission` works as for the menu items.
 */
final readonly class DashboardWidget implements Entry
{
    use HasChanges;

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
    ) {}

    /**
     * The entry of a widget class, read from it: the key from the class name without `Widget`, in kebab case; the
     * order from `getSort()`; the permission `canView()`, asked as the user the registry is read for; the span from a
     * fresh instance's `getColumnSpan()`.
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

        $key = Str::kebab(Str::beforeLast(class_basename($class), 'Widget'));

        return new self(
            key: $key === '' ? Str::kebab(class_basename($class)) : $key,
            component: $class,
            permission: fn (HataUser $user): bool => self::canViewAs($class, $user),
            columnSpan: (new $class)->getColumnSpan(),
            order: $class::getSort(),
        );
    }

    /**
     * `canView()` of the class as the user: it reads the signed-in user, so for another user that user is signed in
     * for the call and the signed-in one put back.
     *
     * @param  class-string<Widget>  $class
     */
    private static function canViewAs(string $class, HataUser $user): bool
    {
        $current = Auth::user();

        if ($current === $user) {
            return $class::canView();
        }

        Auth::setUser($user);

        try {
            return $class::canView();
        } finally {
            $current !== null ? Auth::setUser($current) : Auth::forgetUser();
        }
    }
}
