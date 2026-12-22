<?php

namespace Hata\Support\Admin;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Panels\Panels;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use WeakMap;

/**
 * One link of the admin sidebar.
 *
 * `$label` is a translation key or a plain string (rendered with `__()`, which returns a missing key unchanged).
 * `$permission` is a gate ability checked with `can`, a `Closure(HataUser): bool`, or null for everyone signed in.
 * `$activePattern` is a `routeIs()` pattern (several may be joined with `|`); by default the item's own route.
 * `$parent` is the key of the item it is nested under: it follows its parent in the list, whatever its own order.
 * `$routeParameters` are passed to `route()`, and the item counts as the current one only while the current route
 * carries the same values for them (one `admin.content.index` route serves every content type).
 * `$current`, when given, makes the item current also where it returns true (asked only where `activePattern` and
 * `routeParameters` do not): for pages a route name cannot tell apart, such as the Blocks entry on the forms of block
 * types. It runs on every admin page, so it must not query.
 * `$badge` (Filament's navigation badge), when given, returns a number or a short text to show after the label; null, 0
 * and an empty text show none. Asked only when the item is drawn, so for who may see it, but on every admin page: it must
 * read a cache, not the database.
 */
final readonly class AdminMenuItem implements Entry
{
    use HasChanges;

    /**
     * @param  string|Closure(HataUser): bool|null  $permission
     * @param  array<string, string>  $routeParameters
     * @param  (Closure(): bool)|null  $current
     * @param  (Closure(): (int|string|null))|null  $badge
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public string $route,
        public string|Closure|null $permission,
        public string $group,
        public int $order = 100,
        public ?string $activePattern = null,
        public ?string $parent = null,
        public array $routeParameters = [],
        public ?Closure $current = null,
        public ?Closure $badge = null,
    ) {}

    public function isVisibleTo(HataUser $user): bool
    {
        return app(AdminMenu::class)->allows($user, $this);
    }

    /**
     * Built once per item object: the menu checks it and the sidebar prints it. Relative, so the memo holds nothing
     * of the request: a worker that serves many requests (Octane) never prints the first request's host. A route of a
     * panel (`<panel id>.*`) is built through its `Panel::route()`; any other route (outside the panels) as it is.
     */
    public function url(): string
    {
        static $urls = new WeakMap;

        if (isset($urls[$this])) {
            return $urls[$this];
        }

        $id = strstr($this->route, '.', true);
        $panel = $id !== false ? app(Panels::class)->find($id) : null;

        return $urls[$this] = $panel !== null
            ? $panel->route(substr($this->route, strlen($id) + 1), $this->routeParameters, absolute: false)
            : route($this->route, $this->routeParameters, absolute: false);
    }

    public function isCurrent(): bool
    {
        return $this->matchesRoute() || ($this->current !== null && ($this->current)());
    }

    /**
     * The badge's text, a number above 99 as "99+", or null for none.
     */
    public function badgeText(): ?string
    {
        $badge = $this->badge === null ? null : ($this->badge)();

        return match (true) {
            $badge === null, $badge === '', $badge === 0 => null,
            is_int($badge) && $badge > 99 => '99+',
            default => (string) $badge,
        };
    }

    private function matchesRoute(): bool
    {
        $request = request();

        if (! $request->routeIs(...explode('|', $this->activePattern ?? $this->route))) {
            return false;
        }

        foreach ($this->routeParameters as $name => $value) {
            if ((string) $request->route($name) !== (string) $value) {
                return false;
            }
        }

        return true;
    }
}
