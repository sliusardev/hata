<?php

namespace Hata\Providers;

use Hata\Content\BlockType;
use Hata\Content\Cards\BlockPlacementCard;
use Hata\Content\ContentType;
use Hata\Content\Types\HomeType;
use Hata\Content\Types\PagesType;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class ContentServiceProvider extends ServiceProvider
{
    /**
     * The order of the "Blocks" menu entry in the Content group: after the content types (100 on), before the media
     * library (900).
     */
    public const int BLOCKS_ORDER = 800;

    /**
     * Binds the registry with the types listed in `config/hata.php` → `types`, in that order, then the home page's type
     * (`home`: `HomeType` or a subclass; null for none). A config cache built before the list existed has no such key;
     * the site then keeps its pages instead of losing every type.
     */
    public function register(): void
    {
        $this->app->singleton(ContentTypes::class, function (): ContentTypes {
            $types = new ContentTypes($this->app->make(PermissionRegistry::class));
            // in place before its types register, so a `Resources` built meanwhile reads this registry, not a new one
            $this->app->instance(ContentTypes::class, $types);

            /** @var list<class-string<ContentType>> $classes */
            $classes = config('hata.content.types') ?? [PagesType::class];

            foreach ($classes as $class) {
                $types->register($this->app->make($class));
            }

            $home = config('hata.content.home');

            if ($home !== null) {
                if (! is_string($home) || ! is_a($home, HomeType::class, true)) {
                    throw new InvalidArgumentException('`hata.content.home` must name '.HomeType::class.' or a class that extends it, or be null.');
                }

                $types->register($this->app->make($home));
            }

            return $types;
        });
    }

    /**
     * Builds the registry, so the kit's types have registered their permissions before anything (such as
     * `hata:permissions-sync`) reads them. A type registered later registers its own.
     */
    public function boot(): void
    {
        $this->app->make(ContentTypes::class);

        $this->app->make(AdminMenu::class)->lazy(fn (): array => $this->menuItems());

        // a block's Placement card on the block types' forms
        Hata::formCards('content.@blocks')->add(BlockPlacementCard::card());

        $this->registerListColumns();
    }

    /**
     * The columns of the content lists that are content's own: a record's terms under each taxonomy (`terms_<taxonomy>`,
     * order 15, in registration order, on the lists of the types the taxonomy is active for, headed by its
     * `pluralModelLabel()`; every such column eager-loads the same `terms`, so the page's terms of all taxonomies are
     * read in one query) and a term's number of records (`records`, order 20, on a taxonomy's list, a subquery of the
     * page query). The term columns are made when a records list first resolves its target, from the taxonomies
     * registered by then.
     */
    private function registerListColumns(): void
    {
        $views = 'hata::partials.admin.lists.columns.content.';

        Hata::columns('content.@records')->addLazy(function () use ($views): array {
            $types = $this->app->make(ContentTypes::class);
            $with = ['terms' => fn (BelongsToMany $terms) => $terms->select(['entries.id', 'entries.type', 'entries.title'])];
            $columns = [];

            foreach ($types->all() as $taxonomy) {
                if (! $taxonomy->isTaxonomy()) {
                    continue;
                }

                $key = $taxonomy->key();
                $columns[] = new TableColumn(
                    'terms_'.$key,
                    $taxonomy->pluralModelLabel(),
                    fn (Entry $record): View => view($views.'terms', ['record' => $record, 'taxonomy' => $key]),
                    with: $with,
                    visibleIn: fn (ListContext $context): bool => $context->type !== null
                        && in_array($context->type->key(), $taxonomy->taxonomyOf(), true)
                        && $types->isActive($key),
                    order: 15,
                    visibleFrom: 'xl',
                    // the taxonomy's name in the interface's language of the request
                    heading: fn (): string => $taxonomy->pluralModelLabel(),
                );
            }

            return $columns;
        });

        Hata::columns('content.@taxonomies')->add(new TableColumn(
            'records',
            'hata::content.list.columns.records',
            $views.'records',
            with: fn (Builder $query) => $query->withCount('termRecords'),
            order: 20,
            visibleFrom: 'md',
        ));
    }

    /**
     * The sidebar's content items: the home page first (`HomeType`, to those who may view it; its list address opens
     * its form), then each active routable type, then the taxonomies that classify it (a taxonomy shows once, nested
     * under its first type). Worked out per render, because the registry and the on/off switch can change after boot;
     * a type shows to those who may list it.
     *
     * @return list<AdminMenuItem>
     */
    private function menuItems(): array
    {
        $registry = $this->app->make(ContentTypes::class);
        $placed = [];

        foreach ($registry->active() as $type) {
            // A taxonomy shows under its type; a block type is never an item of the group.
            if ($type->isTaxonomy() || ! $type->routable()) {
                continue;
            }

            $placed[$type->key()] = [$type, null];

            foreach ($registry->taxonomiesOf($type->key()) as $taxonomy) {
                $placed[$taxonomy->key()] ??= [$taxonomy, $type->key()];
            }
        }

        $items = [];
        $order = 100;
        $home = $registry->home();

        if ($home !== null) {
            $items[] = new AdminMenuItem(
                key: 'content.'.$home->key(),
                label: $home->pluralModelLabel(),
                icon: $home->navigationIcon(),
                route: 'admin.content.index',
                permission: fn (HataUser $user): bool => Gate::forUser($user)->allows('admin.access') && $home->allows('view', $user),
                group: 'content',
                order: $home->navigationSort(),
                activePattern: 'admin.content.*',
                routeParameters: ['resource' => $home->key()],
            );
        }

        foreach ($placed as [$type, $parent]) {
            $items[] = new AdminMenuItem(
                key: 'content.'.$type->key(),
                label: $type->pluralModelLabel(),
                icon: $type->navigationIcon(),
                route: 'admin.content.index',
                permission: fn (HataUser $user): bool => Gate::forUser($user)->allows('admin.access')
                    && Gate::forUser($user)->allows('viewAny', [Entry::class, $type->key()]),
                group: 'content',
                order: $order++,
                activePattern: 'admin.content.*',
                parent: $parent === null ? null : 'content.'.$parent,
                routeParameters: ['resource' => $type->key()],
            );
        }

        return [...$items, ...$this->blockMenuItems($registry)];
    }

    /**
     * The "Blocks" entry, after the content types: one item with no submenu, leading to the list of every block
     * (`admin.blocks`, its tabs All blocks and Positions), shown to those who may list at least one active block type,
     * and the current item on both tabs and on the forms of block types. None while every block type is off.
     *
     * @return list<AdminMenuItem>
     */
    private function blockMenuItems(ContentTypes $registry): array
    {
        $blockTypes = $registry->blocks();

        if ($blockTypes === []) {
            return [];
        }

        // Remembered per user for this build of the menu only (the closure is made anew each time the menu is built,
        // so nothing outlives the request).
        $listsOne = [];
        $mayListOne = function (HataUser $user) use (&$listsOne, $blockTypes): bool {
            return $listsOne[$user->id] ??= Gate::forUser($user)->allows('admin.access')
                && array_any($blockTypes, fn (ContentType $type): bool => Gate::forUser($user)->allows('viewAny', [Entry::class, $type->key()]));
        };

        return [
            new AdminMenuItem(
                key: 'blocks',
                label: 'hata::navigation.blocks',
                icon: 'rectangle-group',
                route: 'admin.blocks',
                permission: $mayListOne,
                group: 'content',
                order: self::BLOCKS_ORDER,
                current: function () use ($registry): bool {
                    $request = request();

                    if ($request->routeIs('admin.blocks', 'admin.blocks.positions')) {
                        return true;
                    }

                    return $request->routeIs('admin.content.create', 'admin.content.edit')
                        && $registry->find((string) $request->route('resource')) instanceof BlockType;
                },
            ),
        ];
    }
}
