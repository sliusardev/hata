<?php

namespace Hata\Panels;

use Closure;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\TableWidget;
use Hata\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * One panel: an area of the site behind sign-in with its own address, brand, resources, pages, menu, topbar,
 * dashboard and assets (Filament's `Panel`). A `PanelProvider` configures it in `panel()`; `Panels` builds it once
 * per application instance, from the providers listed in `config/hata.php` → `panels`. The admin is the panel `admin`
 * (`AdminPanelProvider`).
 *
 * The configuration is code only (no query, no view): the brand, logo, colours and widths left null fall back to the
 * site's. A panel's address is built only through `route()` (one place to add a tenant later), and every record query
 * of the engine passes through `scopeRecordQuery()` (a no-op now). `login()`, `authGuard()` and `tenant()` are declared
 * so a site cannot believe it has them: each throws until it is supported.
 */
final class Panel
{
    private string $id = '';

    private string $path = '';

    private ?string $brandName = null;

    private string|Closure|null $brandLogo = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $colors = null;

    private bool $topNavigation = false;

    private ?string $maxContentWidth = null;

    private bool $databaseNotifications = false;

    private ?string $databaseNotificationsPolling = null;

    private ?string $contentAlignment = null;

    /**
     * @var array{entries: list<string>, buildDirectory: string}|null
     */
    private ?array $viteTheme = null;

    private ?string $fontFamily = null;

    private ?string $fontUrl = null;

    private ?string $favicon = null;

    private bool $darkMode = true;

    /**
     * @var list<class-string<\Hata\Resources\Resource>>
     */
    private array $resources = [];

    /**
     * @var list<class-string<Page>>
     */
    private array $pages = [];

    /**
     * @var list<DashboardWidget|class-string<Widget>>
     */
    private array $widgets = [];

    /**
     * @var array<string, Plugin>
     */
    private array $plugins = [];

    /**
     * Whether `Panels` has built the panel, so its lists are registered already (`markBuilt()`).
     */
    private bool $built = false;

    /**
     * @var list<string>
     */
    private array $middleware = [];

    /**
     * @var list<string>
     */
    private array $authMiddleware = [];

    /**
     * @var (Closure(Builder<Model>, Page|\Hata\Resources\Resource|TableWidget): mixed)|null
     */
    private ?Closure $modifyRecordQuery = null;

    /**
     * @param  PanelProvider|null  $provider  the provider that configures the panel, given by `Panels`
     */
    public function __construct(private readonly ?PanelProvider $provider = null) {}

    /**
     * The panel's id: lowercase letters, digits and hyphens, the prefix of its route names (`<id>.*`).
     */
    public function id(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * The first segment of the panel's addresses (`PanelPath` checks it while the routes register).
     */
    public function path(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    /**
     * The name in the panel's brand; null is the site name.
     */
    public function brandName(?string $name): static
    {
        $this->brandName = $name;

        return $this;
    }

    /**
     * The logo in the panel's brand (an address, or a closure giving one); null is the site logo.
     */
    public function brandLogo(string|Closure|null $logo): static
    {
        $this->brandLogo = $logo;

        return $this;
    }

    /**
     * The panel's colours (`['accent' => 'emerald']`); null is the site's colour scheme.
     *
     * @param  array<string, string>|null  $colors
     */
    public function colors(?array $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    /**
     * The menu across the top instead of in a sidebar.
     */
    public function topNavigation(bool $condition = true): static
    {
        $this->topNavigation = $condition;

        return $this;
    }

    /**
     * The bell in the top bar (and the mobile header): the signed-in user's database notifications (spec
     * notifications). Off, it costs nothing: no query, no component, no polling.
     */
    public function databaseNotifications(bool $condition = true): static
    {
        $this->databaseNotifications = $condition;

        return $this;
    }

    /**
     * Opt-in polling (Filament's name): how often the bell counts again (`30s`, `10s`, `5000ms`: a `wire:poll`
     * interval). By default (null) it never polls: the count is read when a page renders (a full load or a
     * `wire:navigate` page, the bell is not persisted) and after the user's own changes (owner 2026-12-18).
     */
    public function databaseNotificationsPolling(?string $interval = '30s'): static
    {
        if ($interval !== null && preg_match('/\A[1-9]\d*(s|ms)\z/', $interval) !== 1) {
            throw new InvalidArgumentException("The bell polls every [{$interval}]: give seconds or milliseconds, as '30s' or '5000ms', or null.");
        }

        $this->databaseNotificationsPolling = $interval;

        return $this;
    }

    /**
     * The content's maximum width (`7xl`, `full`, …); null is the site's `hata.panel` value.
     */
    public function maxContentWidth(?string $width): static
    {
        $this->maxContentWidth = $width;

        return $this;
    }

    /**
     * The content's alignment (`left`, `center`); null is the site's `hata.panel` value.
     */
    public function contentAlignment(?string $alignment): static
    {
        $this->contentAlignment = $alignment;

        return $this;
    }

    /**
     * The site's own Vite entries for the panel (`resources/css/panels/<id>.css`, written by `hata:panel`), printed in
     * its head after Hata's CSS: added to the panel's assets when the panel boots (`Panels::boot()`), so an entry not
     * built yet is left out as any admin asset is (`AdminAssets`).
     *
     * @param  string|list<string>  $entries
     */
    public function viteTheme(string|array $entries, ?string $buildDirectory = 'build'): static
    {
        $this->viteTheme = ['entries' => is_string($entries) ? [$entries] : $entries, 'buildDirectory' => $buildDirectory ?? 'build'];

        return $this;
    }

    /**
     * The panel's sans font, instead of Hata's own (whose preload the panel then skips): Bunny Fonts' stylesheet of the
     * family (400, 500, 600), or the stylesheet at `$url` (self-hosted); null is Hata's font. A font the site builds
     * itself goes in the panel's CSS (`viteTheme()`) instead.
     *
     * @throws InvalidArgumentException for a family that is not letters, digits, spaces, dots, hyphens and underscores
     */
    public function font(?string $family, ?string $url = null): static
    {
        if ($family !== null && preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} ._-]*\z/u', $family) !== 1) {
            throw new InvalidArgumentException("The font family [{$family}] must be letters, digits, spaces, dots, hyphens and underscores.");
        }

        $this->fontFamily = $family;
        $this->fontUrl = $family !== null ? $url : null;

        return $this;
    }

    /**
     * The address of the panel's one favicon, instead of Hata's three; null is Hata's.
     */
    public function favicon(?string $url): static
    {
        $this->favicon = $url;

        return $this;
    }

    /**
     * Off, the panel's own pages are always light: no `dark` class, the user's stored appearance not applied (nor
     * cleared). The account pages, drawn with the first panel's chrome, always follow the user's own choice.
     */
    public function darkMode(bool $condition = true): static
    {
        $this->darkMode = $condition;

        return $this;
    }

    /**
     * Switches a package's plugin on in the panel. Its `register()` runs at once and adds to the panel's lists, so the
     * panel's `id()` comes first; its `boot()` runs when the panel boots (`Panels::boot()`).
     *
     * @throws LogicException for a panel without an id, or built already
     * @throws InvalidArgumentException for an id that is not lowercase letters, digits and hyphens, or taken in the panel
     */
    public function plugin(Plugin $plugin): static
    {
        $id = $plugin->getId();

        if ($this->id === '') {
            throw new LogicException("The plugin [{$id}] was given to a panel without an id: call id() before plugin() and plugins().");
        }

        if ($this->built) {
            throw new LogicException("The plugin [{$id}] came too late for the panel [{$this->id}]: its resources, pages and routes are registered already. Call plugin() in the provider's panel(), not in boot() or later.");
        }

        if (preg_match(PanelPath::PATTERN, $id) !== 1) {
            throw new InvalidArgumentException(sprintf('The plugin %s cannot join the panel [%s]: its id [%s] must be lowercase letters, digits and hyphens.', $plugin::class, $this->id, $id));
        }

        if (isset($this->plugins[$id])) {
            throw new InvalidArgumentException(sprintf('The plugin %s cannot join the panel [%s]: its id [%s] is already the plugin %s.', $plugin::class, $this->id, $id, $this->plugins[$id]::class));
        }

        $this->plugins[$id] = $plugin;
        $plugin->register($this);

        return $this;
    }

    /**
     * Told by `Panels` once every provider's `panel()` has run.
     *
     * @internal
     */
    public function markBuilt(): void
    {
        $this->built = true;
    }

    /**
     * @param  list<Plugin>  $plugins
     */
    public function plugins(array $plugins): static
    {
        foreach ($plugins as $plugin) {
            $this->plugin($plugin);
        }

        return $this;
    }

    /**
     * The resources that appear in the panel, added to those listed before (a class listed twice counts once); one not
     * registered yet is registered by it.
     *
     * @param  list<class-string<\Hata\Resources\Resource>>  $resources
     */
    public function resources(array $resources): static
    {
        $this->resources = self::append($this->resources, $resources);

        return $this;
    }

    /**
     * The pages that appear in the panel, added to those listed before (a class listed twice counts once); one not
     * registered yet is registered by it.
     *
     * @param  list<class-string<Page>>  $pages
     */
    public function pages(array $pages): static
    {
        $this->pages = self::append($this->pages, $pages);

        return $this;
    }

    /**
     * The widgets of the panel's dashboard, added to those listed before (one listed twice counts once): entries, or
     * widget classes (`DashboardWidget::make()` reads them).
     *
     * @param  list<DashboardWidget|class-string<Widget>>  $widgets
     */
    public function widgets(array $widgets): static
    {
        $this->widgets = self::append($this->widgets, $widgets);

        return $this;
    }

    /**
     * Extra route middleware for the panel's routes.
     *
     * @param  list<string>  $middleware
     */
    public function middleware(array $middleware): static
    {
        $this->middleware = $middleware;

        return $this;
    }

    /**
     * Route middleware for the panel's routes, after `auth`.
     *
     * @param  list<string>  $middleware
     */
    public function authMiddleware(array $middleware): static
    {
        $this->authMiddleware = $middleware;

        return $this;
    }

    /**
     * Reserved for a panel's own sign-in.
     *
     * @throws LogicException always, until it is supported
     */
    public function login(mixed ...$arguments): static
    {
        throw self::notSupported('login');
    }

    /**
     * Reserved for a panel's own guard.
     *
     * @throws LogicException always, until it is supported
     */
    public function authGuard(string $guard): static
    {
        throw self::notSupported('authGuard');
    }

    /**
     * Reserved for tenancy.
     *
     * @throws LogicException always, until it is supported
     */
    public function tenant(string $model, mixed ...$arguments): static
    {
        throw self::notSupported('tenant');
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getBrandName(): ?string
    {
        return $this->brandName;
    }

    public function getBrandLogo(): string|Closure|null
    {
        return $this->brandLogo;
    }

    /**
     * @return array<string, string>|null
     */
    public function getColors(): ?array
    {
        return $this->colors;
    }

    public function hasTopNavigation(): bool
    {
        return $this->topNavigation;
    }

    public function hasDatabaseNotifications(): bool
    {
        return $this->databaseNotifications;
    }

    public function getDatabaseNotificationsPollingInterval(): ?string
    {
        return $this->databaseNotificationsPolling;
    }

    public function getMaxContentWidth(): ?string
    {
        return $this->maxContentWidth;
    }

    public function getContentAlignment(): ?string
    {
        return $this->contentAlignment;
    }

    /**
     * @return array{entries: list<string>, buildDirectory: string}|null
     */
    public function getViteTheme(): ?array
    {
        return $this->viteTheme;
    }

    public function getFontFamily(): ?string
    {
        return $this->fontFamily;
    }

    /**
     * The font's stylesheet: the one given to `font()`, else Bunny Fonts' for the family; null without a font.
     */
    public function getFontUrl(): ?string
    {
        if ($this->fontFamily === null) {
            return null;
        }

        return $this->fontUrl ?? 'https://fonts.bunny.net/css?family='.Str::slug($this->fontFamily).':400,500,600';
    }

    /**
     * Whether the font comes from Bunny Fonts (so the head preconnects to it).
     */
    public function hasBunnyFont(): bool
    {
        return $this->fontFamily !== null && $this->fontUrl === null;
    }

    public function getFavicon(): ?string
    {
        return $this->favicon;
    }

    public function hasDarkMode(): bool
    {
        return $this->darkMode;
    }

    /**
     * @return list<class-string<\Hata\Resources\Resource>>
     */
    public function getResources(): array
    {
        return $this->resources;
    }

    /**
     * @return list<class-string<Page>>
     */
    public function getPages(): array
    {
        return $this->pages;
    }

    /**
     * @return list<DashboardWidget|class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return $this->widgets;
    }

    /**
     * The panel's plugins by id, in the order they were given.
     *
     * @return array<string, Plugin>
     */
    public function getPlugins(): array
    {
        return $this->plugins;
    }

    public function hasPlugin(string $id): bool
    {
        return isset($this->plugins[$id]);
    }

    /**
     * @throws InvalidArgumentException for a plugin the panel does not have
     */
    public function getPlugin(string $id): Plugin
    {
        return $this->plugins[$id] ?? throw new InvalidArgumentException(sprintf(
            'The panel [%s] has no plugin [%s]; it has: %s.',
            $this->id,
            $id,
            $this->plugins === [] ? 'none' : implode(', ', array_keys($this->plugins)),
        ));
    }

    /**
     * @return list<string>
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * @return list<string>
     */
    public function getAuthMiddleware(): array
    {
        return $this->authMiddleware;
    }

    /**
     * The guard of the panel's routes: null, the default one, until a panel may have its own (`authGuard()`). Typed
     * for the guard it will return, so the routes read it now.
     *
     * @phpstan-ignore return.unusedType
     */
    public function getAuthGuard(): ?string
    {
        return null;
    }

    public function isAdmin(): bool
    {
        return $this->id === 'admin';
    }

    /**
     * The full name of one of the panel's routes: `<id>.<name>`.
     */
    public function routeName(string $name): string
    {
        return "{$this->id}.{$name}";
    }

    /**
     * The address of one of the panel's routes: the one place a panel address is built.
     *
     * @param  array<array-key, mixed>  $parameters
     */
    public function route(string $name, array $parameters = [], bool $absolute = true): string
    {
        return route($this->routeName($name), $parameters, $absolute);
    }

    /**
     * The segment the generic resource routes sit under: `resources` in the admin (beside Hata's own sections), none
     * in another panel.
     */
    public function resourcePrefix(): string
    {
        return $this->isAdmin() ? 'resources' : '';
    }

    /**
     * Narrows a record query of the engine to what the panel may reach (`Resource::recordQuery()`, `Page::recordQuery()`,
     * a table widget's, a relation's options). Returns the query as it is, or as `modifyRecordQueryUsing()` changes it.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function scopeRecordQuery(Builder $query, Resource|Page|TableWidget $owner): Builder
    {
        if ($this->modifyRecordQuery === null) {
            return $query;
        }

        ($this->modifyRecordQuery)($query, $owner);

        return $query;
    }

    /**
     * Whether `scopeRecordQuery()` changes the queries (so a read that skips it, a group of translations, must check
     * what it hides).
     *
     * @internal
     */
    public function scopesRecordQuery(): bool
    {
        return $this->modifyRecordQuery !== null;
    }

    /**
     * A change of every record query of the engine in the panel (`scopeRecordQuery()`), given the query and the
     * resource, page or table widget: the seam tenancy will use. Not part of the site-facing API yet.
     *
     * @internal
     *
     * @param  (Closure(Builder<Model>, Page|\Hata\Resources\Resource|TableWidget): mixed)|null  $modify
     */
    public function modifyRecordQueryUsing(?Closure $modify): static
    {
        $this->modifyRecordQuery = $modify;

        return $this;
    }

    /**
     * The panel's menu (and below its topbar, dashboard and assets), the panel booted first (`Panels::boot()`).
     */
    public function menu(): AdminMenu
    {
        $panels = app(Panels::class);
        $panels->boot($this);

        return $panels->menu($this->id);
    }

    public function topbar(): AdminTopbar
    {
        $panels = app(Panels::class);
        $panels->boot($this);

        return $panels->topbar($this->id);
    }

    public function dashboard(): DashboardWidgets
    {
        $panels = app(Panels::class);
        $panels->boot($this);

        return $panels->dashboard($this->id);
    }

    public function assets(): AdminAssets
    {
        $panels = app(Panels::class);
        $panels->boot($this);

        return $panels->assets($this->id);
    }

    /**
     * The provider that configured the panel.
     *
     * @throws LogicException for a panel not built by `Panels`
     */
    public function provider(): PanelProvider
    {
        return $this->provider ?? throw new LogicException("The panel [{$this->id}] has no provider: panels are built by ".Panels::class.'.');
    }

    /**
     * @template TItem of object|string
     *
     * @param  list<TItem>  $list
     * @param  list<TItem>  $items
     * @return list<TItem>
     */
    private static function append(array $list, array $items): array
    {
        foreach ($items as $item) {
            if (! in_array($item, $list, true)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    private static function notSupported(string $method): LogicException
    {
        return new LogicException("Panel::{$method}() is not supported yet.");
    }
}
