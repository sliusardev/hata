<?php

namespace Hata\Providers;

use Hata\Content\BlocksResource;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Pages\ClusterEntry;
use Hata\Pages\Pages;
use Hata\Pages\ResourceClusterEntry;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Resources\ChannelResource;
use Hata\Resources\FormMessageResource;
use Hata\Resources\FormResource;
use Hata\Resources\OutgoingMessageResource;
use Hata\Resources\PaymentGatewayResource;
use Hata\Resources\PaymentResource;
use Hata\Resources\RedirectResource;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Resources\RoleResource;
use Hata\Resources\UserResource;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\Resources\PublicResourceRecords;
use Hata\Support\Resources\ResourceGroupAccess;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Resources\ResourceTranslations;
use Hata\Support\Resources\RootPathLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class ResourcesServiceProvider extends ServiceProvider
{
    /**
     * Where Hata's own list entries of a resource are registered: every resource's list, and every content type's
     * (`content.*`: the Blocks list, which is no resource's, shows none of them).
     */
    private const array LIST_TARGETS = ['resources.*', 'content.*'];

    /**
     * Binds the registry with the resources listed in `config/hata.php` → `resources`, in that order, and adds its
     * public source (`resources`, ResourceSource, after content's) to `Hata::publicSources()`. A config cache built
     * before the list existed has no such key; the site then has no resources. `ResourcePaths` and
     * `PublicResourceRecords` and `ResourceGroupAccess` are scoped.
     */
    public function register(): void
    {
        $this->app->singleton(Resources::class, function (): Resources {
            $resources = new Resources($this->app->make(PermissionRegistry::class));
            // Bound before any resource registers: a resource in a cluster builds the pages, and a page reading the
            // resources while it registers then meets this registry, not a second build that recurses forever.
            $this->app->instance(Resources::class, $resources);

            // The `resources` public source answers the public resources' addresses; added first, so each public
            // resource's bases meet the other resources' in the sources' shared check as it registers.
            $this->app->make(PublicSources::class)->add(new ResourceSource($resources));

            // Hata's own users and roles resources first (`hata.users.resource`, `hata.roles.resource`: Hata's class
            // or a site's subclass of it).
            $resources->register($this->app->make(self::userResourceClass()));
            $resources->register($this->app->make(self::roleResourceClass()));
            // the public forms, their messages and channels
            $resources->register($this->app->make(FormMessageResource::class));
            $resources->register($this->app->make(FormResource::class));
            $resources->register($this->app->make(ChannelResource::class));
            $resources->register($this->app->make(OutgoingMessageResource::class));
            $resources->register($this->app->make(PaymentResource::class));
            $resources->register($this->app->make(PaymentGatewayResource::class));
            $resources->register($this->app->make(RedirectResource::class));

            /** @var list<class-string<\Hata\Resources\Resource>> $classes */
            $classes = config('hata.resources') ?? [];

            foreach ($classes as $class) {
                $resources->register($this->app->make($class));
            }

            // the content types are resources too: those registered so far (a type registered later puts itself in)
            foreach ($this->app->make(ContentTypes::class)->all() as $type) {
                $resources->registerContent($type);
            }

            // All blocks, the group of the active block types (unavailable while there is none), in the Blocks cluster
            $resources->register(new BlocksResource);

            return $resources;
        });

        // One per request (or queued job): the model hooks of every save share it, and it keeps the schema reads of
        // a delete for good (`ResourcePaths::detaches()`) for the rest of the request.
        $this->app->scoped(ResourcePaths::class);
        // the root's locks this process holds, until their transactions end (whatever request or job took them)
        $this->app->singleton(RootPathLock::class);
        // remembers the lists of `resource_records()` for the request
        $this->app->scoped(PublicResourceRecords::class);
        // the members of each resource group that allow an action, for the request (`ResourceGroup::allowedMembers()`)
        $this->app->scoped(ResourceGroupAccess::class);
        // the relation managers modules add to or remove from resources (`Hata::relations()`), and each resource's resolved list
        $this->app->singleton(RelationManagerRegistry::class);
    }

    /**
     * The users' resource class from `hata.users.resource` (default `UserResource`), refused unless it is
     * `UserResource` or a subclass of it: the protection rules of users live there.
     *
     * @return class-string<UserResource>
     *
     * @throws InvalidArgumentException
     */
    public static function userResourceClass(): string
    {
        return self::coreResourceClass('users', UserResource::class);
    }

    /**
     * The roles' resource class from `hata.roles.resource` (default `RoleResource`), refused unless it is
     * `RoleResource` or a subclass of it: the protection rules of roles live there.
     *
     * @return class-string<RoleResource>
     *
     * @throws InvalidArgumentException
     */
    public static function roleResourceClass(): string
    {
        return self::coreResourceClass('roles', RoleResource::class);
    }

    /**
     * A core resource's class from `hata.<key>.resource`, Hata's own when the key is empty.
     *
     * @template TResource of \Hata\Resources\Resource
     *
     * @param  class-string<TResource>  $base
     * @return class-string<TResource>
     *
     * @throws InvalidArgumentException
     */
    private static function coreResourceClass(string $key, string $base): string
    {
        $class = config("hata.{$key}.resource") ?? $base;

        if (! is_string($class) || ! is_a($class, $base, true)) {
            $named = is_string($class) ? $class : get_debug_type($class);

            throw new InvalidArgumentException("The config key [hata.{$key}.resource] names [{$named}], which is not {$base} or a subclass of it.");
        }

        return $class;
    }

    /**
     * Builds the registry, so the resources have registered their permissions, columns and filters before anything
     * (such as `hata:permissions-sync` or a list) reads them. It runs after `ContentServiceProvider`'s boot, so a
     * resource key equal to a content type's is refused; the list registries replay their calls when a list opens,
     * so a site's `remove()` or `modify()` of a resource's column applies whichever provider booted first.
     *
     * `$table->searchable()` in a migration adds the `search_index` column the `Searchable` trait fills;
     * `$table->translatable()` the `locale` (string 12) and `translation_group` (ULID) columns of the `Translatable`
     * trait, unique together, with an index on `locale` (`nullable: true` for a table that already has rows: the
     * migration then calls `Translations::fill()` and makes them not null in a second step); `$table->publishable()`
     * the `status` (string 16, `draft` by default) and nullable `published_at` (`dateTime`, as content's) of the
     * `Publishable` trait, with an index on both. A trash is Laravel's own `$table->softDeletes()`. `$table->sluggable()`
     * adds the `slug` and `path` of the `HasPublicAddress` trait (nullable `string`s, as `entries`': a record without a
     * path has no page yet) with a unique index on `(locale, path)` when the table has a `locale` (call it after
     * `translatable()`), else on `path`: the backstop against two saves taking one address at once (`SaveRecord` turns
     * its refusal into the "taken" error); `sluggable(existingSlug: true)` keeps a table's own `slug` column.
     * `$table->authored()` adds the nullable `author_id` of the `HasAuthor` trait, a key of the site's users emptied
     * when the user is deleted; `$table->templated()` the nullable `template` (string 100) of the `HasTemplate` trait.
     */
    public function boot(): void
    {
        Blueprint::macro('searchable', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->text('search_index')->nullable();
        });

        Blueprint::macro('translatable', function (bool $nullable = false): void {
            /** @var Blueprint $this */
            $this->string('locale', 12)->nullable($nullable);
            $this->ulid('translation_group')->nullable($nullable);
            $this->unique(['translation_group', 'locale']);
            $this->index('locale');
        });

        Blueprint::macro('publishable', function (): void {
            /** @var Blueprint $this */
            $this->string('status', 16)->default(EntryStatus::Draft->value);
            $this->dateTime('published_at')->nullable();
            $this->index(['status', 'published_at']);
        });

        Blueprint::macro('authored', function (): void {
            /** @var Blueprint $this */
            $users = Hata::userModel();
            $this->foreignId('author_id')->nullable()->constrained((new $users)->getTable())->nullOnDelete();
        });

        Blueprint::macro('templated', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->string('template', 100)->nullable();
        });

        Blueprint::macro('sluggable', function (bool $existingSlug = false): void {
            /** @var Blueprint $this */
            $translatable = array_any($this->getColumns(), fn (ColumnDefinition $column): bool => $column->get('name') === 'locale')
                || (! $this->creating() && $this->connection->getSchemaBuilder()->hasColumn($this->getTable(), 'locale'));

            if (! $existingSlug) {
                $this->string('slug')->nullable();
            }

            $this->string('path')->nullable();
            // The database's backstop against two records at one address (a race between two saves); NULLs stay allowed.
            $this->unique($translatable ? ['locale', 'path'] : ['path']);
        });

        $this->app->make(Resources::class);

        $this->registerAdminMenu();
        $this->registerTranslationEntries();
        $this->registerPublishingEntries();
        $this->registerTrashEntries();
    }

    /**
     * The Trash tab's column `removal` of every resource with a trash (a `SoftDeletes` model; order 60, the day the
     * record is deleted for good, read from the row); its actions are the list's built-ins
     * (`ResourceListActions`). A content type's trashed rows' column is content's own (`removal` on `content.*`,
     * `HataServiceProvider`).
     */
    private function registerTrashEntries(): void
    {
        $inTrash = fn (ListContext $context): bool => $context->isTrash() && ($context->resource?->trashes() ?? false);

        Hata::columns('resources.*')->add(new TableColumn(
            key: 'removal',
            label: 'hata::resources.trash.removal',
            value: 'hata::partials.admin.resources.removal-cell',
            visibleIn: $inTrash,
            order: 60,
            visibleFrom: 'md',
        ));
    }

    /**
     * The status badge (column `status`, order 30) of every publishing resource's list (a `Publishable` model whose
     * editors set the publication, `publishesInForm()`), not in a trash; it reads the row's own columns: no query.
     * Publish and Unpublish are the list's built-in actions (`ResourceListActions`). The badge is content's own on
     * `content.*` (`HataServiceProvider`).
     */
    private function registerPublishingEntries(): void
    {
        $publishes = fn (ListContext $context): bool => ! $context->isTrash() && $context->resource !== null && $context->resource->publishes() && $context->resource->publishesInForm();

        Hata::columns('resources.*')->add(new TableColumn(
            key: 'status',
            label: 'hata::resources.list.status',
            value: 'hata::partials.admin.resources.status-cell',
            visibleIn: $publishes,
            order: 30,
            visibleFrom: 'md',
        ));
    }

    /**
     * The language filter (`locale`, in the address as `filter[locale]`) of every resource's list, shown only for a
     * `Translatable` model on a site with more than one content language (a content type's list too, `content.*`). The translation chips are no column: the
     * list draws them under each row's title (`ResourceListPage::showsTranslations()`), as the content list does.
     */
    private function registerTranslationEntries(): void
    {
        $shown = fn (ListContext $context): bool => $context->resource !== null && ResourceTranslations::shown($context->resource);

        Hata::filters(self::LIST_TARGETS)->add(new TableFilter(
            key: 'locale',
            label: 'hata::resources.list.language',
            options: function (): array {
                $locales = $this->app->make(ContentLocales::class);
                $options = [];

                foreach ($locales->all() as $language) {
                    $options[$language->code] = $language->native.($locales->isActive($language->code) ? '' : ' · '.__('hata::content.grid.off'));
                }

                return $options;
            },
            apply: fn (Builder $query, string $locale) => $query->where($query->qualifyColumn('locale'), $locale),
            visibleIn: $shown,
            order: 5,
            placeholder: 'hata::resources.list.all_languages',
        ));
    }

    /**
     * The group `data` (shown only when it has items) of every panel's menu, an item per site resource of the panel (a
     * core one has Hata's own item) and an item per page or cluster of the panel, worked out each time the menu is
     * built: a resource's shown to a user who may enter the panel and open the list (any of `view`, `edit`, `create`),
     * a page's to one who may enter the panel and the page allows (its registered permission). The admin's are added
     * now; another panel's when the panel is first used (`Panels::booting()`), so a panel never used costs nothing. No
     * query: the labels and permissions come from code.
     */
    private function registerAdminMenu(): void
    {
        $this->registerPanelMenu($this->app->make(AdminMenu::class), 'admin');

        // `callAfterResolving()`: also when `Panels` was resolved already (a provider's `register()` made it)
        $this->callAfterResolving(Panels::class, function (Panels $panels): void {
            $panels->booting(function (Panel $panel) use ($panels): void {
                if (! $panel->isAdmin()) {
                    $this->registerPanelMenu($panels->menu($panel->getId()), $panel->getId());
                }
            });
        });
    }

    private function registerPanelMenu(AdminMenu $menu, string $id): void
    {
        $menu->group('data', 'hata::resources.menu.group', 700, collapsible: true)
            ->lazy(function () use ($id): array {
                $items = [];
                $panel = $this->app->make(Panels::class)->get($id);

                foreach ($this->app->make(Resources::class)->in($id) as $key => $resource) {
                    // a core resource's item is Hata's own (`HataServiceProvider::registerAdminMenu()`), a content type's content's;
                    // a group has none (a cluster or a parent item shows it)
                    // a resource in a cluster is a tab of the cluster's entry
                    if ($resource->kind() !== ResourceKind::Site || $resource->isGroup() || $resource->cluster() !== null || ! $resource->isAvailable()) {
                        continue;
                    }

                    $items[] = new AdminMenuItem(
                        key: 'resources.'.$key,
                        label: $resource->pluralModelLabel(),
                        icon: $resource->navigationIcon(),
                        route: $panel->routeName('resources.index'),
                        permission: fn (HataUser $user): bool => Gate::forUser($user)->allows('hata.panel', $panel)
                            && array_any(['view', 'edit', 'create'], fn (string $action): bool => $resource->allows($action, $user)),
                        group: $resource->navigationGroup(),
                        order: $resource->navigationSort(),
                        activePattern: $panel->routeName('resources.*'),
                        parent: $resource->navigationParentItem(),
                        routeParameters: ['resource' => $key],
                    );
                }

                return $items;
            })
            ->lazy(fn (): array => $this->pageMenuItems($id));
    }

    /**
     * The menu items of the panel's pages (`Hata\Pages\Pages::in()`, read once): one per page outside a cluster
     * (`pages.<key>`), and one per cluster in place of its pages' and resources' (`Pages::entriesOf()`; key: the
     * cluster's key; its title, icon, group and
     * order; its address `<id>.clusters.<key>`, which opens the first tab the user may open), shown to a user who may
     * enter the panel and open any of its pages and current on every one of them and the routes named under them (a
     * cluster with its own path, outside the panels, gets none). A page in a cluster takes its place in the menu from
     * the cluster: its own group, icon and parent item are not read.
     *
     * @return list<AdminMenuItem>
     */
    private function pageMenuItems(string $id): array
    {
        $registry = $this->app->make(Pages::class);
        $panel = $this->app->make(Panels::class)->get($id);
        $items = [];

        foreach ($registry->in($id) as $page) {
            if ($page->cluster !== null || ! $page->page->shouldRegisterNavigation()) {
                continue;
            }

            $route = $page->route($panel);

            $items[] = new AdminMenuItem(
                key: 'pages.'.$page->key,
                label: $page->page->navigationLabel(),
                icon: $page->page->navigationIcon(),
                route: $route,
                permission: fn (HataUser $user): bool => Gate::forUser($user)->allows('hata.panel', $panel) && $registry->allows($user, $page),
                group: $page->page->navigationGroup(),
                order: $page->order,
                // current on the page, on the routes named under it (`<id>.pages.<key>.*`) and on those it names
                activePattern: implode('|', [$route, $route.'.*', ...$page->page->navigationActiveRoutes()]),
                parent: $page->page->navigationParentItem(),
            );
        }

        foreach ($registry->clustersIn($id) as $key => $cluster) {
            $entries = array_values(array_filter($registry->entriesOf($key), fn (ClusterEntry $entry): bool => in_array($id, $entry->panelIds(), true)));
            $clusterRoute = $cluster->routeName($panel);
            $patterns = [$clusterRoute];
            $resources = [];

            foreach ($entries as $entry) {
                array_push($patterns, ...$entry->routePatterns($panel));

                if ($entry instanceof ResourceClusterEntry) {
                    $resources[] = $entry;
                }
            }

            $items[] = new AdminMenuItem(
                key: $key,
                label: $cluster->title(),
                icon: $cluster->navigationIcon(),
                route: $clusterRoute,
                permission: fn (HataUser $user): bool => Gate::forUser($user)->allows('hata.panel', $panel)
                    && array_any($entries, fn (ClusterEntry $entry): bool => $entry->opensFor($user)),
                group: $cluster->navigationGroup(),
                order: $cluster->navigationSort(),
                activePattern: implode('|', $patterns),
                // also current where a resource of it says so (`Resource::activatesClusterMenu()`: a group's members' forms)
                current: $resources === [] ? null : fn (): bool => array_any($resources, fn (ResourceClusterEntry $entry): bool => $entry->activatesMenu(request())),
            );
        }

        return $items;
    }
}
